<?php
require dirname(__DIR__) . '/includes/app.php';
$yo = requiere_permiso('cancelaciones');
$resuelve = puede('compras_editar');
$uid = (int)$yo['id'];

$numeroForm = '';
$canalForm = 'whatsapp';
$motivoForm = '';
$detalleForm = '';
$erroresReg = [];

if (es_post()) {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'registrar') {
        // Cualquier rol del personal puede registrar una solicitud recibida por teléfono, WhatsApp, correo o en oficina
        $numeroForm = mb_strtoupper(post('numero', 20));
        $canalForm = post('canal', 20);
        $motivoForm = post('motivo', 80);
        $detalleForm = post('detalle', 1000);
        if (preg_match('/^\d{1,6}$/', $numeroForm)) {
            $numeroForm = 'BCF-' . str_pad($numeroForm, 6, '0', STR_PAD_LEFT);
        }
        $c = q('SELECT * FROM compras WHERE numero = ?', [$numeroForm])->fetch();
        if (!$c) {
            $erroresReg['numero'] = 'No existe una compra con ese número.';
        } elseif ($c['estado'] === 'anulada') {
            $erroresReg['numero'] = 'Esa compra ya está anulada.';
        } elseif (solicitud_pendiente((int)$c['id'])) {
            $erroresReg['numero'] = 'Esa compra ya tiene una solicitud pendiente.';
        }
        if (!isset(CANALES[$canalForm]) || $canalForm === 'web') {
            $erroresReg['canal'] = 'Elige por dónde se comunicó el cliente.';
        }
        if (!in_array($motivoForm, MOTIVOS_CANCELACION, true)) {
            $erroresReg['motivo'] = 'Elige el motivo.';
        }
        if (!$erroresReg) {
            $pol = politica_reembolso($c['fecha_viaje'], (float)$c['total']);
            q('INSERT INTO solicitudes_cancelacion (compra_id, usuario_id, canal, motivo, detalle, porcentaje_reembolso, monto_reembolso, registrado_por) VALUES (?,?,?,?,?,?,?,?)', [
                $c['id'], $c['usuario_id'], $canalForm, $motivoForm, $detalleForm ?: null, $pol['porcentaje'], $pol['monto'], $uid,
            ]);
            registrar_evento((int)$c['id'], 'solicitud', 'Solicitud de cancelación por ' . mb_strtolower(CANALES[$canalForm]) . ': ' . $motivoForm . '.', $uid);
            flash('ok', 'Solicitud registrada para ' . $c['numero'] . '.' . ($resuelve ? '' : ' Un vendedor o la administración la resolverá.'));
            redirigir('admin/cancelaciones.php');
        }
    } elseif (!$resuelve) {
        flash('error', 'Tu rol puede registrar solicitudes, pero no aprobarlas ni anular compras.');
        redirigir('admin/cancelaciones.php');
    } elseif ($accion === 'aprobar' || $accion === 'rechazar') {
        $s = q("SELECT s.*, c.numero, c.total, c.fecha_viaje, c.estado AS compra_estado FROM solicitudes_cancelacion s JOIN compras c ON c.id = s.compra_id
                WHERE s.id = ? AND s.estado = 'pendiente'", [(int)($_POST['id'] ?? 0)])->fetch();
        $respuesta = post('respuesta', 500);
        if (!$s) {
            flash('error', 'La solicitud ya fue resuelta o no existe.');
        } elseif ($accion === 'rechazar' && mb_strlen($respuesta) < 5) {
            flash('error', 'Escribe al cliente el motivo del rechazo.');
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            if ($accion === 'aprobar') {
                $pct = (int)($_POST['porcentaje'] ?? $s['porcentaje_reembolso']);
                $pct = in_array($pct, [0, 50, 100], true) ? $pct : (int)$s['porcentaje_reembolso'];
                // Si el pago nunca se confirmó, no hay dinero que devolver
                $monto = $s['compra_estado'] === 'pagada' ? round((float)$s['total'] * $pct / 100, 2) : 0.0;
                q("UPDATE solicitudes_cancelacion SET estado = 'aprobada', porcentaje_reembolso = ?, monto_reembolso = ?, respuesta = ?, resuelto_por = ?, resuelto_en = NOW() WHERE id = ?",
                    [$pct, $monto, $respuesta ?: null, $uid, $s['id']]);
                q("UPDATE compras SET estado = 'anulada' WHERE id = ?", [$s['compra_id']]);
                registrar_evento((int)$s['compra_id'], 'anulada', 'Solicitud aprobada. ' . ($monto > 0 ? 'Reembolso del ' . $pct . '%: ' . dinero($monto) . '.' : 'Sin reembolso.') . ($respuesta ? ' ' . $respuesta : ''), $uid);
                $txt = 'Solicitud aprobada: ' . $s['numero'] . ' quedó anulada.';
            } else {
                q("UPDATE solicitudes_cancelacion SET estado = 'rechazada', respuesta = ?, resuelto_por = ?, resuelto_en = NOW() WHERE id = ?", [$respuesta, $uid, $s['id']]);
                registrar_evento((int)$s['compra_id'], 'solicitud_rechazada', $respuesta, $uid);
                $txt = 'Solicitud rechazada. La compra ' . $s['numero'] . ' sigue vigente.';
            }
            $pdo->commit();
            flash('ok', $txt);
        }
        redirigir('admin/cancelaciones.php');
    } elseif ($accion === 'confirmar' || $accion === 'anular') {
        $c = q('SELECT * FROM compras WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
        $motivo = post('motivo', 300);
        if (!$c) {
            flash('error', 'La compra no existe.');
        } elseif ($accion === 'confirmar') {
            if ($c['estado'] !== 'pendiente') {
                flash('error', $c['numero'] . ' no está pendiente.');
            } else {
                q("UPDATE compras SET estado = 'pagada' WHERE id = ?", [$c['id']]);
                registrar_evento((int)$c['id'], 'pago_confirmado', 'Pago verificado' . ($c['banco'] ? ' en ' . $c['banco'] : '') . ($c['referencia_pago'] ? ' (ref. ' . $c['referencia_pago'] . ')' : '') . '.', $uid);
                flash('ok', 'Pago de ' . $c['numero'] . ' confirmado. El cliente ya ve su compra como pagada.');
            }
        } else {
            if ($c['estado'] === 'anulada') {
                flash('error', $c['numero'] . ' ya está anulada.');
            } elseif (mb_strlen($motivo) < 5) {
                flash('error', 'Escribe el motivo de la anulación.');
            } else {
                q("UPDATE compras SET estado = 'anulada' WHERE id = ?", [$c['id']]);
                // Si había una solicitud abierta, queda resuelta con esta anulación
                q("UPDATE solicitudes_cancelacion SET estado = 'aprobada', respuesta = ?, resuelto_por = ?, resuelto_en = NOW() WHERE compra_id = ? AND estado = 'pendiente'", [$motivo, $uid, $c['id']]);
                registrar_evento((int)$c['id'], 'anulada', $motivo, $uid);
                flash('ok', $c['numero'] . ' quedó anulada.');
            }
        }
        redirigir('admin/cancelaciones.php');
    }
}

$pendientesSol = q("SELECT s.*, c.numero, c.total, c.estado AS compra_estado, c.fecha_viaje, c.metodo_pago, c.usuario_id AS cid,
                           CONCAT(u.nombre, ' ', u.apellido) AS cliente, u.telefono, u.email,
                           CONCAT(r.nombre, ' ', r.apellido) AS registrado, r.rol AS registrado_rol,
                           (SELECT GROUP_CONCAT(CONCAT(d.descripcion, ' × ', d.cantidad) SEPARATOR '||') FROM compra_detalle d WHERE d.compra_id = c.id) AS paquetes
                    FROM solicitudes_cancelacion s JOIN compras c ON c.id = s.compra_id JOIN usuarios u ON u.id = s.usuario_id
                    LEFT JOIN usuarios r ON r.id = s.registrado_por
                    WHERE s.estado = 'pendiente' ORDER BY s.creado_en")->fetchAll();
$pendientesPago = q("SELECT c.*, CONCAT(u.nombre, ' ', u.apellido) AS cliente, u.telefono,
                            TIMESTAMPDIFF(HOUR, c.creado_en, NOW()) AS horas,
                            (SELECT GROUP_CONCAT(CONCAT(d.descripcion, ' × ', d.cantidad) SEPARATOR '||') FROM compra_detalle d WHERE d.compra_id = c.id) AS paquetes
                     FROM compras c JOIN usuarios u ON u.id = c.usuario_id WHERE c.estado = 'pendiente' ORDER BY c.creado_en")->fetchAll();
$historial = q("SELECT s.*, c.numero, CONCAT(u.nombre, ' ', u.apellido) AS cliente, CONCAT(r.nombre, ' ', r.apellido) AS resolvio
                FROM solicitudes_cancelacion s JOIN compras c ON c.id = s.compra_id JOIN usuarios u ON u.id = s.usuario_id
                LEFT JOIN usuarios r ON r.id = s.resuelto_por
                WHERE s.estado <> 'pendiente' ORDER BY s.resuelto_en DESC LIMIT 15")->fetchAll();
$mes = q("SELECT COUNT(*) n, COALESCE(SUM(s.monto_reembolso),0) m FROM solicitudes_cancelacion s WHERE s.estado = 'aprobada' AND s.resuelto_en >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetch();
$anuladasMes = (int)q("SELECT COUNT(DISTINCT compra_id) FROM compra_eventos WHERE accion = 'anulada' AND creado_en >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetchColumn();

$err = fn(string $k) => isset($erroresReg[$k]) ? ' aria-invalid="true" aria-describedby="r' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="r' . $k . '-err">' . e($erroresReg[$k] ?? '') . '</span>';
$rolTxt = ['administrador' => 'Administración', 'vendedor' => 'Ventas', 'soporte' => 'Soporte', 'cliente' => 'el cliente'];

$titulo = 'Anulaciones y confirmaciones';
$seccion = 'cancelaciones';
$accionTop = '<a class="btn" href="#registrar">Registrar solicitud</a>';
require __DIR__ . '/_header.php';
?>
<section class="kpis" aria-label="Indicadores">
  <div class="kpi"><span>Solicitudes pendientes</span><b><?= count($pendientesSol) ?></b><small>Clientes que piden cancelar</small></div>
  <div class="kpi"><span>Pagos por verificar</span><b><?= count($pendientesPago) ?></b><small><?= dinero(array_sum(array_column($pendientesPago, 'total'))) ?> en transferencias y depósitos</small></div>
  <div class="kpi"><span>Anuladas este mes</span><b><?= $anuladasMes ?></b><small><?= (int)$mes['n'] ?> por solicitud del cliente</small></div>
  <div class="kpi"><span>Reembolsos del mes</span><b><?= dinero($mes['m'], false) ?></b><small>Aprobados para devolver</small></div>
</section>

<?php if (!$resuelve): ?>
  <div class="alert">Tu rol (soporte) registra las solicitudes que llegan por teléfono, WhatsApp o correo. Aprobarlas, confirmar pagos y anular compras le corresponde a Ventas o a la administración.</div>
<?php endif; ?>

<section class="panel" aria-labelledby="t-sol">
  <h2 class="panel-h" id="t-sol">Solicitudes de cancelación <small class="muted" style="font-size:13px;letter-spacing:0">la más antigua primero</small></h2>
  <?php if (!$pendientesSol): ?>
    <p class="muted">No hay solicitudes pendientes. Todo al día.</p>
  <?php else: ?>
    <div class="reqs">
      <?php foreach ($pendientesSol as $s):
          $pol = politica_reembolso($s['fecha_viaje'], (float)$s['total']);
          $sinPago = $s['compra_estado'] !== 'pagada'; ?>
        <article class="req">
          <header class="req-h">
            <div>
              <b><a class="link" href="<?= url('admin/compra.php?id=' . $s['compra_id']) ?>"><?= e($s['numero']) ?></a> · <a class="link" href="<?= url('admin/cliente.php?id=' . $s['cid']) ?>"><?= e($s['cliente']) ?></a></b>
              <small><?= e(CANALES[$s['canal']] ?? $s['canal']) ?> · <?= e(fecha($s['creado_en'], true)) ?> · registrada por <?= $s['registrado_por'] == $s['usuario_id'] ? 'el cliente' : e($s['registrado']) ?></small>
            </div>
            <span class="pill-s"><?= e($s['motivo']) ?></span>
          </header>
          <div class="req-b">
            <div>
              <p class="req-pkg"><?= implode('<br>', array_map('e', explode('||', (string)$s['paquetes']))) ?></p>
              <?php if ($s['detalle']): ?><blockquote><?= e($s['detalle']) ?></blockquote><?php endif; ?>
              <p class="req-meta">Viaje el <?= e(fecha($s['fecha_viaje'])) ?> (faltan <?= $pol['dias'] ?> días) · Pago: <?= e($s['metodo_pago']) ?>, <?= e($s['compra_estado']) ?><?= $s['telefono'] ? ' · Tel. ' . e($s['telefono']) : '' ?></p>
            </div>
            <dl class="req-money">
              <div><dt>Total</dt><dd><?= dinero($s['total']) ?></dd></div>
              <div><dt>Política hoy</dt><dd><?= $pol['porcentaje'] ?>%</dd></div>
              <div><dt>A devolver</dt><dd><?= $sinPago ? '$0 (no pagó)' : dinero($pol['monto']) ?></dd></div>
            </dl>
          </div>
          <?php if ($resuelve): ?>
            <div class="req-actions">
              <form method="post" class="req-form" data-confirm="La compra <?= e($s['numero']) ?> quedará anulada y el cliente verá la respuesta." data-confirm-title="¿Aprobar y anular?">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="aprobar"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <div class="field"><label for="pct-<?= (int)$s['id'] ?>">Reembolso</label>
                  <select id="pct-<?= (int)$s['id'] ?>" name="porcentaje"<?= $sinPago ? ' disabled' : '' ?>>
                    <?php foreach ([100 => '100% (total)', 50 => '50%', 0 => 'Sin reembolso'] as $k => $v): ?><option value="<?= $k ?>"<?= $pol['porcentaje'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="field grow"><label for="resp-a-<?= (int)$s['id'] ?>">Respuesta al cliente <span class="opt">opcional</span></label><input id="resp-a-<?= (int)$s['id'] ?>" name="respuesta" maxlength="500" placeholder="Ej.: Reembolso por transferencia en 5 días hábiles."></div>
                <button class="btn" type="submit">Aprobar y anular</button>
              </form>
              <form method="post" class="req-form" data-confirm="La compra <?= e($s['numero']) ?> seguirá vigente." data-confirm-title="¿Rechazar la solicitud?">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="rechazar"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <div class="field grow"><label for="resp-r-<?= (int)$s['id'] ?>">Motivo del rechazo</label><input id="resp-r-<?= (int)$s['id'] ?>" name="respuesta" required minlength="5" maxlength="500" placeholder="Ej.: Fuera de plazo; ofrecemos cambio de fecha sin costo."></div>
                <button class="btn-outline" type="submit">Rechazar</button>
              </form>
            </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="panel" aria-labelledby="t-pagos">
  <h2 class="panel-h" id="t-pagos">Pagos por verificar <small class="muted" style="font-size:13px;letter-spacing:0">confirma cuando el dinero llegue al banco</small></h2>
  <?php if (!$pendientesPago): ?>
    <p class="muted">No hay pagos pendientes.</p>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Comprobante</th><th>Cliente</th><th>Paquetes</th><th>Banco y referencia</th><th>Espera</th><th class="n">Total</th><?php if ($resuelve): ?><th><span class="sr-only">Acciones</span></th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($pendientesPago as $c): $h = (int)$c['horas']; ?>
            <tr>
              <td><a class="link" href="<?= url('admin/compra.php?id=' . $c['id']) ?>"><?= e($c['numero']) ?></a><br><small class="muted"><?= e(fecha($c['creado_en'], true)) ?></small></td>
              <td><a class="link" href="<?= url('admin/cliente.php?id=' . $c['usuario_id']) ?>"><?= e($c['cliente']) ?></a><br><small class="muted"><?= e($c['telefono']) ?></small></td>
              <td><?= implode('<br>', array_map('e', explode('||', (string)$c['paquetes']))) ?></td>
              <td><?= e(ucfirst($c['metodo_pago'])) ?> · <?= e($c['banco']) ?><br><small class="muted">Ref. <?= e($c['referencia_pago']) ?></small></td>
              <td><span class="pill-s<?= $h >= 24 ? ' on' : '' ?>"><?= $h < 1 ? 'Recién' : ($h < 48 ? $h . ' h' : intdiv($h, 24) . ' días') ?></span></td>
              <td class="n"><?= dinero($c['total']) ?></td>
              <?php if ($resuelve): ?>
                <td>
                  <div class="row-actions">
                    <form method="post" data-confirm="Marca <?= e($c['numero']) ?> como pagada. Hazlo solo si el depósito o la transferencia ya se ve en el banco." data-confirm-title="¿Confirmar pago?">
                      <?= csrf_field() ?><input type="hidden" name="accion" value="confirmar"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <button class="btn btn-sm" type="submit">Confirmar pago</button>
                    </form>
                    <details class="pop">
                      <summary class="btn-outline btn-sm">Anular</summary>
                      <form method="post" class="pop-body" data-confirm="La compra <?= e($c['numero']) ?> quedará anulada." data-confirm-title="¿Anular compra?">
                        <?= csrf_field() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <div class="field"><label for="mot-<?= (int)$c['id'] ?>">Motivo</label><input id="mot-<?= (int)$c['id'] ?>" name="motivo" required minlength="5" maxlength="300" placeholder="Ej.: El pago no llegó en 72 horas."></div>
                        <button class="btn btn-sm" type="submit">Anular compra</button>
                      </form>
                    </details>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="cols">
  <section class="panel" id="registrar" aria-labelledby="t-reg">
    <h2 id="t-reg">Registrar solicitud recibida</h2>
    <p class="muted" style="margin:-8px 0 18px;font-size:14px">Cuando el cliente llama, escribe por WhatsApp o va a la oficina pidiendo cancelar. El reembolso se calcula solo según la política.</p>
    <?php if ($erroresReg): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
    <form method="post" class="form" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="registrar">
      <div class="two">
        <div class="field">
          <label for="rnumero">N.º de compra</label>
          <input id="rnumero" name="numero" value="<?= e($numeroForm) ?>" required maxlength="20" placeholder="BCF-000014 o 14" autocomplete="off"<?= $err('numero') ?>>
          <?= $msg('numero') ?>
        </div>
        <div class="field">
          <label for="rcanal">Canal</label>
          <select id="rcanal" name="canal" required<?= $err('canal') ?>>
            <?php foreach (CANALES as $k => $v): if ($k === 'web') continue; ?><option value="<?= $k ?>"<?= $canalForm === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
          </select>
          <?= $msg('canal') ?>
        </div>
      </div>
      <div class="field">
        <label for="rmotivo">Motivo</label>
        <select id="rmotivo" name="motivo" required data-msg-req="Elige el motivo."<?= $err('motivo') ?>>
          <option value="">Elige un motivo</option>
          <?php foreach (MOTIVOS_CANCELACION as $m): ?><option<?= $motivoForm === $m ? ' selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
        </select>
        <?= $msg('motivo') ?>
      </div>
      <div class="field">
        <label for="rdetalle">Lo que dijo el cliente <span class="opt">opcional</span></label>
        <textarea id="rdetalle" name="detalle" maxlength="1000" style="min-height:90px"><?= e($detalleForm) ?></textarea>
      </div>
      <div class="form-actions"><button class="btn" type="submit">Registrar solicitud</button></div>
    </form>
  </section>

  <section class="panel" aria-labelledby="t-hist">
    <h2 id="t-hist">Resueltas recientemente</h2>
    <?php if (!$historial): ?>
      <p class="muted">Aún no hay solicitudes resueltas.</p>
    <?php else: ?>
      <ul class="timeline-s">
        <?php foreach ($historial as $h): ?>
          <li>
            <b><?= e($h['numero']) ?> · <?= e($h['cliente']) ?></b>
            <span class="pill-s <?= $h['estado'] === 'aprobada' ? 'on' : 'off' ?>"><?= $h['estado'] === 'aprobada' ? 'Anulada' : 'Rechazada' ?></span>
            <small><?= e(fecha($h['resuelto_en'], true)) ?> · <?= e($h['resolvio'] ?: 'Sistema') ?> · <?= $h['estado'] === 'aprobada' ? 'reembolso ' . dinero($h['monto_reembolso']) : e($h['motivo']) ?></small>
            <?php if ($h['respuesta']): ?><p><?= e($h['respuesta']) ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
