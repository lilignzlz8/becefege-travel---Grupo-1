/* Panel: menú lateral en móvil y vista previa de imágenes */
(function () {
  "use strict";
  var side = document.getElementById("side"), t = document.querySelector(".side-toggle");
  if (side && t) {
    t.addEventListener("click", function () { var o = side.classList.toggle("open"); t.setAttribute("aria-expanded", o); });
    document.addEventListener("click", function (e) { if (side.classList.contains("open") && !side.contains(e.target) && e.target !== t) { side.classList.remove("open"); t.setAttribute("aria-expanded", "false"); } });
  }
  Array.prototype.forEach.call(document.querySelectorAll("input[type=file][data-preview]"), function (inp) {
    inp.addEventListener("change", function () {
      var f = inp.files && inp.files[0], img = document.querySelector(inp.getAttribute("data-preview")), info = inp.closest(".drop") && inp.closest(".drop").querySelector("[data-file]");
      if (!f) return;
      if (f.size > 2 * 1024 * 1024) { inp.setCustomValidity("La imagen supera 2 MB."); } else if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { inp.setCustomValidity("Usa JPG, PNG o WebP."); } else { inp.setCustomValidity(""); }
      if (info) info.textContent = f.name + " · " + (f.size / 1024 / 1024).toFixed(2) + " MB" + (inp.validationMessage ? " · " + inp.validationMessage : "");
      if (img && !inp.validationMessage) img.src = URL.createObjectURL(f);
    });
  });
  Array.prototype.forEach.call(document.querySelectorAll("input[type=file][data-multi-info]"), function (inp) {
    inp.addEventListener("change", function () {
      var info = document.querySelector(inp.getAttribute("data-multi-info")), big = 0;
      Array.prototype.forEach.call(inp.files, function (f) { if (f.size > 2 * 1024 * 1024) big++; });
      inp.setCustomValidity(big ? big + " foto(s) superan 2 MB." : "");
      if (info) info.textContent = inp.files.length + " foto(s) seleccionada(s)" + (big ? " · " + big + " superan 2 MB" : "");
    });
  });
  var nombre = document.getElementById("nombre"), slug = document.getElementById("slug");
  if (nombre && slug && !slug.value) {
    nombre.addEventListener("input", function () {
      if (slug.dataset.touched) return;
      slug.value = nombre.value.toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
    });
    slug.addEventListener("input", function () { slug.dataset.touched = "1"; });
  }
})();

/* ---- Reloj de "Mi jornada" ---- */
(function () {
  var el = document.querySelector("[data-clock]");
  if (!el) return;
  var tick = function () { var d = new Date(); el.textContent = String(d.getHours()).padStart(2, "0") + ":" + String(d.getMinutes()).padStart(2, "0"); };
  setInterval(tick, 15000);
})();

/* ---- Horario semanal: resalta los días con turno ---- */
document.querySelectorAll(".sched-sel").forEach(function (s) {
  s.addEventListener("change", function () { s.classList.toggle("on", s.value !== "0"); });
});

/* ---- Planilla de asistencia: horas según el estado elegido ---- */
document.querySelectorAll("[data-att-row]").forEach(function (row) {
  var est = row.querySelector("[data-att-estado]"), horas = row.querySelectorAll("[data-att-hora]"), turno = row.querySelector("select:not([data-att-estado])");
  if (!est) return;
  var sync = function (alCambiar) {
    var trabaja = est.value === "presente" || est.value === "tarde";
    horas.forEach(function (h) { if (h.hasAttribute("data-futuro")) return; h.disabled = !trabaja && est.value !== ""; if (!trabaja && est.value !== "") h.value = ""; });
    if (alCambiar && trabaja && !horas[0].value) {
      // Sugiere la hora de inicio del turno elegido
      var m = turno && turno.selectedOptions[0] ? turno.selectedOptions[0].textContent.match(/(\d{2}:\d{2})-/) : null;
      horas[0].value = m ? m[1] : new Date().toTimeString().slice(0, 5);
    }
  };
  est.addEventListener("change", function () { sync(true); });
  sync(false);
});
