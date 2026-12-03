// Interface e conversão local no navegador. app.js já está compilado.
import { parse, slideToPng } from "@web-ppt/core";
import { zipSync } from "fflate";

const get = id => document.getElementById(id);
const form = get("converter");
const input = get("presentation");
const backColor = get("back-color");
const nextColor = get("next-color");
const preview = get("preview");
const image = get("slide");
const prev = get("previous");
const next = get("next");
const status = get("status");
const convert = get("convert");
const download = get("download");
let prepared = null;
let position = 0;
let previewUrl = null;
let downloadUrl = null;

function foreground(hex) {
  const [r, g, b] = hex.slice(1).match(/../g).map(pair => {
    const channel = parseInt(pair, 16) / 255;
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.17913 ? "#000000" : "#ffffff";
}

function applyColors() {
  for (const [button, color] of [[prev, backColor.value], [next, nextColor.value]]) {
    button.style.backgroundColor = button.disabled ? "" : color;
    button.style.color = button.disabled ? "" : foreground(color);
  }
}

function showSlide() {
  const slide = prepared.slides[position];
  if (previewUrl) URL.revokeObjectURL(previewUrl);
  previewUrl = URL.createObjectURL(slide.image);
  image.src = previewUrl;
  image.alt = slide.text || `Slide ${position + 1}`;
  get("counter").textContent = `Slide ${position + 1} de ${prepared.slides.length}`;
  prev.disabled = position === 0;
  next.disabled = position === prepared.slides.length - 1;
  applyColors();
}

function clearPreview() {
  preview.hidden = true;
  prepared = null;
  image.removeAttribute("src");
  if (previewUrl) URL.revokeObjectURL(previewUrl);
  previewUrl = null;
}

const bodyText = body => body?.paragraphs.map(p => p.runs.map(run => run.text).join("")).join("\n") || "";

function elementText(element) {
  switch (element.kind) {
    case "shape": return bodyText(element.text);
    case "group": return element.children.map(elementText).filter(Boolean).join("\n");
    case "table": return element.rows.flatMap(row => row.cells.filter(cell => !cell.merged).map(cell => bodyText(cell.text))).filter(Boolean).join("\n");
    default: return "";
  }
}

const paint = () => new Promise(resolve => setTimeout(resolve, 0));

form.addEventListener("submit", async event => {
  event.preventDefault();
  const file = input.files[0];
  if (!file || convert.disabled) return;
  if (!get("lesson-title").value.trim()) { status.textContent="Preencha o título."; return; }
  clearPreview();
  if (!/\.(pptx?|mp4|webm|ogv|mp3|ogg|wav)$/i.test(file.name) || file.size > 50 * 1024 * 1024) {
    status.textContent = "Escolha um PowerPoint, vídeo ou áudio de até 50 MB em um dos formatos indicados.";
    return;
  }
  convert.disabled = input.disabled = true;
  status.textContent = "Lendo o arquivo…";
  let deck;
  try {
    await paint();
    if (!/\.pptx?$/i.test(file.name)) {
      prepared = { slides: [] };
      preview.hidden = false;
      image.hidden = true;
      document.querySelector("#preview nav").hidden = true;
      status.textContent = "Mídia pronta. Clique em Gerar e baixar ZIP. A reprodução estará no pacote.";
      return;
    }
    image.hidden = false;
    document.querySelector("#preview nav").hidden = false;
    deck = await parse(file);
    if (!deck.slides.length || !deck.width || !deck.height) throw new Error("Apresentação vazia.");
    if (deck.slides.length > 200) throw new Error("O limite é de 200 slides por apresentação.");
    const slides = [];
    const scale = 1600 / Math.max(deck.width, deck.height);
    let size = 0;
    for (const [index, slide] of deck.slides.entries()) {
      status.textContent = `Preparando slide ${index + 1} de ${deck.slides.length}…`;
      await paint();
      const png = await slideToPng(deck, slide, scale);
      size += png.size;
      if (size > 64 * 1024 * 1024) throw new Error("O pacote ficou grande demais. Divida a apresentação em partes.");
      slides.push({
        image: png,
        file: `slides/slide-${String(index + 1).padStart(3, "0")}.png`,
        text: slide.elements.map(elementText).filter(Boolean).join("\n")
      });
    }
    prepared = {
      title: file.name.replace(/\.pptx?$/i, ""),
      width: Math.max(1, Math.round(deck.width * scale)),
      height: Math.max(1, Math.round(deck.height * scale)),
      slides
    };
    position = 0;
    showSlide();
    preview.hidden = false;
    status.textContent = slides.length === 1
      ? "1 slide pronto. Confira a prévia abaixo."
      : `${slides.length} slides prontos. Confira a prévia abaixo.`;
  } catch (error) {
    clearPreview();
    status.textContent = `Não foi possível converter a apresentação. ${error.message || ""}`;
  } finally {
    deck?.dispose?.();
    convert.disabled = input.disabled = false;
  }
});

input.addEventListener("change", () => {
  clearPreview();
  status.textContent = "";
});
prev.addEventListener("click", () => { if (prepared?.slides.length && position > 0) { position -= 1; showSlide(); } });
next.addEventListener("click", () => { if (prepared?.slides.length && position < prepared.slides.length - 1) { position += 1; showSlide(); } });
backColor.addEventListener("input", applyColors);
nextColor.addEventListener("input", applyColors);

download.addEventListener("click", async () => {

  download.disabled = input.disabled = convert.disabled = true;
  status.textContent = "Enviando ao Moodle e gerando o ZIP…";
  try {
    await paint();
    const data = new FormData();
    data.append("sesskey", get("scormmedia").dataset.sesskey);
    data.append("title", get("lesson-title").value.trim());
    data.append("back", backColor.value);
    data.append("next", nextColor.value);
    data.append("source", input.files[0]);
    if (prepared.slides.length) {
      const files = {};
      for (const slide of prepared.slides) files[slide.file] = new Uint8Array(await slide.image.arrayBuffer());
      data.append("prepared", new Blob([zipSync(files, {level:0})], {type:"application/zip"}), "slides.zip");
    }
    const response = await fetch("download.php", {method:"POST", body:data, credentials:"same-origin"});
    const type = response.headers.get("content-type") || "";
    if (!response.ok || !type.includes("application/zip")) {
      let message = "O servidor recusou o envio. Confira sua sessão e post_max_size = 128M.";
      if (type.includes("application/json")) message = (await response.json()).error || message;
      throw new Error(message);
    }
    if (downloadUrl) URL.revokeObjectURL(downloadUrl);
    downloadUrl = URL.createObjectURL(await response.blob());
    const link = document.createElement("a");
    link.href = downloadUrl;
    link.download = (get("lesson-title").value.trim().replace(/[<>:"/\\|?*]/g,"_") || "aula") + "_SCORM12.zip";
    document.body.append(link);
    link.click();
    link.remove();
    status.textContent = "ZIP pronto. Confira os downloads do navegador.";
  } catch (error) {
    status.textContent = error.message || "Não foi possível gerar o pacote.";
  } finally {
    download.disabled = input.disabled = convert.disabled = false;
  }
});
