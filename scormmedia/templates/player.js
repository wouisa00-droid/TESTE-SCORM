"use strict";

function findApi(start) {
  let current = start;
  for (let depth = 0; current && depth < 20; depth += 1) {
    try {
      if (current.API && typeof current.API.LMSInitialize === "function") return current.API;
      if (current.parent === current) break;
      current = current.parent;
    } catch {
      break;
    }
  }
  return null;
}


const video = document.getElementById("media");
if (video) {
 const api = findApi(window) || findApi(window.opener);
 const connected = api && api.LMSInitialize("") === "true";
 const tracking = connected && !["browse","review"].includes(api.LMSGetValue("cmi.core.lesson_mode"));
 let done = connected && ["completed","passed","failed"].includes(api.LMSGetValue("cmi.core.lesson_status"));
 let ended = false;
 let lastSave = 0;
 const status = document.getElementById("status");
 document.getElementById("counter").textContent = "Reproduza a mídia até o final";
 document.querySelector("nav").hidden = true;
 function save() {
  if (!tracking || ended) return;
  api.LMSSetValue("cmi.core.lesson_location", String(Math.floor(video.currentTime || 0)));
  api.LMSSetValue("cmi.core.exit", done ? "" : "suspend");
  if (api.LMSCommit("") !== "true") status.textContent = "O Moodle não confirmou o salvamento.";
 }
 if (tracking && !done) api.LMSSetValue("cmi.core.lesson_status","incomplete");
 video.addEventListener("loadedmetadata", () => {
  const bookmark = connected ? Number(api.LMSGetValue("cmi.core.lesson_location")) : 0;
  if (Number.isFinite(bookmark) && bookmark > 0 && bookmark < video.duration) video.currentTime = bookmark;
 });
 video.addEventListener("timeupdate", () => { if (Date.now()-lastSave>10000) { lastSave=Date.now(); save(); } });
 video.addEventListener("pause", save);
 video.addEventListener("ended", () => {
  if (tracking && !done) done = api.LMSSetValue("cmi.core.lesson_status","completed") === "true";
  save();
 });
 window.addEventListener("pagehide", event => {
  if (!connected || ended || event.persisted) return;
  save(); ended=true; api.LMSFinish("");
 });
} else {
const frame = document.getElementById("slide");
const prev = document.getElementById("previous");
const next = document.getElementById("next");
const counter = document.getElementById("counter");
const status = document.getElementById("status");
const slides = JSON.parse(document.getElementById("slide-data").textContent);
const api = findApi(window) || findApi(window.opener);
const connected = api && api.LMSInitialize("") === "true";
const mode = connected ? api.LMSGetValue("cmi.core.lesson_mode") : "";
const tracking = connected && mode !== "browse" && mode !== "review";
const bookmark = connected ? api.LMSGetValue("cmi.core.lesson_location") : "";
let index = /^\d+$/.test(bookmark) && Number(bookmark) >= 1 && Number(bookmark) <= slides.length
  ? Number(bookmark) - 1 : 0;
const initialStatus = connected ? api.LMSGetValue("cmi.core.lesson_status") : "";
let completed = ["completed", "passed", "failed"].includes(initialStatus);
let ended = false;

function display() {
  const slide = slides[index];
  counter.textContent = `Slide ${index + 1} de ${slides.length}`;
  status.textContent = "";
  prev.disabled = index === 0;
  next.disabled = index === slides.length - 1;
  frame.alt = slide.text || `Slide ${index + 1}`;
  frame.src = slide.file;
}

frame.addEventListener("load", () => {
  if (!tracking || ended) return;
  api.LMSSetValue("cmi.core.lesson_location", String(index + 1));
  if (!completed && index === slides.length - 1) {
    completed = api.LMSSetValue("cmi.core.lesson_status", "completed") === "true";
  } else if (!completed) {
    api.LMSSetValue("cmi.core.lesson_status", "incomplete");
  }
  api.LMSSetValue("cmi.core.exit", completed ? "" : "suspend");
  if (api.LMSCommit("") !== "true") {
    status.textContent = "O Moodle não confirmou o salvamento do progresso.";
  }
});

frame.addEventListener("error", () => {
  status.textContent = "O slide não pôde ser carregado. Reabra a apresentação para tentar novamente.";
});

function move(step) {
  const target = index + step;
  if (target >= 0 && target < slides.length) {
    index = target;
    display();
  }
}

prev.addEventListener("click", () => move(-1));
next.addEventListener("click", () => move(1));
document.addEventListener("keydown", event => {
  if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.repeat) return;
  if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
    event.preventDefault();
    move(event.key === "ArrowLeft" ? -1 : 1);
  }
});

window.addEventListener("pagehide", event => {
  if (!connected || ended || event.persisted) return;
  ended = true;
  api.LMSFinish("");
});

display();

}

for (const [id, variable] of [["previous","--back"],["next","--next"]]) {
 const button=document.getElementById(id);
 const hex=getComputedStyle(document.documentElement).getPropertyValue(variable).trim();
 const values=hex.slice(1).match(/../g).map(v=> {
  const n=parseInt(v,16)/255; return n<=0.04045 ? n/12.92 : ((n+0.055)/1.055)**2.4;
 });
 button.style.color=0.2126*values[0]+0.7152*values[1]+0.0722*values[2]>0.17913 ? "#000" : "#fff";
}
