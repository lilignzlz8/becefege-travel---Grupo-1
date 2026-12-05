<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('compras');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = q("SELECT c.*, u.nombre, u.apellido, u.email, u.cedula, u.telefono, u.creado_en AS cliente_desde
        FROM compras c JOIN usuarios u ON u.id = c.usuario_id WHERE c.id = ?", [$id])->fetch();
if (!$c) {
    flash('error', 'La compra no existe.');
    redirigir('admin/compras.php');
}

if (es_post()) {
    csrf_verificar();
    $nuevo = post('estado', 20);
    $nota = post('nota', 300);
    if (($_POST['accion'] ?? '') === 'nota') {
        // Cualquier rol con acceso a compras puede dejar notas internas
        if (mb_strlen($nota) >= 3) {
            registrar_evento($id, 'nota', $nota, (int)usuario()['id']);
            flash('ok', 'Nota agregada al historial.');
        }
    } elseif (!puede('compras_editar')) {
        flash('error', 'Tu rol no puede cambiar el estado de las compras.');
    } else {
        if (in_array($nuevo, ['pagada', 'pendiente', 'anulada'], true) && $nuevo !== $c['estado']) {
            if ($nuevo === 'anulada' && mb_strlen($nota) < 5) {
                flash('error', 'Para anular escribe el motivo (se guarda en el historial).');
                redirigir('admin/compra.php?id=' . $id);
            }
            q('UPDATE compras SET estado = ? WHERE id = ?', [$nuevo, $id]);
            $accion = match (true) {
                $nuevo === 'anulada' => 'anulada',
                $nuevo === 'pagada' && $c['estado'] === 'pendiente' => 'pago_confirmado',
                $nuevo === 'pendiente' && $c['estado'] === 'anulada' => 'reactivada',
                default => 'estado',
            };
            registrar_evento($id, $accion, 'De ' . $c['estado'] . ' a ' . $nuevo . '.' . ($nota ? ' ' . $nota : ''), (int)usuario()['id']);
            if ($nuevo === 'anulada') {
                q("UPDATE solicitudes_cancelacion SET estado = 'aprobada', respuesta = ?, resuelto_por = ?, resuelto_en = NOW() WHERE compra_id = ? AND estado = 'pendiente'", [$nota, usuario()['id'], $id]);
            }
            flash('ok', 'Estado de ' . $c['numero'] . ' actualizado a ' . $nuevo . '.');
        }
    }
    redirigir('admin/compra.php?id=' . $id);
}
$detalle = q('SELECT d.*, p.slug FROM compra_detalle d LEFT JOIN paquetes p ON p.id = d.paquete_id WHERE d.compra_id = ?', [$id])->fetchAll();
$eventos = q("SELECT e.*, CONCAT(u.nombre, ' ', u.apellido) AS quien, u.rol FROM compra_eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id WHERE e.compra_id = ? ORDER BY e.creado_en DESC, e.id DESC", [$id])->fetchAll();
$solicitud = solicitud_pendiente($id);

$titulo = 'Compra ' . $c['numero'];
$seccion = 'compras';
$accionTop = '<a class="btn-outline" href="' . url('admin/compras.php') . '">← Compras</a><a class="btn" href="' . url('comprobante.php?n=' . rawurlencode($c['numero'])) . '">Ver comprobante</a>';
require __DIR__ . '/_header.php';
?>
<div class="cols">
  <section class="panel">
    <h2 class="panel-h">Detalle <span class="badge <?= e($c['estado']) ?>"><?= e(estado_compra($c['estado'])) ?></span></h2>
    <div class="tbl-wrap" style="margin:0 0 16px">
      <table class="tbl" style="min-width:0">
        <thead><tr><th>Producto</th><th class="n">Cant.</th><th class="n">P. unit.</th><th class="n">Total</th></tr></thead>
        <tbody>
          <?php foreach ($detalle as $d): ?>
            <tr>
              <td><?= $d['slug'] ? '<a class="link" href="' . url('paquete.php?p=' . rawurlencode($d['slug'])) . '" target="_blank" rel="noopener">' . e($d['descripcion']) . '</a>' : e($d['descripcion']) . ' <small class="muted">(eliminado)</small>' ?></td>
              <td class="n"><?= (int)$d['cantidad'] ?></td><td class="n"><?= dinero($d['precio_unitario']) ?></td><td class="n"><?= dinero($d['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="max-width:320px;margin-left:auto">
      <div class="ln"><span>Subtotal</span><span><?= dinero($c['subtotal']) ?></span></div>
      <div class="ln"><span>IVA</span><span><?= dinero($c['iva']) ?></span></div>
      <div class="ln tot"><span>Total</span><span><?= dinero($c['total']) ?></span></div>
    </div>
  </section>

  <section class="panel">
    <h2>Datos</h2>
    <dl class="dl">
      <dt>Cliente</dt><dd><a class="link" href="<?= url('admin/cliente.php?id=' . $c['usuario_id']) ?>"><?= e($c['nombre'] . ' ' . $c['apellido']) ?></a><br><?= e($c['email']) ?><br>C.I. <?= e($c['cedula']) ?> · <?= e($c['telefono']) ?></dd>
      <dt>Pasajero</dt><dd><?= e($c['pasajero_nombre']) ?> · <?= e($c['pasajero_documento']) ?><br><?= e($c['pasajero_email']) ?> · <?= e($c['pasajero_telefono']) ?></dd>
      <dt>Fecha de compra</dt><dd><?= e(fecha($c['creado_en'], true)) ?></dd>
      <dt>Fecha de viaje</dt><dd><?= e(fecha($c['fecha_viaje'])) ?></dd>
      <dt>Método de pago</dt><dd><?= e(metodo_pago($c)) ?><?= $c['banco'] ? '<br>' . e($c['banco']) : '' ?></dd>
      <?php if ($c['notas']): ?><dt>Notas</dt><dd><?= e($c['notas']) ?></dd><?php endif; ?>
    </dl>
    <?php if (puede('compras_editar')): ?>
      <form method="post" class="toolbar" style="margin-top:22px" data-confirm="Se cambiará el estado de la compra <?= e($c['numero']) ?>." data-confirm-title="¿Cambiar estado?">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="field"><label for="estado">Cambiar estado</label>
          <select id="estado" name="estado"><?php foreach (['pagada' => 'Pagada', 'pendiente' => 'Pendiente de verificación', 'anulada' => 'Anulada'] as $k => $v): ?><option value="<?= $k ?>"<?= $c['estado'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
        </div>
        <div class="field grow"><label for="nota">Motivo o nota <span class="opt">obligatorio al anular</span></label><input id="nota" name="nota" maxlength="300"></div>
        <button class="btn" type="submit">Guardar estado</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<?php if ($solicitud): ?>
  <div class="alert">El cliente pidió cancelar esta compra (<?= e(CANALES[$solicitud['canal']] ?? $solicitud['canal']) ?>, <?= e(fecha($solicitud['creado_en'], true)) ?>): <?= e($solicitud['motivo']) ?>.&nbsp;<a class="link" href="<?= url('admin/cancelaciones.php') ?>">Resolver en Anulaciones</a></div>
<?php endif; ?>

<section class="panel" aria-labelledby="t-hist">
  <h2 class="panel-h" id="t-hist">Historial</h2>
  <?php if (!$eventos): ?>
    <p class="muted">Sin movimientos registrados.</p>
  <?php else: ?>
    <ol class="timeline-s">
      <?php foreach ($eventos as $ev): ?>
        <li>
          <b><?= e(evento_txt($ev['accion'])) ?></b>
          <small><?= e(fecha($ev['creado_en'], true)) ?> · <?= $ev['quien'] ? e($ev['quien']) . ($ev['rol'] === 'cliente' ? ' (cliente)' : '') : 'Sistema' ?></small>
          <?php if ($ev['detalle']): ?><p><?= e($ev['detalle']) ?></p><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <?php if (puede('compras')): ?>
    <form method="post" class="toolbar" style="margin-top:18px">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="accion" value="nota">
      <div class="field grow"><label for="nota2">Agregar nota interna</label><input id="nota2" name="nota" required minlength="3" maxlength="300" placeholder="Ej.: Cliente confirmó por teléfono la fecha de salida."></div>
      <button class="btn-outline" type="submit">Agregar nota</button>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
