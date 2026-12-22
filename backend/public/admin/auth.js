// Sign in and first admin: the tulip opens with each field filled in, and the password can be shown.
(() => {
  const form = document.querySelector("form[data-bloom]");
  if (!form) return;
  const frames = [...document.querySelectorAll(".auth-flower img")];
  const fields = [...form.querySelectorAll("input[required]")];
  const show = n => frames.forEach((img, i) => img.classList.toggle("on", i <= n)); // the frames below stay, so a change never flashes the background
  const filled = el => {
    if (el.value.trim()) return true;
    try { return el.matches(":autofill"); } catch { return false; } // filled by the browser, not readable yet
  };
  const update = () => show(Math.round((fields.filter(filled).length / fields.length) * (frames.length - 1)));
  form.addEventListener("input", update);
  form.addEventListener("change", update);
  form.addEventListener("submit", () => show(frames.length - 1));
  addEventListener("pageshow", () => { update(); setTimeout(update, 600); });

  for (const b of form.querySelectorAll("[data-show]")) {
    const input = document.getElementById(b.dataset.show);
    b.hidden = false;
    b.addEventListener("click", () => {
      const open = input.type === "password";
      input.type = open ? "text" : "password";
      b.setAttribute("aria-label", open ? "إخفاء الباسوورد" : "إظهار الباسوورد");
      b.setAttribute("aria-pressed", String(open));
      input.focus();
    });
  }
})();
