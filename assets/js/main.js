/* Becefegé Travel · interacciones del sitio público */
(function () {
  "use strict";
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
  var fine = matchMedia("(hover: hover) and (pointer: fine)").matches;
  var nav = $("#nav");

  /* ---- Menú: transparente arriba, negro al bajar ---- */
  function navState() { if (nav && !nav.classList.contains("fixed-solid")) nav.classList.toggle("solid", scrollY > 60); }
  addEventListener("scroll", navState, { passive: true }); navState();

  var toggle = $(".menu-toggle");
  if (toggle) toggle.addEventListener("click", function () {
    var open = nav.classList.toggle("open");
    toggle.setAttribute("aria-expanded", open);
    toggle.setAttribute("aria-label", open ? "Cerrar menú" : "Abrir menú");
    document.body.style.overflow = open ? "hidden" : "";
  });
  $$("#menu a").forEach(function (a) { a.addEventListener("click", function () { if (nav.classList.contains("open")) toggle.click(); }); });

  /* ---- Avisos ---- */
  $$(".toast").forEach(function (t) {
    var x = $(".toast-x", t);
    if (x) x.addEventListener("click", function () { t.remove(); });
    setTimeout(function () { t.style.transition = "opacity .4s"; t.style.opacity = "0"; setTimeout(function () { t.remove(); }, 400); }, 6000);
  });
  function toast(html, tipo) {
    var box = $(".toasts");
    if (!box) { box = document.createElement("div"); box.className = "toasts"; box.setAttribute("role", "status"); box.setAttribute("aria-live", "polite"); document.body.appendChild(box); }
    var t = document.createElement("div");
    t.className = "toast" + (tipo ? " toast-" + tipo : "");
    t.innerHTML = html + '<button type="button" class="toast-x" aria-label="Cerrar aviso">✕</button>';
    box.appendChild(t);
    $(".toast-x", t).onclick = function () { t.remove(); };
    setTimeout(function () { t.remove(); }, 4500);
  }
  window.bcfToast = toast;

  /* ---- Titular palabra por palabra ---- */
  $$("[data-split]").forEach(function (h) {
    if (calm) return;
    var words = h.textContent.trim().split(/\s+/);
    h.setAttribute("aria-label", h.textContent.trim());
    h.classList.add("split");
    h.innerHTML = words.map(function (w, i) { return '<span class="w" aria-hidden="true" style="animation-delay:' + (0.25 + i * 0.14).toFixed(2) + 's">' + w.replace(/[<>&]/g, "") + "</span>"; }).join(" ");
  });

  /* ---- Aparición progresiva ---- */
  var revealSel = ".stats .in>div,.sec h2,.sec .sub,.dark h2,.feat>div,.cta h2,.cta .row,.cats,.reveal,.grid .card,.detail h2,.timeline li,.related h2";
  if ("IntersectionObserver" in window && !calm) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add("in"); io.unobserve(x.target); } });
    }, { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });
    $$(revealSel).forEach(function (el, i) {
      el.classList.add("rv");
      if (el.classList.contains("card")) el.style.transitionDelay = (i % 3) * 0.08 + "s";
      io.observe(el);
    });
  }

  /* ---- Contador animado en las cifras ---- */
  $$("[data-count]").forEach(function (el) {
    var fin = parseFloat(el.getAttribute("data-count")), dec = parseInt(el.getAttribute("data-dec") || "0", 10);
    var fmt = function (v) { var s = v.toFixed(dec); return dec ? s.replace(".", ",") : s.replace(/\B(?=(\d{3})+(?!\d))/g, "."); };
    if (calm || !("IntersectionObserver" in window)) { el.textContent = fmt(fin); return; }
    el.textContent = fmt(0);
    var o = new IntersectionObserver(function (es) {
      if (!es[0].isIntersecting) return; o.disconnect();
      var t0 = performance.now(), dur = 1700;
      (function step(now) {
        var p = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - p, 4);
        el.textContent = fmt(fin * e);
        if (p < 1) requestAnimationFrame(step);
      })(t0);
    }, { threshold: 0.5 });
    o.observe(el);
  });

  /* ---- Parallax de portada ---- */
  var hc = $(".hc"), hbg = $(".hero-bg"), phImg = $(".page-head.img .bgimg");
  if (!calm && (hc || phImg)) {
    var ticking = false;
    addEventListener("scroll", function () {
      if (ticking) return; ticking = true;
      requestAnimationFrame(function () {
        var y = scrollY;
        if (y < 1000) {
          if (hc) { hc.style.transform = "translateY(" + y * 0.3 + "px)"; hc.style.opacity = Math.max(0, 1 - y / 650); }
          if (hbg) hbg.style.transform = "translateY(" + y * 0.15 + "px)";
          if (phImg) phImg.style.transform = "translateY(" + y * 0.22 + "px)";
        }
        ticking = false;
      });
    }, { passive: true });
  }

  /* ---- Tarjetas que se inclinan en 3D con brillo ---- */
  if (fine && !calm) {
    document.addEventListener("pointermove", function (e) {
      var c = e.target.closest && e.target.closest(".card");
      if (!c) return;
      var r = c.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
      c.style.transform = "perspective(900px) rotateY(" + (x - 0.5) * 14 + "deg) rotateX(" + (0.5 - y) * 14 + "deg) scale(1.02)";
      c.style.setProperty("--mx", x * 100 + "%"); c.style.setProperty("--my", y * 100 + "%");
    });
    document.addEventListener("pointerout", function (e) {
      var c = e.target.closest && e.target.closest(".card");
      if (c && !c.contains(e.relatedTarget)) c.style.transform = "";
    });
  }

  /* ---- Agregar al carrito con vuelo del producto ---- */
  var cartBtn = $("#cartbtn");
  function setCount(n) {
    $$("[data-cart-count]").forEach(function (s) { s.textContent = n; });
    if (cartBtn && !calm) { cartBtn.classList.remove("bump"); void cartBtn.offsetWidth; cartBtn.classList.add("bump"); }
  }
  function fly(img) {
    if (calm || !img || !cartBtn || !img.animate) return Promise.resolve();
    var a = img.getBoundingClientRect(), b = cartBtn.getBoundingClientRect();
    if (!b.width) { b = { left: innerWidth - 60, top: 20, width: 40, height: 40 }; }
    var c = document.createElement("img");
    c.src = img.currentSrc || img.src; c.alt = ""; c.className = "fly";
    var w = Math.min(a.width, 260), h = w * (a.height / a.width || .75);
    c.style.cssText = "left:" + (a.left + (a.width - w) / 2) + "px;top:" + (a.top + (a.height - h) / 2) + "px;width:" + w + "px;height:" + h + "px";
    document.body.appendChild(c);
    var dx = b.left + b.width / 2 - (a.left + a.width / 2), dy = b.top + b.height / 2 - (a.top + a.height / 2);
    var anim = c.animate([
      { transform: "translate(0,0) scale(1) rotate(0)", opacity: 1 },
      { transform: "translate(" + dx * 0.45 + "px," + (dy * 0.45 - 120) + "px) scale(.55) rotate(-8deg)", opacity: 1, offset: 0.5 },
      { transform: "translate(" + dx + "px," + dy + "px) scale(.08) rotate(-16deg)", opacity: 0.4 }
    ], { duration: 850, easing: "cubic-bezier(.5,0,.25,1)" });
    return anim.finished.then(function () { c.remove(); }).catch(function () { c.remove(); });
  }
  document.addEventListener("submit", function (e) {
    var f = e.target;
    if (!f.matches("[data-add-cart]") || !window.fetch) return;
    e.preventDefault();
    var btn = f.querySelector("button[type=submit],button:not([type])");
    var scope = f.closest(".card");
    var img = f.getAttribute("data-fly") ? $(f.getAttribute("data-fly")) : (scope ? scope.querySelector("img") : null);
    if (btn) btn.disabled = true;
    fetch(f.action, { method: "POST", body: new FormData(f), headers: { "X-Requested-With": "fetch" }, credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { toast(d.mensaje || "No se pudo agregar.", "error"); return; }
        return fly(img).then(function () {
          setCount(d.cantidad);
          toast(d.mensaje + ' <a class="link" href="' + d.carrito + '">Ver carrito</a>');
          if (btn) { var t = btn.textContent; btn.classList.add("done"); btn.textContent = "Agregado ✓"; setTimeout(function () { btn.textContent = t; btn.classList.remove("done"); }, 1400); }
        });
      })
      .catch(function () { f.submit(); })
      .then(function () { if (btn) btn.disabled = false; });
  });

  /* ---- Selector de cantidad ---- */
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-qty]");
    if (!b) return;
    var input = b.parentNode.querySelector("input");
    var v = (parseInt(input.value, 10) || 1) + parseInt(b.getAttribute("data-qty"), 10);
    input.value = Math.max(parseInt(input.min || "1", 10), Math.min(parseInt(input.max || "10", 10), v));
    input.dispatchEvent(new Event("change", { bubbles: true }));
  });
  $$("[data-autosubmit]").forEach(function (f) {
    var t;
    f.addEventListener("change", function () { clearTimeout(t); t = setTimeout(function () { f.requestSubmit ? f.requestSubmit() : f.submit(); }, 350); });
  });

  /* ---- Confirmación dentro de la página (sin alert ni confirm) ---- */
  var dlg = $("#dlg-confirmar");
  document.addEventListener("submit", function (e) {
    var f = e.target;
    if (!f.hasAttribute("data-confirm") || f.dataset.ok === "1" || !dlg || !dlg.showModal) return;
    e.preventDefault();
    $("#dlg-titulo").textContent = f.getAttribute("data-confirm-title") || "¿Confirmas esta acción?";
    $("#dlg-texto").textContent = f.getAttribute("data-confirm");
    $("#dlg-si").textContent = f.getAttribute("data-confirm-btn") || "Confirmar";
    dlg.returnValue = "";
    dlg.showModal();
    dlg.addEventListener("close", function h() {
      dlg.removeEventListener("close", h);
      if (dlg.returnValue === "si") { f.dataset.ok = "1"; f.requestSubmit ? f.requestSubmit() : f.submit(); }
    });
  }, true);

  /* ---- Mostrar u ocultar contraseña ---- */
  $$("[data-pass-toggle]").forEach(function (b) {
    b.addEventListener("click", function () {
      var i = b.parentNode.querySelector("input"), show = i.type === "password";
      i.type = show ? "text" : "password"; b.textContent = show ? "Ocultar" : "Mostrar";
      b.setAttribute("aria-pressed", show);
    });
  });

  /* ---- Validación en cliente (mensajes propios, accesibles) ---- */
  function msgFor(i) {
    var v = i.validity;
    if (v.valueMissing) return i.getAttribute("data-msg-req") || "Este campo es obligatorio.";
    if (v.typeMismatch && i.type === "email") return "Escribe un correo válido, por ejemplo nombre@correo.com.";
    if (v.tooShort) return "Debe tener al menos " + i.minLength + " caracteres.";
    if (v.patternMismatch) return i.getAttribute("data-msg") || "Revisa el formato.";
    if (v.rangeUnderflow || v.rangeOverflow) return i.getAttribute("data-msg") || "El valor está fuera del rango permitido.";
    if (v.customError) return i.validationMessage;
    return "Revisa este campo.";
  }
  function showErr(i, m) {
    var id = (i.id || i.name) + "-err", el = document.getElementById(id);
    if (!el) { el = document.createElement("span"); el.id = id; el.className = "err-msg"; var fld = i.closest(".field, [data-err-host]"); (fld || i.parentNode).appendChild(el); }
    el.textContent = m || "";
    if (m) { i.setAttribute("aria-invalid", "true"); i.setAttribute("aria-describedby", id); } else { i.removeAttribute("aria-invalid"); }
  }
  $$("form[data-validate]").forEach(function (f) {
    f.setAttribute("novalidate", "");
    $$("input,select,textarea", f).forEach(function (i) {
      i.addEventListener("blur", function () { if (i.value !== "" || i.hasAttribute("aria-invalid")) { runCustom(f); showErr(i, i.checkValidity() ? "" : msgFor(i)); } });
      i.addEventListener("input", function () { if (i.hasAttribute("aria-invalid")) { runCustom(f); if (i.checkValidity()) showErr(i, ""); } });
    });
    f.addEventListener("submit", function (e) {
      runCustom(f);
      var bad = null;
      $$("input,select,textarea", f).forEach(function (i) {
        if (i.disabled || i.closest("[hidden]")) return;
        if (!i.checkValidity()) { showErr(i, msgFor(i)); bad = bad || i; } else showErr(i, "");
      });
      if (bad) { e.preventDefault(); e.stopImmediatePropagation(); bad.focus(); }
    });
  });
  function runCustom(f) {
    var p = f.querySelector("[name=password]"), c = f.querySelector("[name=password2]");
    if (p && c) c.setCustomValidity(c.value && c.value !== p.value ? "Las contraseñas no coinciden." : "");
    $$("[data-igual]", f).forEach(function (i) {
      var o = f.querySelector("[name=" + i.getAttribute("data-igual") + "]");
      i.setCustomValidity(o && i.value && i.value !== o.value ? (i.getAttribute("data-msg") || "Los valores no coinciden.") : "");
    });
    // Contraseña actual obligatoria solo si cambia el correo
    var em = f.querySelector("[data-original]"), box = f.querySelector("[data-si-cambia-correo]");
    if (em && box) {
      var cambia = em.value.trim().toLowerCase() !== em.getAttribute("data-original").toLowerCase();
      var ca = box.querySelector("input");
      ca.required = cambia;
      ca.setAttribute("data-msg-req", "Para cambiar el correo escribe tu contraseña actual.");
    }
    if (window.bcfCustomValidate) window.bcfCustomValidate(f);
  }
  // Muestra el campo de contraseña actual solo cuando se edita el correo
  $$("[data-original]").forEach(function (em) {
    var f = em.form, box = f && f.querySelector("[data-si-cambia-correo]");
    if (!box) return;
    var sync = function () {
      var cambia = em.value.trim().toLowerCase() !== em.getAttribute("data-original").toLowerCase();
      if (!cambia && !box.querySelector("[aria-invalid]")) box.hidden = true; else box.hidden = false;
    };
    sync(); em.addEventListener("input", sync);
  });

  /* ---- Galería con visor ---- */
  var gal = $$("[data-lightbox]");
  if (gal.length) {
    var lb = document.createElement("div"), idx = 0;
    lb.className = "lightbox"; lb.setAttribute("role", "dialog"); lb.setAttribute("aria-modal", "true"); lb.setAttribute("aria-label", "Galería de fotos");
    lb.innerHTML = '<img alt=""><button class="lb-x" aria-label="Cerrar">✕</button><button class="lb-p" aria-label="Foto anterior">←</button><button class="lb-n" aria-label="Foto siguiente">→</button>';
    document.body.appendChild(lb);
    var show = function (i) { idx = (i + gal.length) % gal.length; var b = gal[idx]; $("img", lb).src = b.getAttribute("data-lightbox"); $("img", lb).alt = b.querySelector("img").alt; };
    var close = function () { lb.classList.remove("on"); gal[idx].focus(); };
    gal.forEach(function (b, i) { b.addEventListener("click", function () { show(i); lb.classList.add("on"); $(".lb-x", lb).focus(); }); });
    $(".lb-x", lb).onclick = close; $(".lb-p", lb).onclick = function () { show(idx - 1); }; $(".lb-n", lb).onclick = function () { show(idx + 1); };
    lb.addEventListener("click", function (e) { if (e.target === lb) close(); });
    document.addEventListener("keydown", function (e) {
      if (!lb.classList.contains("on")) return;
      if (e.key === "Escape") close(); if (e.key === "ArrowLeft") show(idx - 1); if (e.key === "ArrowRight") show(idx + 1);
    });
  }

  /* ---- Imprimir comprobante ---- */
  $$("[data-print]").forEach(function (b) { b.addEventListener("click", function () { window.print(); }); });
})();
