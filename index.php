<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/consultas.php';

$cats = categorias_publicas();
$destacados = q(sql_paquetes_publicos() . ' ORDER BY p.destacado DESC, p.id LIMIT 6')->fetchAll();
$totalPaquetes = (int)q('SELECT COUNT(*) FROM (' . sql_paquetes_publicos() . ') x')->fetchColumn();
$viajeros = (int)q("SELECT COALESCE(SUM(d.cantidad),0) FROM compra_detalle d JOIN compras c ON c.id = d.compra_id WHERE c.estado <> 'anulada'")->fetchColumn();

$pagina = 'inicio';
$scripts = ['https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js', 'assets/js/globe.js'];
require __DIR__ . '/includes/header.php';
?>
<header class="hero" id="top">
  <div class="hero-bg" style="background-image:url('<?= asset('assets/img/site/hero.jpg') ?>')" role="img" aria-label="Vista de nubes desde la ventanilla de un avión"></div>
  <canvas id="globe" aria-hidden="true"></canvas>
  <div class="hc">
    <p class="eyebrow">Agencia de viajes · Guayaquil, Ecuador</p>
    <h1 data-split>Un viaje lo hace real.</h1>
    <a class="ghost" href="<?= url('catalogo.php') ?>">Explorar paquetes</a>
    <div class="cap">Pago en línea. Comprobante al instante.</div>
  </div>
  <a class="scroll-hint" href="#paquetes">Desliza</a>
</header>

<section class="stats" aria-label="Becefegé Travel en cifras">
  <div class="in">
    <div><b data-count="<?= $totalPaquetes ?>"><?= $totalPaquetes ?></b><span>Paquetes de viaje</span></div>
    <div><b data-count="<?= count($cats) ?>"><?= count($cats) ?></b><span>Categorías de viaje</span></div>
    <div><b data-count="4.9" data-dec="1">4,9</b><span>Valoración de viajeros</span></div>
    <div><b data-count="<?= max($viajeros, 1) ?>"><?= $viajeros ?></b><span>Viajeros atendidos</span></div>
  </div>
</section>

<section class="sec" id="paquetes">
  <h2>Elige tu próximo destino</h2>
  <p class="sub">Precios por persona en dólares. Incluyen hotel, traslados y tours guiados.</p>
  <nav class="pills" aria-label="Categorías">
    <a class="pill" aria-current="true" href="<?= url('catalogo.php') ?>">Todos</a>
    <?php foreach ($cats as $c): ?>
      <a class="pill" href="<?= url('catalogo.php?cat=' . rawurlencode($c['slug'])) ?>"><?= e($c['nombre']) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="grid">
    <?php foreach ($destacados as $p) { require __DIR__ . '/includes/tarjeta.php'; } ?>
  </div>
  <div class="sec-foot"><a class="ghost d" href="<?= url('catalogo.php') ?>">Ver los <?= $totalPaquetes ?> paquetes</a></div>
</section>

<section class="sec" aria-labelledby="cats-t">
  <h2 id="cats-t">Viaja a tu manera</h2>
  <p class="sub">Del Pacífico ecuatoriano a las capitales de Europa, organizado desde Guayaquil.</p>
  <div class="cats">
    <?php foreach ($cats as $c): ?>
      <a class="cat" href="<?= url('catalogo.php?cat=' . rawurlencode($c['slug'])) ?>">
        <b><?= e($c['nombre']) ?></b>
        <span><?= (int)$c['total'] ?> paquetes →</span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="dark" id="porque">
  <div class="in">
    <h2>Todo lo que necesitas para viajar tranquilo.</h2>
    <div class="feat">
      <div><span class="num">01</span><h3>Pagos protegidos</h3><p>Compra en línea con tarjeta, transferencia o depósito. Nunca guardamos el número completo de tu tarjeta.</p><i aria-hidden="true">→</i></div>
      <div><span class="num">02</span><h3>Asesoría por WhatsApp</h3><p>Resolvemos tus dudas de lunes a sábado, de 8:00 a 18:00, con un asesor real.</p><i aria-hidden="true">→</i></div>
      <div><span class="num">03</span><h3>Precios claros</h3><p>Ves el subtotal, el IVA del <?= (int)(IVA * 100) ?>% y el total antes de pagar. Sin cargos ocultos.</p><i aria-hidden="true">→</i></div>
      <div><span class="num">04</span><h3>Comprobante digital</h3><p>Vista previa en pantalla y versión para imprimir o guardar en PDF apenas completas tu compra.</p><i aria-hidden="true">→</i></div>
    </div>
  </div>
</section>

<section class="cta" id="contacto">
  <h2>¿Hablamos de tu próximo viaje?</h2>
  <div class="row">
    <a class="ghost d" href="<?= e(wa_link('Hola Becefegé Travel, quisiera información sobre sus paquetes.')) ?>" target="_blank" rel="noopener">Escribir por WhatsApp</a>
    <a class="ghost d" href="<?= url('contacto.php') ?>">Enviar un mensaje</a>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
