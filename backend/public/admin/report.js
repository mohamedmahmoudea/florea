/* The «تقرير» window (partials/report-panel), the period chips of «الأرباح», and «البيانات والتقارير». The file is a plain download: the page stays where it is. */
(function () {
  "use strict";
  var DAY = 86400000, MAX_DAYS = 366;

  function problem(form) {
    var picked = form.querySelector('[name="period"]:checked');
    if (!picked || picked.value !== "custom") return "";
    var from = form.elements.from.value, to = form.elements.to.value;
    if (!from || !to) return "اكتب يوم البداية ويوم النهاية.";
    if (from > to) return "يوم البداية لازم يكون قبل يوم النهاية أو نفس اليوم.";
    if ((Date.parse(to) - Date.parse(from)) / DAY + 1 > MAX_DAYS) return "الفترة لحد 366 يوم بس (سنة). قلّلها.";
    return "";
  }

  function periods(form) {
    var dates = form.querySelector("[data-period-dates]");
    if (!dates) return;
    var sync = function () {
      var on = form.querySelector('[name="period"]:checked').value === "custom";
      dates.hidden = !on;
      dates.querySelectorAll("input").forEach(function (i) { i.disabled = !on; }); // off = not in the address
    };
    form.addEventListener("change", function (e) { if (e.target.name === "period") sync(); });
    sync(); // the browser may have put back another choice
  }

  /* «البيانات والتقارير» counts the rows of the chosen period: another choice opens the page on it */
  function reload(form) {
    form.addEventListener("change", function (e) {
      if (!/^(period|from|to)$/.test(e.target.name) || (e.target.value === "custom" && e.target.name === "period") || problem(form)) return;
      location.href = form.getAttribute("action") + "?" + new URLSearchParams(new FormData(form));
    });
  }

  function say(form, text) {
    var box = form.querySelector("[data-report-error]");
    box.textContent = text;
    box.hidden = !text;
  }

  /* fields typed on the page after it loaded (the products search box) go with the report too */
  function live(form) {
    var map = JSON.parse(form.dataset.live || "{}"), note = form.querySelector("[data-report-filters]"), words = [];
    Object.keys(map).forEach(function (name) {
      var el = document.getElementById(map[name]), value = el ? el.value.trim() : "", input = form.querySelector('input[type="hidden"][name="' + name + '"]');
      if (!input) { input = document.createElement("input"); input.type = "hidden"; input.name = name; form.appendChild(input); }
      input.value = value;
      input.disabled = !value;
      if (value) words.push("بحث «" + value + "»");
    });
    if (!note) return;
    var text = note.querySelector("[data-text]");
    if (text.dataset.base === undefined) text.dataset.base = text.textContent.trim();
    var all = [text.dataset.base].concat(words).filter(Boolean);
    text.textContent = all.join("، ");
    note.hidden = !all.length;
  }

  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("form").forEach(periods);
    document.querySelectorAll("[data-period-reload]").forEach(reload);

    var dlg = document.getElementById("report"), open = document.querySelector("[data-report-open]");
    if (dlg && open) {
      open.addEventListener("click", function () { live(dlg.querySelector("form")); dlg.showModal(); });
      dlg.addEventListener("click", function (e) { if (e.target === dlg || e.target.closest("[data-close]")) dlg.close(); });
    }

    document.querySelectorAll("[data-report-form]").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        var bad = problem(form);
        say(form, bad);
        if (bad) { e.preventDefault(); return; }
        if (e.submitter && e.submitter.value === "xlsx") { // the paper is the PDF's only
          var papers = form.querySelectorAll('[name="paper"]');
          papers.forEach(function (i) { i.disabled = true; });
          setTimeout(function () { papers.forEach(function (i) { i.disabled = false; }); }, 0);
        }
        var wait = form.querySelector("[data-report-wait]");
        if (!wait || !e.submitter || e.submitter.name !== "format") return;
        wait.hidden = false;
        if (form.hasAttribute("data-period-reload")) FA.toast(wait.textContent); // a long page: the line is far above the button
        // after the browser has read the form, so the pressed button's format is still sent
        setTimeout(function () { form.querySelectorAll('[name="format"]').forEach(function (b) { b.disabled = true; }); }, 0);
        setTimeout(function () { wait.hidden = true; form.querySelectorAll('[name="format"]').forEach(function (b) { b.disabled = false; }); }, 5000);
      });
    });
  });
})();
