<?php
require __DIR__ . '/includes/app.php';

$u = requiere_login();
$compras = q('SELECT c.*, (SELECT GROUP_CONCAT(d.descripcion SEPARATOR "||") FROM compra_detalle d WHERE d.compra_id = c.id) AS paquetes,
                     (SELECT SUM(d.cantidad) FROM compra_detalle d WHERE d.compra_id = c.id) AS viajeros,
                     s.estado AS sol_estado, s.creado_en AS sol_fecha, s.respuesta AS sol_respuesta, s.porcentaje_reembolso AS sol_pct
              FROM compras c
              LEFT JOIN solicitudes_cancelacion s ON s.id = (SELECT MAX(s2.id) FROM solicitudes_cancelacion s2 WHERE s2.compra_id = c.id)
              WHERE c.usuario_id = ? ORDER BY c.creado_en DESC', [$u['id']])->fetchAll();
$enRevision = count(array_filter($compras, fn($c) => $c['sol_estado'] === 'pendiente'));
$hoy = date('Y-m-d');

$titulo = 'Mis compras';
$pagina = 'mis-compras';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split>Mis compras</h1>
    <p>Hola, <?= e($u['nombre']) ?>. Aquí está el historial de tus viajes y sus comprobantes.</p>
  </div>
</header>
<div class="shell">
  <?php if (!es_staff($u)): ?>
    <nav class="acct-nav" aria-label="Mi cuenta">
      <a href="<?= url('perfil.php') ?>">Perfil</a>
      <a href="<?= url('mis-compras.php') ?>" aria-current="page">Mis compras<?php if ($enRevision): ?> <small>· <?= $enRevision ?> en revisión</small><?php endif; ?></a>
    </nav>
  <?php endif; ?>
  <?php if (!$compras): ?>
    <div class="empty">
      <h2>Aún no tienes compras</h2>
      <p>Cuando compres un paquete, verás aquí tu comprobante y el estado del pago.</p>
      <a class="btn" href="<?= url('catalogo.php') ?>">Explorar paquetes</a>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <caption class="sr-only">Historial de compras</caption>
        <thead><tr><th>Comprobante</th><th>Fecha</th><th>Paquetes</th><th>Salida</th><th>Pago</th><th>Estado</th><th class="n">Total</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($compras as $c):
              $puedeCancelar = $c['estado'] !== 'anulada' && $c['fecha_viaje'] > $hoy && $c['sol_estado'] !== 'pendiente'; ?>
            <tr>
              <td><b style="font-weight:500"><?= e($c['numero']) ?></b></td>
              <td><?= e(fecha($c['creado_en'])) ?></td>
              <td><?= implode('<br>', array_map('e', explode('||', (string)$c['paquetes']))) ?></td>
              <td><?= e(fecha($c['fecha_viaje'])) ?></td>
              <td><?= e(ucfirst($c['metodo_pago'])) ?></td>
              <td>
                <span class="badge <?= e($c['estado']) ?>"><?= e(estado_compra($c['estado'])) ?></span>
                <?php if ($c['sol_estado'] === 'pendiente'): ?>
                  <span class="req-state">Cancelación en revisión desde el <?= e(fecha($c['sol_fecha'])) ?></span>
                <?php elseif ($c['sol_estado'] === 'aprobada'): ?>
                  <span class="req-state">Cancelación aprobada · reembolso <?= (int)$c['sol_pct'] ?>%</span>
                <?php elseif ($c['sol_estado'] === 'rechazada'): ?>
                  <span class="req-state" title="<?= e($c['sol_respuesta']) ?>">Cancelación rechazada<?= $c['sol_respuesta'] ? ': ' . e($c['sol_respuesta']) : '' ?></span>
                <?php endif; ?>
              </td>
              <td class="n"><?= dinero($c['total']) ?></td>
              <td>
                <div class="tbl-actions">
                  <a class="btn-outline btn-sm" href="<?= url('comprobante.php?n=' . rawurlencode($c['numero'])) ?>">Comprobante</a>
                  <?php if ($puedeCancelar): ?>
                    <a class="btn-outline btn-sm" href="<?= url('cancelar.php?n=' . rawurlencode($c['numero'])) ?>">Solicitar cancelación</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="muted" style="font-size:14px;margin-top:18px">¿Dudas con una compra? Escríbenos por <a class="link" href="<?= e(wa_link('Hola, tengo una consulta sobre mi compra')) ?>" target="_blank" rel="noopener">WhatsApp</a> o desde la página de <a class="link" href="<?= url('contacto.php') ?>">contacto</a>.</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
