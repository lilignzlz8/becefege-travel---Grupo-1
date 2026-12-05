<?php
require __DIR__ . '/includes/app.php';

$u = requiere_login();
$numero = (string)($_GET['n'] ?? $_POST['n'] ?? '');
$c = q('SELECT * FROM compras WHERE numero = ? AND usuario_id = ?', [$numero, $u['id']])->fetch();
if (!$c) {
    flash('error', 'No encontramos esa compra en tu cuenta.');
    redirigir('mis-compras.php');
}
if (!compra_cancelable($c)) {
    flash('info', $c['estado'] === 'anulada' ? 'Esa compra ya está anulada.'
        : ($c['fecha_viaje'] <= date('Y-m-d') ? 'El viaje ya salió; escríbenos por WhatsApp para revisar tu caso.' : 'Ya enviaste una solicitud para esta compra. Te responderemos pronto.'));
    redirigir('mis-compras.php');
}

$detalle = q('SELECT descripcion, cantidad, total FROM compra_detalle WHERE compra_id = ? ORDER BY id', [$c['id']])->fetchAll();
$pol = politica_reembolso($c['fecha_viaje'], (float)$c['total']);
$motivo = '';
$texto = '';
$errores = [];

if (es_post()) {
    csrf_verificar();
    $motivo = post('motivo', 80);
    $texto = post('detalle', 1000);
    if (!in_array($motivo, MOTIVOS_CANCELACION, true)) {
        $errores['motivo'] = 'Elige el motivo de la cancelación.';
    }
    if ($motivo === 'Otro motivo' && mb_strlen($texto) < 10) {
        $errores['detalle'] = 'Cuéntanos el motivo en al menos 10 caracteres.';
    }
    if (empty($_POST['acepto'])) {
        $errores['acepto'] = 'Confirma que leíste la política de reembolso.';
    }
    if (!$errores) {
        q('INSERT INTO solicitudes_cancelacion (compra_id, usuario_id, canal, motivo, detalle, porcentaje_reembolso, monto_reembolso, registrado_por) VALUES (?,?,?,?,?,?,?,?)', [
            $c['id'], $u['id'], 'web', $motivo, $texto ?: null, $pol['porcentaje'], $pol['monto'], $u['id'],
        ]);
        registrar_evento((int)$c['id'], 'solicitud', 'Solicitud de cancelación desde la web: ' . $motivo . '.', (int)$u['id']);
        flash('ok', 'Recibimos tu solicitud para ' . $c['numero'] . '. Un asesor la revisará en máximo 48 horas.');
        redirigir('mis-compras.php');
    }
}
$err = fn(string $k) => isset($errores[$k]) ? ' aria-invalid="true" aria-describedby="' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="' . $k . '-err">' . e($errores[$k] ?? '') . '</span>';
$tramo = $pol['porcentaje'];

$titulo = 'Solicitar cancelación';
$pagina = 'mis-compras';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split>Solicitar cancelación</h1>
    <p>Compra <?= e($c['numero']) ?> · salida el <?= e(fecha($c['fecha_viaje'])) ?>.</p>
  </div>
</header>
<div class="shell">
  <nav class="acct-nav" aria-label="Mi cuenta">
    <a href="<?= url('perfil.php') ?>">Perfil</a>
    <a href="<?= url('mis-compras.php') ?>" aria-current="page">Mis compras</a>
  </nav>
  <div class="split-2">
    <section class="box" aria-labelledby="t-form">
      <h2 id="t-form">¿Por qué deseas cancelar?</h2>
      <p class="muted">Tu compra no se anula de inmediato: un asesor revisa la solicitud, te contacta y confirma el reembolso.</p>
      <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
      <form method="post" class="form" data-validate>
        <?= csrf_field() ?>
        <input type="hidden" name="n" value="<?= e($c['numero']) ?>">
        <fieldset class="field" style="border:0;padding:0;margin:0">
          <legend class="label">Motivo</legend>
          <div class="radio-list">
            <?php foreach (MOTIVOS_CANCELACION as $i => $m): ?>
              <label><input type="radio" name="motivo" value="<?= e($m) ?>" <?= $motivo === $m ? 'checked' : '' ?> required data-msg-req="Elige el motivo de la cancelación."<?= $i === 0 ? $err('motivo') : '' ?>> <?= e($m) ?></label>
            <?php endforeach; ?>
          </div>
          <?= $msg('motivo') ?>
        </fieldset>
        <div class="field">
          <label for="detalle">Cuéntanos más <span class="opt">opcional</span></label>
          <textarea id="detalle" name="detalle" maxlength="1000" placeholder="Por ejemplo, si prefieres cambiar la fecha en lugar de cancelar."<?= $err('detalle') ?>><?= e($texto) ?></textarea>
          <?= $msg('detalle') ?>
        </div>
        <div class="field">
          <label class="check"><input type="checkbox" name="acepto" value="1" required data-msg-req="Confirma que leíste la política de reembolso."<?= $err('acepto') ?>> <span>Leí la política de reembolso y entiendo que, si se aprueba, la compra se anula.</span></label>
          <?= $msg('acepto') ?>
        </div>
        <div class="form-actions">
          <a class="btn-outline" href="<?= url('mis-compras.php') ?>">Volver</a>
          <button class="btn" type="submit">Enviar solicitud</button>
        </div>
      </form>
    </section>

    <aside class="summary" aria-labelledby="t-res">
      <h2 id="t-res">Resumen</h2>
      <?php foreach ($detalle as $d): ?>
        <div class="ln"><span><?= e($d['descripcion']) ?> × <?= (int)$d['cantidad'] ?></span><span><?= dinero($d['total']) ?></span></div>
      <?php endforeach; ?>
      <div class="ln"><span>Total pagado</span><span><?= dinero($c['total']) ?></span></div>
      <div class="ln"><span>Faltan para el viaje</span><span><?= $pol['dias'] ?> <?= $pol['dias'] === 1 ? 'día' : 'días' ?></span></div>
      <h3 style="font-size:13px;text-transform:uppercase;letter-spacing:.07em;margin:22px 0 10px;font-weight:500">Política de reembolso</h3>
      <ul class="policy">
        <li class="<?= $tramo === 100 ? 'on' : '' ?>"><span>15 días o más antes</span><b>100%</b></li>
        <li class="<?= $tramo === 50 ? 'on' : '' ?>"><span>De 7 a 14 días antes</span><b>50%</b></li>
        <li class="<?= $tramo === 0 ? 'on' : '' ?>"><span>Menos de 7 días</span><b>Sin reembolso</b></li>
      </ul>
      <div class="refund"><span>Reembolso estimado</span><b><?= dinero($pol['monto']) ?></b></div>
      <p class="note"><?= $c['estado'] === 'pendiente' ? 'Tu pago aún no se verifica: si se aprueba, la compra se anula sin cobro.' : 'El reembolso se devuelve por el mismo medio de pago en 5 a 10 días hábiles.' ?></p>
    </aside>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
