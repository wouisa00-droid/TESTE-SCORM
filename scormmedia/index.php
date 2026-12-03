<?php
require_once(__DIR__ . '/../../config.php');
require_login();
$context = context_system::instance();
// Para mudar quem pode usar, ajuste a mesma permissão também em download.php.
require_capability('moodle/site:config', $context);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/scormmedia/index.php'));
$PAGE->set_title('Gerador de SCORM');
$PAGE->set_heading('Gerador de SCORM');
$PAGE->requires->css(new moodle_url('/local/scormmedia/app.css'));
$PAGE->requires->js(new moodle_url('/local/scormmedia/app.js'));
echo $OUTPUT->header();
?>
<div id="scormmedia" data-sesskey="<?php echo s(sesskey()); ?>">
<main>
<header>
<?php
// Coloque seus arquivos nestes nomes. Ausências são tratadas sem links quebrados.
foreach (['logo.png' => 'Konecta', 'icone.png' => ''] as $file => $alt) {
    if (file_exists(__DIR__ . '/assets/' . $file)) {
        echo html_writer::empty_tag('img', ['src' => new moodle_url('/local/scormmedia/assets/' . $file),
            'alt' => $alt, 'class' => 'brand']);
    }
}
?>
<p class="eyebrow">GERADOR SCORM 1.2</p>
<h1>Seu conteúdo pronto para o Moodle</h1>
<p>Envie um PowerPoint ou vídeo, escolha as cores e baixe seu pacote.</p>
</header>
<form id="converter">
<label for="lesson-title">Título da aula</label>
<input type="text" id="lesson-title" maxlength="150" required>
<label for="presentation">PowerPoint ou vídeo</label>
<input type="file" id="presentation" accept=".ppt,.pptx,.mp4,.webm,.ogv,.mp3,.ogg,.wav" required>
<p class="limit">Até <strong>50 MB por arquivo</strong> · PPT, PPTX, MP4, WebM, OGV, MP3, OGG ou WAV</p>
<fieldset><legend>Cores dos botões</legend>
<div class="colors">
<label for="back-color"><input type="color" id="back-color" value="#005448"> Voltar</label>
<label for="next-color"><input type="color" id="next-color" value="#005448"> Avançar</label>
</div></fieldset>
<button type="submit" id="convert">Preparar prévia</button>
<p id="status" role="status" aria-live="polite"></p>
</form>
<section id="preview" hidden>
<h2>Confira antes de gerar</h2>
<img id="slide" alt="">
<nav aria-label="Navegação da prévia">
<button type="button" id="previous">Voltar</button>
<span id="counter" aria-live="polite"></span>
<button type="button" id="next">Avançar</button>
</nav>
<button type="button" id="download">Gerar e baixar ZIP SCORM</button>
</section>
<footer>Os slides serão imagens estáticas. Confira a prévia, pois fontes e alguns elementos podem variar.
Vídeos dependem dos formatos aceitos pelo navegador. O original acompanha o pacote para download.</footer>
</main></div>
<?php
echo $OUTPUT->footer();
