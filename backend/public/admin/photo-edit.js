/* Floréa admin, «تعديل»: a photo opened on the device to cut it by dragging and zooming in a 4:5 frame, turn it, light it, or
   show all of it on a filled ground (photo-fit.js). What is seen and what is saved come from the same drawing. */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var RATIO = 4 / 5, MAX = 1500, WORK = MAX * 2, ZOOM = 4; // a phone's canvas has a size limit: a bigger photo is shrunk to WORK first
  var OPEN_FAILED = "مقدرناش نفتح الصورة. جرّب تاني.", SAVE_FAILED = "حصلت مشكلة في تجهيز الصورة. جرّب تاني.";
  /* Safari has no canvas filter: there the light is worked out pixel by pixel */
  var FILTER = typeof CanvasRenderingContext2D !== "undefined" && "filter" in CanvasRenderingContext2D.prototype;

  var HTML = '<h2 id="pe-title" tabindex="-1">تعديل الصورة</h2>' +
    '<p class="hint">اللي جوه الإطار هو اللي هيظهر في المتجر. اسحب الصورة جوه الإطار لتحريكها.</p>' +
    '<div class="pe-frame"><canvas role="img" aria-label="شكل الصورة في المتجر"></canvas><p data-msg role="status">بنفتح الصورة…</p></div>' +
    '<p class="form-error" data-error role="alert" hidden></p>' +
    '<div class="pe-tools"><button type="button" class="btn btn--sm" data-mode="cut" aria-pressed="true" title="قص الصورة على مقاس المتجر">قص</button>' +
    '<button type="button" class="btn btn--sm" data-mode="whole" aria-pressed="false" title="الصورة كاملة من غير قص، والخلفية بتكمل لوحدها">كاملة</button>' +
    '<button type="button" class="btn btn--sm" data-turn aria-label="لف الصورة" title="لف الصورة ربع لفة"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.5 0 4.9 1 6.7 2.7L21 8"/><path d="M21 3v5h-5"/></svg></button></div>' +
    '<label class="pe-slide" data-zoom><span>تكبير</span><input type="range" min="1" max="' + ZOOM + '" step="0.01" value="1"></label>' +
    '<label class="pe-slide" data-light><span>الإضاءة</span><input type="range" min="0.7" max="1.6" step="0.01" value="1"></label>' +
    '<div class="pe-acts"><button type="button" class="btn" data-cancel>إلغاء</button><button type="button" class="btn btn--primary" data-save></button></div>';

  function size(src) { return { w: src.naturalWidth || src.width, h: src.naturalHeight || src.height }; }
  function canvas(w, h) {
    var c = document.createElement("canvas"); c.width = Math.max(1, Math.round(w)); c.height = Math.max(1, Math.round(h));
    return c;
  }
  function between(v, min, max) { return Math.min(Math.max(v, min), max); }
  /* a decoded photo holds tens of megabytes: given back at once, not when the browser gets to it */
  function free(src) { if (src && src.close) src.close(); else if (src && src.getContext) src.width = src.height = 0; }

  function working(src) {
    var s = size(src), k = WORK / Math.max(s.w, s.h);
    if (!s.w || !s.h) throw new Error("empty");
    if (k >= 1) return src;
    var c = canvas(s.w * k, s.h * k), x = c.getContext("2d");
    x.imageSmoothingQuality = "high"; x.drawImage(src, 0, 0, c.width, c.height);
    free(src);
    return c;
  }
  function brighten(x, k) {
    var img = x.getImageData(0, 0, x.canvas.width, x.canvas.height), d = img.data; // above 255 is kept at 255 by itself
    for (var i = 0; i < d.length; i += 4) { d[i] *= k; d[i + 1] *= k; d[i + 2] *= k; }
    x.putImageData(img, 0, 0);
  }

  /* file: a Blob, or a promise of one (the window opens at once and waits for it). done(blob) only when the shop says so */
  FA.editPhoto = function (file, done) {
    var src = null, all = null, whole = false, zoom = 1, light = 1, mid = null, drag = null;
    var dlg = document.createElement("dialog");
    dlg.className = "dlg dlg--photo"; dlg.setAttribute("aria-labelledby", "pe-title"); dlg.innerHTML = HTML;
    var part = function (k) { return dlg.querySelector("[data-" + k + "]"); };
    var view = dlg.querySelector("canvas"), modes = dlg.querySelectorAll("[data-mode]"), zoomer = part("zoom").lastElementChild, lamp = part("light").lastElementChild;

    /* «إلغاء» always works: a photo that never gets ready does not hold the shop here */
    function lock(on, text) {
      dlg.querySelectorAll("button:not([data-cancel]),input").forEach(function (el) { el.disabled = on; });
      part("save").textContent = text || "تمام، استخدمها";
    }
    function problem(text) { part("error").textContent = text; part("error").hidden = !text; }

    /* what the frame shows, in the photo's own pixels */
    function shown() {
      var s = size(whole ? all : src);
      if (whole) return { x: 0, y: 0, w: s.w, h: s.h };
      var w = Math.min(s.w, s.h * RATIO) / zoom, h = w / RATIO;
      return { x: between(mid.x - w / 2, 0, s.w - w), y: between(mid.y - h / 2, 0, s.h - h), w: w, h: h };
    }
    function paint(c) {
      var x = c.getContext("2d"), r = shown();
      x.fillStyle = "#F7EFE7"; x.fillRect(0, 0, c.width, c.height); // --ivory, under a photo with a see-through ground
      x.imageSmoothingQuality = "high";
      if (FILTER) x.filter = "brightness(" + light + ")";
      x.drawImage(whole ? all : src, r.x, r.y, r.w, r.h, 0, 0, c.width, c.height);
      if (FILTER) x.filter = "none"; else if (light !== 1) brighten(x, light);
    }
    function draw() {
      if (!src) return;
      var w = Math.round(view.clientWidth * (window.devicePixelRatio || 1));
      if (view.width !== w) { view.width = w; view.height = Math.round(w / RATIO); }
      paint(view);
    }
    function use(next) {
      free(all); all = null;
      if (src && src !== next) free(src);
      src = next; zoom = 1; zoomer.value = 1;
      mid = { x: size(src).w / 2, y: size(src).h / 2 };
    }
    /* a photo that is 4:5 already has no ground to fill, and must not melt into one */
    function fill() {
      if (!whole || all) return;
      var s = size(src);
      all = FA.fitPhoto(src, Math.abs(s.w / s.h / RATIO - 1) < 0.01 ? "cut" : "whole");
    }
    function safely(fn) {
      return function (e) { try { problem(""); fn(e); } catch (err) { problem(SAVE_FAILED); } };
    }

    modes.forEach(function (b) {
      b.addEventListener("click", safely(function () {
        whole = b.dataset.mode === "whole";
        modes.forEach(function (o) { o.setAttribute("aria-pressed", String(o === b)); });
        part("zoom").hidden = whole; view.classList.toggle("is-whole", whole);
        fill(); draw();
      }));
    });
    part("turn").addEventListener("click", safely(function () {
      var s = size(src), c = canvas(s.h, s.w), x = c.getContext("2d");
      x.translate(c.width, 0); x.rotate(Math.PI / 2); x.drawImage(src, 0, 0);
      use(c); fill(); draw();
    }));
    zoomer.addEventListener("input", safely(function () { zoom = Number(zoomer.value); draw(); }));
    lamp.addEventListener("input", safely(function () { light = Number(lamp.value); draw(); }));
    view.addEventListener("wheel", function (e) {
      if (!src || whole || zoomer.disabled) return;
      e.preventDefault();
      zoom = between(zoom - e.deltaY / 500, 1, ZOOM); zoomer.value = zoom; draw();
    }, { passive: false });

    view.addEventListener("pointerdown", function (e) {
      if (!src || whole || drag || zoomer.disabled) return; // one finger moves it; a second one does not make it jump
      view.setPointerCapture(e.pointerId); drag = { id: e.pointerId, x: e.clientX, y: e.clientY };
    });
    view.addEventListener("pointermove", function (e) {
      if (!drag || drag.id !== e.pointerId) return;
      var r = shown(), k = r.w / view.clientWidth;
      mid = { x: r.x + r.w / 2 - (e.clientX - drag.x) * k, y: r.y + r.h / 2 - (e.clientY - drag.y) * k };
      drag.x = e.clientX; drag.y = e.clientY;
      draw();
    });
    ["pointerup", "pointercancel"].forEach(function (t) { view.addEventListener(t, function (e) { if (drag && drag.id === e.pointerId) drag = null; }); });

    part("save").addEventListener("click", function () {
      problem(""); drag = null; lock(true, "بنجهّز…");
      function failed() { lock(false); problem(SAVE_FAILED); }
      try {
        var h = Math.min(MAX, Math.round(shown().h)), out = canvas(h * RATIO, h);
        paint(out);
        out.toBlob(function (blob) {
          free(out);
          if (!dlg.open) return; // closed while it was getting ready
          if (!blob) { failed(); return; }
          dlg.close(); done(blob);
        }, "image/jpeg", 0.92);
      } catch (e) { failed(); }
    });
    part("cancel").addEventListener("click", function () { dlg.close(); });
    dlg.addEventListener("close", function () { free(src); free(all); src = all = null; dlg.remove(); });

    lock(true);
    document.body.appendChild(dlg); dlg.showModal(); document.getElementById("pe-title").focus();
    Promise.resolve(file).then(FA.readPhoto).then(function (pic) {
      if (!dlg.open) { free(pic); return; }
      use(working(pic)); draw();
      part("msg").hidden = true; lock(false);
    }).catch(function () { free(src); src = null; part("msg").textContent = OPEN_FAILED; });
  };
})();
