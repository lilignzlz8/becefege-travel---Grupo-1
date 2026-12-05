/* Formulario de pago simulado: formato de tarjeta, marca, tarjeta 3D y animación de procesamiento. */
(function () {
  "use strict";
  var form = document.getElementById("form-pago");
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
  var num = $("cc_numero"), nm = $("cc_titular"), ex = $("cc_venc"), cv = $("cc_cvv"), cc = $("cc");

  function brand(n) { return /^4/.test(n) ? "Visa" : /^(5[1-5]|2[2-7])/.test(n) ? "Mastercard" : ""; }

  /* Paneles por método: los campos ocultos se deshabilitan */
  function panels() {
    var sel = form.querySelector("input[name=metodo]:checked");
    var m = sel ? sel.value : "tarjeta";
    Array.prototype.forEach.call(form.querySelectorAll(".paypanel"), function (p) {
      var on = p.getAttribute("data-panel") === m;
      p.hidden = !on;
      Array.prototype.forEach.call(p.querySelectorAll("input,select"), function (i) { i.disabled = !on; });
    });
    var label = form.querySelector("[data-label]");
    label.textContent = label.textContent.replace(/^(Pagar|Registrar pago de)/, m === "tarjeta" ? "Pagar" : "Registrar pago de");
  }
  Array.prototype.forEach.call(form.querySelectorAll("input[name=metodo]"), function (r) { r.addEventListener("change", panels); });
  panels();

  /* Formato automático y vista previa en la tarjeta */
  num.addEventListener("input", function () {
    var v = num.value.replace(/\D/g, "").slice(0, 16);
    num.value = v.replace(/(.{4})/g, "$1 ").trim();
    var b = brand(v);
    $("cc-brand").textContent = b; $("cc-brand-tag").textContent = b;
    var shown = (v + "################").slice(0, 16).replace(/#/g, "•");
    $("cc-num").textContent = shown.replace(/(.{4})/g, "$1 ").trim();
  });
  nm.addEventListener("input", function () { $("cc-nm").textContent = nm.value.toUpperCase() || "NOMBRE APELLIDO"; });
  ex.addEventListener("input", function (e) {
    var x = ex.value.replace(/\D/g, "").slice(0, 4);
    if (x.length === 1 && x > "1") x = "0" + x;
    ex.value = x.length > 2 ? x.slice(0, 2) + "/" + x.slice(2) : (x.length === 2 && e.inputType !== "deleteContentBackward" ? x + "/" : x);
    $("cc-ex").textContent = ex.value || "MM/AA";
  });
  cv.addEventListener("input", function () { cv.value = cv.value.replace(/\D/g, "").slice(0, 4); $("cc-cv").textContent = "•".repeat(cv.value.length) || "•••"; });
  cv.addEventListener("focus", function () { cc.classList.add("flip"); });
  cv.addEventListener("blur", function () { cc.classList.remove("flip"); });

  /* Validaciones propias (las llama main.js antes de enviar) */
  window.bcfCustomValidate = function (f) {
    if (f !== form || num.disabled) return;
    var v = num.value.replace(/\D/g, "");
    num.setCustomValidity(!v ? "" : v.length !== 16 ? "El número debe tener 16 dígitos." : !brand(v) ? "Aceptamos Visa (empieza con 4) y Mastercard (empieza con 5)." : "");
    var m = /^(0[1-9]|1[0-2])\/(\d{2})$/.exec(ex.value), msg = "";
    if (m) { var fin = new Date(2000 + +m[2], +m[1], 0, 23, 59); if (fin < new Date()) msg = "La tarjeta está vencida."; }
    ex.setCustomValidity(msg);
  };

  /* Animación de "procesando pago" y envío real */
  form.addEventListener("submit", function (e) {
    if (form.dataset.sending) return;
    e.preventDefault();
    form.dataset.sending = "1";
    var btn = $("btn-pagar"); btn.classList.add("is-loading");
    var ov = $("processing"), msg = $("proc-m"), t = $("proc-t");
    var tarjeta = !num.disabled;
    var pasos = tarjeta
      ? ["Conectando con el banco emisor", "Verificando los datos de la tarjeta", "Autorizando " + (brand(num.value.replace(/\D/g, "")) || "el pago")]
      : ["Registrando tu comprobante", "Generando tu número de compra"];
    t.textContent = tarjeta ? "Procesando pago…" : "Registrando pago…";
    ov.classList.add("on");
    var i = 0, dur = calm ? 300 : 800;
    msg.textContent = pasos[0];
    var iv = setInterval(function () {
      i++;
      if (i < pasos.length) { msg.textContent = pasos[i]; return; }
      clearInterval(iv);
      ov.classList.add("ok"); t.textContent = tarjeta ? "Pago aprobado" : "Pago registrado"; msg.textContent = "Generando tu comprobante";
      setTimeout(function () { HTMLFormElement.prototype.submit.call(form); }, calm ? 100 : 600);
    }, dur);
  });
})();
