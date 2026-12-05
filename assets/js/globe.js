/* Globo terráqueo 3D con rutas de vuelo desde Guayaquil (Three.js r128).
   Si WebGL no está disponible, la portada conserva la fotografía de fondo. */
(function () {
  "use strict";
  var cv = document.getElementById("globe"), hero = document.querySelector(".hero");
  if (!cv || !hero) return;
  function webgl() {
    try { var c = document.createElement("canvas"); return !!(window.WebGLRenderingContext && (c.getContext("webgl") || c.getContext("experimental-webgl"))); }
    catch (e) { return false; }
  }
  if (!window.THREE || !webgl()) { cv.remove(); return; }

  var calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
  try {
    var T = THREE, rd = new T.WebGLRenderer({ canvas: cv, antialias: true, alpha: true });
    rd.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    var sc = new T.Scene(), cam = new T.PerspectiveCamera(42, 1, 0.1, 60);
    cam.position.z = 8;
    var G = new T.Group(); sc.add(G);
    var R = 3;
    var ll = function (lat, lon) {
      var p = (90 - lat) * Math.PI / 180, t = (lon + 180) * Math.PI / 180;
      return new T.Vector3(-R * Math.sin(p) * Math.cos(t), R * Math.cos(p), R * Math.sin(p) * Math.sin(t));
    };

    G.add(new T.Mesh(new T.SphereGeometry(R * 0.995, 64, 48), new T.MeshBasicMaterial({ color: 0x040404 })));

    // Esfera de puntos (distribución de Fibonacci)
    var pts = [], N = 3400;
    for (var i = 0; i < N; i++) {
      var y = 1 - 2 * (i + 0.5) / N, rr = Math.sqrt(1 - y * y), a = i * 2.399963;
      pts.push(Math.cos(a) * rr * R, y * R, Math.sin(a) * rr * R);
    }
    var pg = new T.BufferGeometry(); pg.setAttribute("position", new T.Float32BufferAttribute(pts, 3));
    G.add(new T.Points(pg, new T.PointsMaterial({ color: 0xffffff, size: 0.03, transparent: true, opacity: 0.55 })));

    // Paralelos y meridianos
    var lm = new T.LineBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.1 }), c;
    for (var la = -60; la <= 60; la += 30) { c = []; for (var lo = -180; lo <= 180; lo += 6) c.push(ll(la, lo)); G.add(new T.Line(new T.BufferGeometry().setFromPoints(c), lm)); }
    for (var lo2 = -180; lo2 < 180; lo2 += 30) { c = []; for (var la2 = -90; la2 <= 90; la2 += 6) c.push(ll(la2, lo2)); G.add(new T.Line(new T.BufferGeometry().setFromPoints(c), lm)); }

    // Rutas desde Guayaquil
    var origen = ll(-2.17, -79.9);
    var destinos = [[-0.74, -90.3], [21.16, -86.85], [18.58, -68.4], [10.4, -75.5], [-13.5, -71.97], [-22.9, -43.2], [-34.6, -58.4], [-33.45, -70.66], [25.76, -80.19], [40.71, -74.0], [40.42, -3.7], [48.85, 2.35], [41.9, 12.5], [-0.18, -78.47]];
    var arcs = [], dots = [], mk = new T.MeshBasicMaterial({ color: 0xffffff });
    destinos.forEach(function (d) {
      var q = ll(d[0], d[1]), m = origen.clone().add(q).multiplyScalar(0.5), dist = origen.distanceTo(q);
      m.normalize().multiplyScalar(R * (1 + Math.min(0.55, dist * 0.09)));
      var cu = new T.QuadraticBezierCurve3(origen, m, q);
      G.add(new T.Line(new T.BufferGeometry().setFromPoints(cu.getPoints(64)), new T.LineBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.5 })));
      var dt = new T.Mesh(new T.SphereGeometry(0.05, 10, 10), mk); G.add(dt); arcs.push(cu); dots.push(dt);
      var mm = new T.Mesh(new T.SphereGeometry(0.04, 10, 10), mk); mm.position.copy(q); G.add(mm);
    });
    var home = new T.Mesh(new T.SphereGeometry(0.08, 12, 12), mk); home.position.copy(origen); G.add(home);
    var ring = new T.Mesh(new T.RingGeometry(0.1, 0.12, 40), new T.MeshBasicMaterial({ color: 0xffffff, transparent: true, side: T.DoubleSide }));
    ring.position.copy(origen); ring.lookAt(origen.clone().multiplyScalar(2)); G.add(ring);

    // Estrellas
    var sp = [];
    for (var s = 0; s < 700; s++) sp.push((Math.random() - 0.5) * 44, (Math.random() - 0.5) * 26, -6 - Math.random() * 12);
    var sg = new T.BufferGeometry(); sg.setAttribute("position", new T.Float32BufferAttribute(sp, 3));
    var stars = new T.Points(sg, new T.PointsMaterial({ color: 0xffffff, size: 0.05, transparent: true, opacity: 0.7 }));
    sc.add(stars);

    var resize = function () {
      var w = cv.clientWidth, h = cv.clientHeight; if (!w || !h) return;
      rd.setSize(w, h, false); cam.aspect = w / h; cam.updateProjectionMatrix();
      var k = Math.min(1, w / 900 + 0.4); G.scale.setScalar(k); G.position.y = -3.55 * k;
    };
    addEventListener("resize", resize); resize();

    var mx = 0, my = 0, t0 = performance.now(), visible = true;
    addEventListener("pointermove", function (e) { mx = e.clientX / innerWidth - 0.5; my = e.clientY / innerHeight - 0.5; }, { passive: true });
    if ("IntersectionObserver" in window) new IntersectionObserver(function (es) { visible = es[0].isIntersecting; }).observe(hero);

    var frame = function (now) {
      var t = (now - t0) / 1000;
      G.rotation.y = Math.sin(t * 0.18) * 0.45 - 0.75 + mx * 0.35;
      G.rotation.x = -0.7 + my * 0.15;
      stars.rotation.y = t * 0.01 + mx * 0.05;
      dots.forEach(function (d, i) { d.position.copy(arcs[i].getPoint((t * 0.11 + i * 0.17) % 1)); });
      var k = (t * 0.7) % 1; ring.scale.setScalar(1 + k * 2.2); ring.material.opacity = 0.7 * (1 - k);
      if (visible) rd.render(sc, cam);
      if (!calm) requestAnimationFrame(frame);
    };
    if (calm) frame(t0 + 2000); else requestAnimationFrame(frame);
    hero.classList.add("has-globe");
  } catch (err) {
    cv.remove();
  }
})();
