<?php
/** Tarjeta de paquete. Requiere $p con: id, slug, nombre, resumen, precio, dias, noches, imagen, etiqueta, categoria */
$enlace = url('paquete.php?p=' . rawurlencode($p['slug']));
?>
<article class="card">
  <img class="ph" src="<?= e(img_sm($p['imagen'])) ?>" alt="<?= e($p['imagen_alt'] ?? ('Fotografía de ' . $p['nombre'])) ?>" loading="lazy" decoding="async" width="720" height="960">
  <a class="card-link" href="<?= e($enlace) ?>" aria-label="Ver detalle de <?= e($p['nombre']) ?>"></a>
  <?php if (!empty($p['etiqueta'])): ?><span class="tag"><?= e($p['etiqueta']) ?></span><?php endif; ?>
  <span class="arrow" aria-hidden="true">→</span>
  <div class="ci">
    <small><?= e($p['categoria']) ?> · <?= (int)$p['dias'] ?>D/<?= (int)$p['noches'] ?>N</small>
    <h3><?= e($p['nombre']) ?></h3>
    <p><?= e($p['resumen']) ?></p>
    <div class="cr">
      <div class="price"><?= dinero($p['precio'], false) ?><small>por persona</small></div>
      <form class="add-form" method="post" action="<?= url('carrito.php') ?>" data-add-cart>
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="agregar">
        <input type="hidden" name="paquete_id" value="<?= (int)$p['id'] ?>">
        <button class="add" type="submit" aria-label="Agregar <?= e($p['nombre']) ?> al carrito">Agregar +</button>
      </form>
    </div>
  </div>
</article>
