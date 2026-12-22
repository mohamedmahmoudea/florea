/* «مقاس الورق» (partials/papers): the paper last printed on stays chosen, the printer is the same one every day. And the invoice page itself (orders/invoice-print). */
(function () {
  "use strict";

  function saved(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }
  function keep(key, paper) { try { localStorage.setItem(key, paper); } catch (e) { /* private mode: the choice just isn't remembered */ } }

  /* every group of radios: put the last choice back (a size nobody offers any more is left alone), and remember a new one */
  function group(box) {
    var inputs = Array.prototype.slice.call(box.querySelectorAll("input")), last = saved(box.dataset.papers);
    var note = box.parentNode.querySelector("[data-paper-a3]");
    var changed = function () {
      var paper = inputs.filter(function (i) { return i.checked; })[0].value;
      if (note) note.hidden = paper !== "a3";
      box.dispatchEvent(new CustomEvent("fa:paper", { detail: paper }));
    };
    inputs.forEach(function (i) { if (i.value === last) i.checked = true; });
    box.addEventListener("change", function (e) { keep(box.dataset.papers, e.target.value); changed(); });
    changed();
  }

  /* The invoice on the screen is as wide as its paper, and is printed on that size. A roll is cut where the invoice ends, and only
     the browser knows where that is: its page gets the height the invoice has now. */
  function invoice(sheet, box) {
    var page = document.getElementById("page-size"), pdf = document.querySelector("[data-invoice-pdf]"), roll = 0;
    var measure = function () {
      if (!roll) return;
      var h = Math.ceil((sheet.offsetHeight / 96) * 25.4) + 2;
      page.textContent = "@page{size:" + roll + "mm " + Math.max(h, roll + 1) + "mm;margin:0}";
    };
    box.addEventListener("fa:paper", function (e) {
      var paper = e.detail;
      roll = paper.charAt(0) === "r" ? parseInt(paper.slice(1), 10) : 0;
      sheet.className = "sheet sheet--" + paper + (roll ? " sheet--roll" : "");
      if (!roll) page.textContent = "@page{size:" + paper.toUpperCase() + ";margin:" + (paper === "a4" ? 12 : 8) + "mm}";
      pdf.href = pdf.dataset.invoicePdf + "?paper=" + paper;
      measure();
    });
    if (window.ResizeObserver) new ResizeObserver(measure).observe(sheet); // the font may settle after the first look
    window.addEventListener("beforeprint", measure);
  }

  document.addEventListener("DOMContentLoaded", function () {
    var sheet = document.querySelector("[data-invoice]"), box = document.querySelector("[data-papers]");
    if (sheet && box) invoice(sheet, box);
    document.querySelectorAll("[data-papers]").forEach(group);
  });
})();
