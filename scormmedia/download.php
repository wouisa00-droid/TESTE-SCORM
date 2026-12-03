<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');
require_login();
require_capability('moodle/site:config', context_system::instance());
@ini_set('memory_limit', '512M');
@set_time_limit(300);
define('LOCAL_SCORMMEDIA_MAX_BYTES', 50 * 1024 * 1024);

// Converte limites como 128M em bytes, para explicar bloqueios de POST.
function local_scormmedia_bytes(string $value): int {
    $value = trim($value);
    $unit = strtolower(substr($value, -1));
    $factor = ['g' => 1073741824, 'm' => 1048576, 'k' => 1024][$unit] ?? 1;
    return (int)((float)$value * $factor);
}

function local_scormmedia_upload(string $field, int $limit): array {
    $file = $_FILES[$field] ?? null;
    if (!$file || !is_scalar($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('O envio falhou. Confira upload_max_filesize e post_max_size no servidor (128M).');
    }
    if (!is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name']) < 1 ||
            filesize($file['tmp_name']) > $limit) {
        throw new RuntimeException('O arquivo excede o limite permitido ou está vazio.');
    }
    return $file;
}

$temp = null;
// Limpeza idempotente. O caminho é criado pelo Moodle, nunca recebido do usuário.
$cleanup = static function() use (&$temp): void {
    if ($temp !== null && is_dir($temp)) {
        remove_dir($temp);
    }
};
register_shutdown_function($cleanup);
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Abra o gerador e selecione um arquivo.');
    }
    $postlimit = local_scormmedia_bytes((string)ini_get('post_max_size'));
    if ($postlimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postlimit) {
        throw new RuntimeException('O servidor bloqueou o envio. Configure post_max_size = 128M e tente novamente.');
    }
    require_sesskey();
    $title = trim(required_param('title', PARAM_TEXT));
    if ($title === '' || core_text::strlen($title) > 150) {
        throw new RuntimeException('Preencha um título de até 150 caracteres.');
    }
    $back = required_param('back', PARAM_RAW_TRIMMED);
    $next = required_param('next', PARAM_RAW_TRIMMED);
    if (!preg_match('/^#[a-f0-9]{6}$/i', $back) || !preg_match('/^#[a-f0-9]{6}$/i', $next)) {
        throw new RuntimeException('Selecione uma cor válida para cada botão.');
    }
    $source = local_scormmedia_upload('source', LOCAL_SCORMMEDIA_MAX_BYTES);
    $extension = strtolower(pathinfo($source['name'], PATHINFO_EXTENSION));
    $types = ['ppt' => '', 'pptx' => '', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'ogv' => 'video/ogg', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav'];
    if (!array_key_exists($extension, $types)) {
        throw new RuntimeException('Formato não aceito. Escolha PowerPoint ou uma das mídias indicadas na tela.');
    }
    $base = make_temp_directory('local_scormmedia');
    $temp = make_unique_writable_directory($base);
    $original = 'original.' . $extension;
    if (!move_uploaded_file($source['tmp_name'], $temp . '/' . $original)) {
        throw new RuntimeException('Não foi possível salvar o envio temporário.');
    }
    $slides = [];
    if ($extension === 'ppt' || $extension === 'pptx') {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Peça ao administrador para habilitar a extensão PHP zip.');
        }
        $prepared = local_scormmedia_upload('prepared', 65 * 1024 * 1024);
        $archive = new ZipArchive();
        if ($archive->open($prepared['tmp_name']) !== true) {
            throw new RuntimeException('A prévia está inválida. Prepare a apresentação novamente.');
        }
        try {
            if ($archive->numFiles < 1 || $archive->numFiles > 200) {
                throw new RuntimeException('Use uma apresentação com 1 a 200 slides.');
            }
            mkdir($temp . '/slides');
            $total = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $name = sprintf('slides/slide-%03d.png', $i + 1);
                $stat = $archive->statName($name);
                if (!$stat || $stat['size'] < 1 || $stat['size'] > 20 * 1024 * 1024) {
                    throw new RuntimeException('Um slide está ausente ou excede o limite. Prepare a prévia novamente.');
                }
                $total += $stat['size'];
                if ($total > 64 * 1024 * 1024) {
                    throw new RuntimeException('Os slides ficaram grandes demais. Divida a apresentação.');
                }
                // Nomes fixos e leitura individual evitam extrair caminhos enviados pelo usuário.
                $stream = $archive->getStream($name);
                $out = fopen($temp . '/' . $name, 'wb');
                if (!$stream || !$out) {
                    throw new RuntimeException('Não foi possível processar os slides.');
                }
                try {
                    $written = stream_copy_to_stream($stream, $out, $stat['size'] + 1);
                } finally {
                    fclose($stream);
                    fclose($out);
                }
                $info = getimagesize($temp . '/' . $name);
                if ($written !== $stat['size'] || !$info || $info[2] !== IMAGETYPE_PNG ||
                        max($info[0], $info[1]) > 2000) {
                    throw new RuntimeException('O pacote contém uma imagem inválida.');
                }
                $slides[] = ['file' => $name, 'text' => 'Slide ' . ($i + 1)];
            }
        } finally {
            $archive->close();
        }
    }
    $safe = htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $html = file_get_contents(__DIR__ . '/templates/player.html');
    $content = '<img id="slide" alt="">';
    if (!$slides) {
        $tag = strpos($types[$extension], 'audio/') === 0 ? 'audio' : 'video';
        $content = '<' . $tag . ' id="media" controls preload="metadata"><source src="' .
            $original . '" type="' . $types[$extension] . '">Seu navegador não suporta esta mídia.</' . $tag . '>';
    }
    $html = strtr($html, ['@@TITLE@@' => $safe, '@@CONTENT@@' => $content,
        '@@ORIGINAL@@' => $original, '@@SLIDES@@' => json_encode($slides, JSON_HEX_TAG | JSON_HEX_AMP),
        '@@BACK@@' => $back, '@@NEXT@@' => $next]);
    file_put_contents($temp . '/index.html', $html);
    copy(__DIR__ . '/templates/player.js', $temp . '/player.js');
    copy(__DIR__ . '/templates/player.css', $temp . '/player.css');
    $files = ['index.html', 'player.js', 'player.css', $original];
    foreach ($slides as $slide) {
        $files[] = $slide['file'];
    }
    $entries = '';
    $paths = [];
    foreach ($files as $file) {
        $entries .= '<file href="' . $file . '"/>';
        $paths[$file] = $temp . '/' . $file;
    }
    $manifest = '<?xml version="1.0" encoding="UTF-8"?>' .
        '<manifest identifier="SCORMMEDIA" version="1.0" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" ' .
        'xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2">' .
        '<metadata><schema>ADL SCORM</schema><schemaversion>1.2</schemaversion></metadata>' .
        '<organizations default="ORG"><organization identifier="ORG" structure="hierarchical"><title>' . $safe .
        '</title><item identifier="ITEM" identifierref="SCO"><title>' . $safe .
        '</title></item></organization></organizations><resources>' .
        '<resource identifier="SCO" type="webcontent" adlcp:scormtype="sco" href="index.html">' .
        $entries . '</resource></resources></manifest>';
    file_put_contents($temp . '/imsmanifest.xml', $manifest);
    $paths['imsmanifest.xml'] = $temp . '/imsmanifest.xml';
    $zip = $temp . '/aula.zip';
    if (!get_file_packer('application/zip')->archive_to_pathname($paths, $zip)) {
        throw new RuntimeException('Não foi possível criar o ZIP. Confira o espaço livre do servidor.');
    }
    \core\session\manager::write_close();
    // Streaming síncrono: o finally apaga os arquivos após a leitura terminar.
    // O shutdown também cobre interrupções e encerramentos inesperados do PHP.
    ignore_user_abort(true);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="aula_SCORM12.zip"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($zip);
} catch (Throwable $e) {
    $cleanup();
    if (!headers_sent()) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
    }
    $message = $e instanceof RuntimeException ? $e->getMessage() :
        'Não foi possível gerar o pacote. Peça ao administrador para conferir a sessão, a permissão e os limites do servidor.';
    error_log('local_scormmedia: ' . $e->getMessage());
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
} finally {
    $cleanup();
}
