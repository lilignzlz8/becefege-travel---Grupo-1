<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('clientes');

$id = (int)($_GET['id'] ?? 0);
// Nunca se selecciona password_hash: la ficha muestra todo excepto la contraseña
$c = q("SELECT id, nombre, apellido, cedula, telefono, email, rol, direccion, ciudad, fecha_nacimiento, activo, creado_en, actualizado_en, ultimo_acceso
        FROM usuarios WHERE id = ? AND rol = 'cliente'", [$id])->fetch();
if (!$c) {
    flash('error', 'El cliente no existe.');
    redirigir('admin/clientes.php');
}

$compras = q("SELECT c.*, (SELECT GROUP_CONCAT(CONCAT(d.descripcion, ' × ', d.cantidad) SEPARATOR '||') FROM compra_detalle d WHERE d.compra_id = c.id) AS paquetes,
                     (SELECT SUM(d.cantidad) FROM compra_detalle d WHERE d.compra_id = c.id) AS viajeros
              FROM compras c WHERE c.usuario_id = ? ORDER BY c.creado_en DESC", [$id])->fetchAll();
$solicitudes = q("SELECT s.*, c.numero FROM solicitudes_cancelacion s JOIN compras c ON c.id = s.compra_id WHERE s.usuario_id = ? ORDER BY s.creado_en DESC", [$id])->fetchAll();
$mensajes = q('SELECT * FROM mensajes_contacto WHERE usuario_id = ? OR email = ? ORDER BY creado_en DESC', [$id, $c['email']])->fetchAll();

$pagado = array_sum(array_map(fn($x) => $x['estado'] === 'pagada' ? (float)$x['total'] : 0, $compras));
$viajeros = array_sum(array_map(fn($x) => $x['estado'] !== 'anulada' ? (int)$x['viajeros'] : 0, $compras));
$edad = $c['fecha_nacimiento'] ? (new DateTimeImmutable($c['fecha_nacimiento']))->diff(new DateTimeImmutable('today'))->y : null;
$nada = '<span class="muted">Sin registrar</span>';

$titulo = $c['nombre'] . ' ' . $c['apellido'];
$seccion = 'clientes';
$accionTop = '<a class="btn-outline" href="' . url('admin/clientes.php') . '">← Clientes</a>'
    . ($c['telefono'] ? '<a class="btn" href="' . e('https://wa.me/593' . ltrim(preg_replace('/\D/', '', $c['telefono']), '0')) . '" target="_blank" rel="noopener">WhatsApp</a>' : '');
require __DIR__ . '/_header.php';
?>
<section class="kpis" aria-label="Resumen del cliente">
  <div class="kpi"><span>Total pagado</span><b><?= dinero($pagado, false) ?></b><small>Solo compras pagadas</small></div>
  <div class="kpi"><span>Compras</span><b><?= count($compras) ?></b><small><?= $compras ? 'Última el ' . e(fecha($compras[0]['creado_en'])) : 'Aún no compra' ?></small></div>
  <div class="kpi"><span>Viajeros</span><b><?= $viajeros ?></b><small>Cupos en compras vigentes</small></div>
  <div class="kpi"><span>Cliente desde</span><b style="font-size:clamp(26px,2.4vw,34px)"><?= e(fecha($c['creado_en'])) ?></b><small><?= $c['activo'] ? 'Cuenta activa' : 'Cuenta desactivada' ?></small></div>
</section>

<div class="cols">
  <section class="panel" aria-labelledby="t-datos">
    <h2 id="t-datos">Datos del cliente</h2>
    <dl class="dl">
      <dt>Código</dt><dd>CLI-<?= str_pad((string)$c['id'], 5, '0', STR_PAD_LEFT) ?></dd>
      <dt>Nombre</dt><dd><?= e($c['nombre'] . ' ' . $c['apellido']) ?></dd>
      <dt>Cédula</dt><dd><?= $c['cedula'] ? e($c['cedula']) : $nada ?></dd>
      <dt>Correo</dt><dd><a class="link" href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></dd>
      <dt>Teléfono</dt><dd><?= $c['telefono'] ? e($c['telefono']) : $nada ?></dd>
      <dt>Nacimiento</dt><dd><?= $c['fecha_nacimiento'] ? e(fecha($c['fecha_nacimiento'])) . ' · ' . $edad . ' años' : $nada ?></dd>
      <dt>Ciudad</dt><dd><?= $c['ciudad'] ? e($c['ciudad']) : $nada ?></dd>
      <dt>Dirección</dt><dd><?= $c['direccion'] ? e($c['direccion']) : $nada ?></dd>
      <dt>Registro</dt><dd><?= e(fecha($c['creado_en'], true)) ?></dd>
      <dt>Último ingreso</dt><dd><?= $c['ultimo_acceso'] ? e(fecha($c['ultimo_acceso'], true)) : '<span class="muted">Nunca</span>' ?></dd>
      <dt>Datos editados</dt><dd><?= $c['actualizado_en'] ? e(fecha($c['actualizado_en'], true)) : '<span class="muted">Sin cambios</span>' ?></dd>
      <dt>Contraseña</dt><dd><span class="muted">Protegida (cifrada, no visible)</span></dd>
    </dl>
  </section>

  <section class="panel" aria-labelledby="t-sol">
    <h2 class="panel-h" id="t-sol">Solicitudes de cancelación <?php if (puede('cancelaciones')): ?><a class="link" href="<?= url('admin/cancelaciones.php') ?>">Ir a anulaciones</a><?php endif; ?></h2>
    <?php if (!$solicitudes): ?>
      <p class="muted">Este cliente no ha pedido cancelaciones.</p>
    <?php else: ?>
      <ul class="timeline-s">
        <?php foreach ($solicitudes as $s): ?>
          <li>
            <b><?= e($s['numero']) ?> · <?= e($s['motivo']) ?></b>
            <span class="pill-s <?= $s['estado'] === 'pendiente' ? '' : ($s['estado'] === 'aprobada' ? 'on' : 'off') ?>"><?= e(ucfirst($s['estado'])) ?></span>
            <small><?= e(CANALES[$s['canal']] ?? $s['canal']) ?> · <?= e(fecha($s['creado_en'], true)) ?> · reembolso <?= (int)$s['porcentaje_reembolso'] ?>% (<?= dinero($s['monto_reembolso']) ?>)</small>
            <?php if ($s['respuesta']): ?><p><?= e($s['respuesta']) ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2 style="margin-top:28px">Mensajes enviados</h2>
    <?php if (!$mensajes): ?>
      <p class="muted">Sin mensajes de contacto.</p>
    <?php else: ?>
      <ul class="timeline-s">
        <?php foreach ($mensajes as $m): ?>
          <li><b><?= e($m['asunto']) ?></b><small><?= e(fecha($m['creado_en'], true)) ?></small><p><?= e($m['mensaje']) ?></p></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="panel" aria-labelledby="t-compras">
  <h2 class="panel-h" id="t-compras">Historial de compras</h2>
  <?php if (!$compras): ?>
    <p class="muted">Aún no tiene compras.</p>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Comprobante</th><th>Fecha</th><th>Paquetes</th><th>Salida</th><th>Pago</th><th>Estado</th><th class="n">Total</th></tr></thead>
        <tbody>
          <?php foreach ($compras as $x): ?>
            <tr<?= $x['estado'] === 'anulada' ? ' class="muted-row"' : '' ?>>
              <td><a class="link" href="<?= url('admin/compra.php?id=' . $x['id']) ?>"><?= e($x['numero']) ?></a></td>
              <td><?= e(fecha($x['creado_en'], true)) ?></td>
              <td><?= implode('<br>', array_map('e', explode('||', (string)$x['paquetes']))) ?></td>
              <td><?= e(fecha($x['fecha_viaje'])) ?></td>
              <td><?= e(metodo_pago($x)) ?></td>
              <td><span class="badge <?= e($x['estado']) ?>"><?= e(ucfirst($x['estado'])) ?></span></td>
              <td class="n"><?= dinero($x['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
