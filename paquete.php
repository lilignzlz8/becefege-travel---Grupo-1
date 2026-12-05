<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/consultas.php';

$slug = (string)($_GET['p'] ?? '');
$p = q(sql_paquetes_publicos() . ' AND p.slug = ?', [$slug])->fetch();
if (!$p) {
    http_response_code(404);
    $titulo = 'Paquete no encontrado';
    require __DIR__ . '/includes/header.php';
    echo '<header class="page-head"><div class="in"><h1>Paquete no encontrado.</h1><p>Puede que ya no esté disponible.</p></div></header>';
    echo '<div class="shell narrow"><div class="empty"><h2>Sigue explorando</h2><p>Tenemos más destinos esperándote en el catálogo.</p><a class="btn" href="' . url('catalogo.php') . '">Ir al catálogo</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$fotos = q('SELECT archivo, alt FROM paquete_fotos WHERE paquete_id = ? ORDER BY orden, id', [$p['id']])->fetchAll();
array_unshift($fotos, ['archivo' => $p['imagen'], 'alt' => $p['imagen_alt'] ?: 'Fotografía de ' . $p['nombre']]);
$fotos = array_slice(array_values(array_filter($fotos, fn($x) => !empty($x['archivo']))), 0, 3);

$itinerario = [];
foreach (lineas($p['itinerario']) as $i => $l) {
    [$t, $d] = array_pad(explode('|', $l, 2), 2, '');
    $itinerario[] = ['dia' => $i + 1, 'titulo' => trim($t), 'detalle' => trim($d)];
}
$incluye = lineas($p['incluye']);
$noIncluye = lineas($p['no_incluye']);
$relacionados = q(sql_paquetes_publicos() . ' AND p.categoria_id = ? AND p.id <> ? ORDER BY p.destacado DESC, RAND() LIMIT 3', [$p['categoria_id'], $p['id']])->fetchAll();
$wa = wa_link('Hola Becefegé Travel, me interesa el paquete "' . $p['nombre'] . '" (' . duracion((int)$p['dias'], (int)$p['noches']) . ', ' . dinero($p['precio'], false) . ' por persona). ¿Tienen disponibilidad?');

$titulo = $p['nombre'];
$descripcion = $p['resumen'];
$pagina = 'catalogo';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head img">
  <img class="bgimg" src="<?= e(img_url($p['imagen'])) ?>" alt="" fetchpriority="high">
  <div class="in">
    <ol class="crumbs">
      <li><a href="<?= url() ?>">Inicio</a></li>
      <li><a href="<?= url('catalogo.php') ?>">Paquetes</a></li>
      <li><a href="<?= url('catalogo.php?cat=' . rawurlencode($p['categoria_slug'])) ?>"><?= e($p['categoria']) ?></a></li>
    </ol>
    <h1 data-split><?= e($p['nombre']) ?></h1>
    <p><?= e($p['destino']) ?> · <?= e(duracion((int)$p['dias'], (int)$p['noches'])) ?></p>
  </div>
</header>

<div class="detail">
  <div class="body">
    <p class="lead"><?= e($p['resumen']) ?></p>

    <div class="gallery n<?= count($fotos) ?>">
      <?php foreach ($fotos as $i => $f): ?>
        <button type="button" data-lightbox="<?= e(img_url($f['archivo'])) ?>" aria-label="Ampliar foto <?= $i + 1 ?> de <?= count($fotos) ?>">
          <img src="<?= e($i === 0 ? img_url($f['archivo']) : img_url($f['archivo'])) ?>" alt="<?= e($f['alt']) ?>" loading="<?= $i === 0 ? 'eager' : 'lazy' ?>">
        </button>
      <?php endforeach; ?>
    </div>

    <div class="facts">
      <div><span>Duración</span><b><?= e(duracion((int)$p['dias'], (int)$p['noches'])) ?></b></div>
      <div><span>Destino</span><b><?= e($p['destino']) ?></b></div>
      <div><span>Categoría</span><b><?= e($p['categoria']) ?></b></div>
      <div><span>Salidas</span><b>Desde Guayaquil</b></div>
    </div>

    <?php foreach (preg_split('/\R{2,}/', trim((string)$p['descripcion'])) as $parrafo): ?>
      <p><?= nl2br(e($parrafo)) ?></p>
    <?php endforeach; ?>

    <?php if ($itinerario): ?>
      <h2>Itinerario día por día</h2>
      <ol class="timeline">
        <?php foreach ($itinerario as $d): ?>
          <li><b>Día <?= $d['dia'] ?></b><h3><?= e($d['titulo']) ?></h3><?php if ($d['detalle']): ?><p><?= e($d['detalle']) ?></p><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>

    <h2>Qué incluye</h2>
    <div class="inc">
      <div class="yes"><h3>Incluye</h3><ul><?php foreach ($incluye as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div>
      <div class="no"><h3>No incluye</h3><ul><?php foreach ($noIncluye as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div>
    </div>
  </div>

  <aside class="book" aria-label="Reservar">
    <div class="price-big"><?= dinero($p['precio'], false) ?></div>
    <div class="per">Por persona · USD · IVA no incluido</div>
    <div class="row"><span>Duración</span><span><?= e(duracion((int)$p['dias'], (int)$p['noches'])) ?></span></div>
    <div class="row"><span>Salida</span><span>Guayaquil</span></div>
    <form method="post" action="<?= url('carrito.php') ?>" data-add-cart data-fly=".gallery img">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="agregar">
      <input type="hidden" name="paquete_id" value="<?= (int)$p['id'] ?>">
      <div class="row" style="align-items:center">
        <label for="cant">Viajeros</label>
        <div class="qty">
          <button type="button" data-qty="-1" aria-label="Quitar un viajero">−</button>
          <input id="cant" type="number" name="cantidad" value="1" min="1" max="<?= CANTIDAD_MAX ?>" inputmode="numeric">
          <button type="button" data-qty="1" aria-label="Agregar un viajero">+</button>
        </div>
      </div>
      <div class="actions">
        <button class="btn btn-block" type="submit">Agregar al carrito</button>
        <a class="btn-outline btn-block" href="<?= e($wa) ?>" target="_blank" rel="noopener">Consultar por WhatsApp</a>
      </div>
    </form>
    <p class="note">Puedes ver el catálogo sin cuenta. Para pagar te pediremos iniciar sesión. Pago simulado con fines académicos.</p>
  </aside>
</div>

<?php if ($relacionados): ?>
<section class="related">
  <div class="in">
    <h2>También te puede gustar</h2>
    <div class="grid">
      <?php foreach ($relacionados as $p) { require __DIR__ . '/includes/tarjeta.php'; } ?>
    </div>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
