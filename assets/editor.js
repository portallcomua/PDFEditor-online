(function () {
  "use strict";
  var cfg = window.PDFEO_CONFIG || {};
  var strings = cfg.strings || {};
  if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = "https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js";
  }
  function t(key, fallback) { return strings[key] || fallback || key; }
  function init(root) {
    var $ = function (s) { return root.querySelector(s); };
    var state = { pdf: null, source: null, page: 0, zoom: 1, tool: "select", busy: false, pdfjs: null };
    var wrap = $("[data-page-wrap]"), status = $("[data-status]"), thumbs = $("[data-thumbnails]");
    var pageLabel = $("[data-page]"), zoomLabel = $("[data-zoom]");
    var adBox = $("[data-ad-project]");
    if (adBox) {
      var adSlug = adBox.getAttribute("data-ad-project");
      fetch((cfg.adApiBase || window.location.origin) + "/wp-json/uapm/v1/ad/" + encodeURIComponent(adSlug), { credentials: "omit" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) { if (data && data.active && data.html) { adBox.innerHTML = data.html; } })
        .catch(function () {});
    }
    function say(message) { status.textContent = message; }
    function setBusy(value, message) { state.busy = value; root.classList.toggle("is-busy", value); if (message) say(message); }
    function currentPage() { return state.pdf ? state.pdf.getPage(state.page + 1) : Promise.reject(new Error("No PDF")); }
    function refreshButtons() {
      var total = state.pdf ? state.pdf.numPages : 0;
      $("[data-prev]").disabled = !total || state.page <= 0;
      $("[data-next]").disabled = !total || state.page >= total - 1;
      $("[data-download]").disabled = !state.source || state.busy;
      $("[data-delete]").disabled = !total || total <= 1;
      $("[data-rotate]").disabled = !total;
      pageLabel.textContent = total ? (state.page + 1) + " / " + total : "0 / 0";
      zoomLabel.textContent = Math.round(state.zoom * 100) + "%";
    }
    function pdfBytes(file) { return file.arrayBuffer(); }
    async function openFile(file) {
      if (!file) return;
      if (!/\.pdf$/i.test(file.name) && file.type !== "application/pdf") { say("Please choose a PDF file."); return; }
      setBusy(true, t("working", "Loading PDF…"));
      try {
        var bytes = await pdfBytes(file);
        state.source = new Uint8Array(bytes);
        state.pdf = await window.pdfjsLib.getDocument({ data: state.source.slice() }).promise;
        state.page = 0; state.zoom = 1;
        await renderAll();
        refreshButtons(); say(file.name);
      } catch (e) { console.error(e); say(t("error", "Could not open this PDF.")); }
      finally { setBusy(false); }
    }
    async function renderPage() {
      if (!state.pdf) return;
      var page = await currentPage();
      var viewport = page.getViewport({ scale: state.zoom * 1.15 });
      wrap.innerHTML = "";
      var canvas = document.createElement("canvas");
      var context = canvas.getContext("2d", { alpha: false });
      canvas.width = Math.ceil(viewport.width); canvas.height = Math.ceil(viewport.height);
      canvas.className = "pdfeo-pdf-canvas";
      wrap.style.width = canvas.width + "px"; wrap.style.height = canvas.height + "px";
      wrap.appendChild(canvas);
      await page.render({ canvasContext: context, viewport: viewport }).promise;
      var textLayer = document.createElement("div");
      textLayer.className = "pdfeo-text-layer";
      textLayer.style.width = canvas.width + "px"; textLayer.style.height = canvas.height + "px";
      wrap.appendChild(textLayer);
      var textContent = await page.getTextContent();
      if (window.pdfjsLib.renderTextLayer) {
        var task = window.pdfjsLib.renderTextLayer({ textContentSource: textContent, container: textLayer, viewport: viewport, textDivs: [] });
        if (task && task.promise) { try { await task.promise; } catch (_) {} }
      }
      refreshButtons();
    }
    async function renderAll() {
      await renderPage(); thumbs.innerHTML = "";
      for (var i = 0; i < state.pdf.numPages; i++) {
        (function (index) {
          var b = document.createElement("button"); b.type = "button"; b.className = "pdfeo-thumb" + (index === state.page ? " is-current" : "");
          b.textContent = "Page " + (index + 1); b.addEventListener("click", async function () { state.page = index; await renderAll(); });
          thumbs.appendChild(b);
        })(i);
      }
    }
    function setTool(tool) {
      state.tool = tool;
      root.querySelectorAll("[data-tool]").forEach(function (b) { b.classList.toggle("is-active", b.getAttribute("data-tool") === tool); });
      wrap.dataset.tool = tool;
    }
    function canvasPoint(event) {
      var r = wrap.getBoundingClientRect();
      return { x: (event.clientX - r.left) * (wrap.clientWidth / r.width), y: (event.clientY - r.top) * (wrap.clientHeight / r.height) };
    }
    wrap.addEventListener("click", async function (event) {
      if (!state.pdf || state.tool !== "text") return;
      var value = window.prompt(t("textPrompt", "Enter text to add:"), "");
      if (!value) return;
      var p = canvasPoint(event); var page = await currentPage(); var viewport = page.getViewport({ scale: state.zoom * 1.15 });
      var point = viewport.convertToPdfPoint(p.x, p.y);
      state.pendingText = { text: value, x: point[0], y: point[1], page: state.page };
      say("Text queued. Download to apply it.");
    });
    var drag = null;
    wrap.addEventListener("pointerdown", function (e) {
      if (!state.pdf || state.tool !== "whiteout") return;
      drag = canvasPoint(e); wrap.setPointerCapture(e.pointerId);
    });
    wrap.addEventListener("pointerup", async function (e) {
      if (!drag || !state.pdf) return;
      var end = canvasPoint(e); var page = await currentPage(); var viewport = page.getViewport({ scale: state.zoom * 1.15 });
      var a = viewport.convertToPdfPoint(drag.x, drag.y), b = viewport.convertToPdfPoint(end.x, end.y);
      state.whiteouts = state.whiteouts || [];
      state.whiteouts.push({ page: state.page, x: Math.min(a[0], b[0]), y: Math.min(a[1], b[1]), w: Math.abs(b[0] - a[0]), h: Math.abs(b[1] - a[1]) });
      drag = null; say("Area queued for covering. Download to apply it.");
    });
    async function exportPdf() {
      if (!state.source || state.busy) return;
      setBusy(true, t("working", "Preparing PDF…"));
      try {
        var lib = window.PDFLib;
        var doc = await lib.PDFDocument.load(state.source, { ignoreEncryption: false });
        (state.whiteouts || []).forEach(function (item) {
          var page = doc.getPage(item.page);
          page.drawRectangle({ x: item.x, y: item.y, width: item.w, height: item.h, color: lib.rgb(1, 1, 1), borderWidth: 0 });
        });
        if (state.pendingText) {
          var item = state.pendingText; var page = doc.getPage(item.page);
          var font = await doc.embedFont(lib.StandardFonts.Helvetica);
          page.drawText(item.text, { x: item.x, y: item.y, size: 12, font: font, color: lib.rgb(0, 0, 0) });
        }
        var bytes = await doc.save();
        var blob = new Blob([bytes], { type: "application/pdf" });
        var url = URL.createObjectURL(blob); var a = document.createElement("a");
        a.href = url; a.download = "edited-document.pdf"; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 30000);
        say(t("saved", "Your PDF is ready."));
      } catch (e) { console.error(e); say(t("error", "Could not process this PDF file.")); }
      finally { setBusy(false); }
    }
    $("[data-open]").addEventListener("change", function (e) { openFile(e.target.files[0]); e.target.value = ""; });
    $("[data-merge]").addEventListener("change", async function (e) {
      var file = e.target.files[0]; e.target.value = ""; if (!file || !state.source) { say("Open the main PDF first."); return; }
      try {
        var base = await window.PDFLib.PDFDocument.load(state.source);
        var extra = await window.PDFLib.PDFDocument.load(await file.arrayBuffer());
        var copied = await base.copyPages(extra, extra.getPageIndices()); copied.forEach(function (p) { base.addPage(p); });
        state.source = await base.save(); state.pdf = await window.pdfjsLib.getDocument({ data: state.source.slice() }).promise;
        state.page = 0; state.whiteouts = []; state.pendingText = null; await renderAll(); say("PDF files merged.");
      } catch (err) { console.error(err); say(t("error", "Could not merge PDFs.")); }
    });
    $("[data-image]").addEventListener("change", async function (e) {
      var file = e.target.files[0]; e.target.value = ""; if (!file || !state.source) return;
      try {
        var bytes = await file.arrayBuffer(); var doc = await window.PDFLib.PDFDocument.load(state.source);
        var image = file.type === "image/png" ? await doc.embedPng(bytes) : await doc.embedJpg(bytes);
        var page = doc.getPage(state.page); var size = image.scale(0.35);
        page.drawImage(image, { x: 40, y: 40, width: Math.min(size.width, page.getWidth() / 2), height: Math.min(size.height, page.getHeight() / 2) });
        state.source = await doc.save(); state.pdf = await window.pdfjsLib.getDocument({ data: state.source.slice() }).promise;
        await renderAll(); say("Image added to the current page.");
      } catch (err) { console.error(err); say(t("error", "Could not add image.")); }
    });
    $("[data-download]").addEventListener("click", exportPdf);
    $("[data-prev]").addEventListener("click", async function () { if (state.page > 0) { state.page--; await renderAll(); } });
    $("[data-next]").addEventListener("click", async function () { if (state.pdf && state.page < state.pdf.numPages - 1) { state.page++; await renderAll(); } });
    $("[data-zoom-in]").addEventListener("click", async function () { state.zoom = Math.min(2.5, state.zoom + 0.1); await renderPage(); });
    $("[data-zoom-out]").addEventListener("click", async function () { state.zoom = Math.max(0.4, state.zoom - 0.1); await renderPage(); });
    $("[data-rotate]").addEventListener("click", async function () {
      if (!state.source) return;
      var doc = await window.PDFLib.PDFDocument.load(state.source); var p = doc.getPage(state.page);
      p.setRotation(window.PDFLib.degrees((p.getRotation().angle + 90) % 360)); state.source = await doc.save();
      state.pdf = await window.pdfjsLib.getDocument({ data: state.source.slice() }).promise; await renderAll();
    });
    $("[data-delete]").addEventListener("click", async function () {
      if (!state.source || state.pdf.numPages <= 1 || !window.confirm("Delete this page?")) return;
      var doc = await window.PDFLib.PDFDocument.load(state.source); doc.removePage(state.page); state.source = await doc.save();
      state.pdf = await window.pdfjsLib.getDocument({ data: state.source.slice() }).promise; state.page = Math.min(state.page, state.pdf.numPages - 1);
      state.whiteouts = []; state.pendingText = null; await renderAll();
    });
    root.querySelectorAll("[data-tool]").forEach(function (b) { b.addEventListener("click", function () { setTool(b.getAttribute("data-tool")); }); });
    refreshButtons();
  }
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-pdfeo]").forEach(init);
  });
})();