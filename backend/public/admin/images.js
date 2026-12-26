/* Floréa admin: client-side WebP resizing + product gallery (upload, change or edit one in its place, reorder with buttons, delete). */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var SIZES = [1200, 800, 400];
  var OFFLINE = "ماقدرناش نحفظ، النت ممكن يكون فصل";

  function load(file) {
    if (window.createImageBitmap) {
      return createImageBitmap(file, { imageOrientation: "from-image" }).catch(function () { return viaImg(file); });
    }
    return viaImg(file);
  }
  FA.readPhoto = load; // for photo-edit.js
  function viaImg(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error("decode")); };
      img.src = url;
    });
  }
  /* WebP when the browser can encode it; iOS Safari silently returns PNG, so fall back to JPEG (the server converts). */
  function toBlob(canvas) {
    return new Promise(function (resolve, reject) {
      canvas.toBlob(function (b) {
        if (b && b.type === "image/webp") return resolve(b);
        canvas.toBlob(function (j) {
          if (j && j.type === "image/jpeg") resolve(j); else reject(new Error("webp"));
        }, "image/jpeg", 0.85);
      }, "image/webp", 0.85);
    });
  }

  /* A File, or a photo already read (a bitmap or a canvas) -> { w1200, w800, w400 } WebP blobs, width = min(original width, size). */
  FA.resizeToWebp = function (file) {
    return (file instanceof Blob ? load(file) : Promise.resolve(file)).then(function (src) {
      var sw = src.width || src.naturalWidth, sh = src.height || src.naturalHeight;
      return Promise.all(SIZES.map(function (size) {
        var w = Math.min(sw, size), h = Math.round(sh * (w / sw));
        var c = document.createElement("canvas");
        c.width = w; c.height = h;
        var ctx = c.getContext("2d");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(src, 0, 0, w, h);
        return toBlob(c);
      })).then(function (b) {
        if (src.close) src.close();
        return { w1200: b[0], w800: b[1], w400: b[2] };
      });
    });
  };

  var root = document.getElementById("images");
  if (!root) return;
  var list = root.querySelector("[data-gallery]"), input = document.getElementById("img-input");
  var status = root.querySelector("[data-status]"), prog = root.querySelector("[data-progress]");
  var noImg = root.querySelector("[data-no-image]"), review = root.querySelector("[data-review]"), share = root.querySelector("[data-share]");
  var base = root.dataset.url, images = JSON.parse(root.dataset.images || "[]"), busy = false, spot = null;
  var CHANGE = '<path d="M3 12a9 9 0 0 1 15.7-6L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15.7 6L3 16"/><path d="M3 21v-5h5"/>';
  var EDIT = '<path d="M4 20l1-4.5L16.3 4.2a2 2 0 0 1 2.9 0l.6.6a2 2 0 0 1 0 2.9L8.5 19z"/><path d="M14 6.5l3.5 3.5"/>';
  var one = document.createElement("input"); // «تغيير»: one file, for the photo at `spot`
  one.type = "file"; one.accept = input.accept; one.hidden = true; root.appendChild(one);

  function loginRedirect() { location.href = "/admin/login?next=" + encodeURIComponent(location.pathname + location.search); }
  function say(t) { status.textContent = t || ""; }
  function problem(r) {
    if (r.status === 401 || r.status === 419) { loginRedirect(); return; }
    var msg = r.data && r.data.errors ? [].concat(Object.values(r.data.errors)[0])[0] : (r.data && r.data.message) || OFFLINE;
    FA.toast(msg, "error");
  }

  function render() {
    list.textContent = "";
    document.dispatchEvent(new CustomEvent("fa:photos", { detail: images.slice() })); // the sizes pick theirs from these (sizes.js)
    noImg.hidden = images.length > 0;
    share.hidden = images.length === 0;
    if (images.length && share.dataset.of !== images[0]) { share.dataset.of = images[0]; share.querySelector("img").src = share.dataset.src + "?v=" + encodeURIComponent(images[0].slice(-60)); }
    images.forEach(function (url, i) {
      var li = document.createElement("li"), img = document.createElement("img");
      img.src = url; img.alt = "صورة " + (i + 1); img.loading = "lazy"; img.width = 160; img.height = 200;
      li.appendChild(img);
      if (i === 0) { var f = document.createElement("p"); f.className = "first"; f.textContent = "الصورة الأساسية"; li.appendChild(f); }
      var tools = document.createElement("div"); tools.className = "bar bar--tools";
      tools.appendChild(icon(btn("تغيير", false, function () { spot = { i: i, seen: url }; one.value = ""; one.click(); }, "تغيير الصورة " + (i + 1)), CHANGE, "حط صورة تانية مكان دي (نفس المكان)"));
      tools.appendChild(icon(btn("تعديل", false, function () { edit({ i: i, seen: url }); }, "تعديل الصورة " + (i + 1)), EDIT, "قص الصورة أو لفها أو ظبط إضاءتها"));
      li.appendChild(tools);
      var bar = document.createElement("div"); bar.className = "bar";
      // RTL: "before" means toward the start (right side), "after" toward the end.
      bar.appendChild(btn("قبل", i === 0, function () { move(i, i - 1); }, "حرّك الصورة " + (i + 1) + " قبل"));
      bar.appendChild(btn("بعد", i === images.length - 1, function () { move(i, i + 1); }, "حرّك الصورة " + (i + 1) + " بعد"));
      var d = btn("امسح", false, function () { remove(i); }, "امسح الصورة " + (i + 1));
      d.classList.add("btn--danger");
      bar.appendChild(d);
      li.appendChild(bar);
      list.appendChild(li);
    });
  }
  function btn(text, disabled, fn, label) {
    var b = document.createElement("button");
    b.type = "button"; b.className = "btn btn--sm"; b.textContent = text; b.disabled = busy || disabled;
    if (disabled) b.dataset.off = "";
    b.setAttribute("aria-label", label); b.addEventListener("click", fn);
    return b;
  }
  function icon(b, paths, title) {
    b.title = title; b.insertAdjacentHTML("afterbegin", '<svg viewBox="0 0 24 24" aria-hidden="true">' + paths + "</svg>");
    return b;
  }
  /* one job at a time: the places of the photos must not move while one of them is changing */
  function hold(on) {
    busy = input.disabled = on;
    if (!on) input.value = "";
    list.querySelectorAll("button").forEach(function (b) { b.disabled = on || "off" in b.dataset; });
  }

  function move(from, to) {
    if (to < 0 || to >= images.length) return;
    var order = images.map(function (_, i) { return i; });
    order.splice(to, 0, order.splice(from, 1)[0]);
    FA.request(base, { method: "PUT", body: { order: order } }).then(function (r) {
      if (!r.ok) return problem(r);
      images = r.data.images; render(); FA.toast("اتغيّر الترتيب");
    }).catch(function () { FA.toast(OFFLINE, "error"); });
  }
  function remove(i) {
    if (!window.confirm("تمسح الصورة دي؟")) return;
    FA.request(base + "/" + i, { method: "DELETE" }).then(function (r) {
      if (!r.ok) return problem(r);
      images = r.data.images; render(); FA.toast("اتمسحت الصورة");
    }).catch(function () { FA.toast(OFFLINE, "error"); });
  }

  /* photos that fit go up at once; the others wait for a look (photo-fit.js). `at`: the photo whose place the file takes */
  function take(files, at) {
    var good = [], look = [];
    hold(true); say("بنراجع الصور…");
    Array.prototype.slice.call(files).reduce(function (before, file) {
      return before.then(function () { return load(file); }).then(function (src) {
        var check = FA.photoNotes(src);
        if (check.notes.length) look.push({ src: src, check: check }); else good.push(src);
      });
    }, Promise.resolve()).then(function () {
      say("");
      if (!look.length) return good;
      var looked = FA.reviewPhotos(review, look);
      if (at) review.scrollIntoView({ block: "start", behavior: "smooth" }); // the photo may be far above it
      return looked.then(function (list) {
        return good.concat(list.map(function (p) { return FA.fitPhoto(p.src, p.mode); }));
      });
    }).then(function (list) {
      if (list.length) upload(list, at); else hold(false);
    }).catch(function () {
      FA.toast("الصورة دي مش مدعومة. جرّب صورة JPG أو PNG.", "error"); say(""); hold(false);
    });
  }

  /* read through the dashboard, in its biggest size: the store's own photos are on another address, closed to this page */
  function edit(at) {
    FA.editPhoto(fetch(base + "/" + at.i + "/file", { credentials: "same-origin", headers: { "X-Requested-With": "XMLHttpRequest" } }).then(function (res) {
      if (res.status === 401 || res.status === 419) loginRedirect();
      if (!res.ok) throw new Error("file");
      return res.blob();
    }), function (blob) { upload([blob], at); });
  }

  function upload(files, at) {
    var todo = files.slice(), n = todo.length, done = 0;
    hold(true); prog.hidden = false;
    if (at && list.children[at.i]) list.children[at.i].setAttribute("aria-busy", "true");
    function bar() { prog.firstElementChild.style.width = Math.round((done / n) * 100) + "%"; }
    bar();
    function next() {
      var file = todo.shift();
      if (!file) return Promise.resolve();
      say("بنجهّز الصورة " + (done + 1) + " من " + n + "…");
      return FA.resizeToWebp(file).then(function (s) {
        var fd = new FormData();
        ["w1200", "w800", "w400"].forEach(function (k) {
          fd.append(k, s[k], "i-" + k.slice(1) + (s[k].type === "image/jpeg" ? ".jpg" : ".webp"));
        });
        if (at) fd.append("seen", at.seen);
        say("بنرفع الصورة " + (done + 1) + " من " + n + "…");
        return FA.request(at ? base + "/" + at.i : base, { body: fd });
      }).then(function (r) {
        if (!r.ok) {
          if (r.data && r.data.images) { images = r.data.images; render(); } // changed from another page: the list as it is now
          problem(r); throw new Error("stop");
        }
        images = r.data.images; done++; bar(); render();
        return next();
      });
    }
    next().then(function () { FA.toast(at ? "الصورة اتغيّرت" : n > 1 ? "اترفعوا " + n + " صور" : "اترفعت الصورة"); say(""); })
      .catch(function (e) { if (e.message !== "stop") { FA.toast(e.message === "decode" || e.message === "webp" ? "الصورة دي مش مدعومة. جرّب صورة JPG أو PNG." : OFFLINE, "error"); } say(""); })
      .then(function () {
        hold(false); prog.hidden = true;
        var li = at && list.children[at.i];
        if (li) { li.removeAttribute("aria-busy"); li.querySelector("button").focus(); } // back to the photo, wherever the page was
      });
  }

  input.addEventListener("change", function () { if (input.files && input.files.length) take(input.files); });
  one.addEventListener("change", function () { if (one.files && one.files.length) take(one.files, spot); });
  render();
})();
