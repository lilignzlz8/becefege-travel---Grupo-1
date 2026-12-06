<?php
require __DIR__ . '/includes/app.php';

$u = requiere_login();
$numero = (string)($_GET['n'] ?? '');
$c = q('SELECT c.*, u.nombre AS u_nombre, u.apellido AS u_apellido, u.email AS u_email, u.cedula AS u_cedula, u.telefono AS u_telefono
        FROM compras c JOIN usuarios u ON u.id = c.usuario_id WHERE c.numero = ?', [$numero])->fetch();

// Solo el dueño de la compra o el personal autorizado pueden verla
if (!$c || ((int)$c['usuario_id'] !== (int)$u['id'] && !puede('compras'))) {
    http_response_code(404);
    $titulo = 'Comprobante no encontrado';
    require __DIR__ . '/includes/header.php';
    echo '<header class="page-head"><div class="in"><h1>Comprobante no encontrado.</h1></div></header><div class="shell narrow"><div class="empty"><h2>No pudimos mostrarlo</h2><p>El comprobante no existe o no pertenece a tu cuenta.</p><a class="btn" href="' . url('mis-compras.php') . '">Ir a mis compras</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
$detalle = q('SELECT * FROM compra_detalle WHERE compra_id = ? ORDER BY id', [$c['id']])->fetchAll();
$nuevo = isset($_GET['nuevo']) && (int)$c['usuario_id'] === (int)$u['id'];
$desdePanel = es_staff($u) && (int)$c['usuario_id'] !== (int)$u['id'];

$titulo = 'Comprobante ' . $c['numero'];
$navSolida = true;
require __DIR__ . '/includes/header.php';
?>
<div class="shell" style="padding-top:130px">
  <?php if ($nuevo): ?>
    <div class="success">
      <div class="ok-ic" aria-hidden="true">✓</div>
      <h2><?= $c['estado'] === 'pagada' ? 'Pago simulado aprobado.' : 'Compra registrada.' ?></h2>
      <p><?= $c['estado'] === 'pagada'
          ? 'Gracias por viajar con nosotros. Este es tu comprobante; también lo encuentras en Mis compras.'
          : 'Verificaremos tu ' . ($c['metodo_pago'] === 'deposito' ? 'depósito' : 'transferencia') . ' en un máximo de 24 horas hábiles. Te avisaremos por correo.' ?></p>
    </div>
    <ol class="steps no-print" aria-label="Pasos de la compra" style="max-width:860px;margin-inline:auto">
      <li class="done">Resumen</li><li class="done">Pasajero</li><li class="done">Pago</li><li aria-current="step">Confirmación</li>
    </ol>
  <?php endif; ?>

  <div class="receipt-tools" style="max-width:860px;margin-inline:auto">
    <a class="arrow-link" href="<?= $desdePanel ? url('admin/compra.php?id=' . $c['id']) : url('mis-compras.php') ?>"><span>←</span> <?= $desdePanel ? 'Volver al panel' : 'Mis compras' ?></a>
    <div class="group">
      <a class="btn-outline btn-sm" href="<?= e(wa_link('Hola Becefegé Travel, tengo una consulta sobre mi compra ' . $c['numero'] . '.')) ?>" target="_blank" rel="noopener">Consultar por WhatsApp</a>
      <button class="btn btn-sm" type="button" data-print>Imprimir o guardar como PDF</button>
    </div>
  </div>

  <article class="receipt" aria-label="Comprobante de compra <?= e($c['numero']) ?>">
    <header class="rc-head">
      <div class="rc-logo">
        <div class="mark" aria-hidden="true">BCF</div>
        <div>
          <b><?= e(EMPRESA_NOMBRE) ?></b>
          <span><?= e(EMPRESA_RAZON) ?> · RUC <?= e(EMPRESA_RUC) ?></span>
          <span><?= e(EMPRESA_DIRECCION) ?>, <?= e(EMPRESA_CIUDAD) ?></span>
          <span><?= e(EMPRESA_EMAIL) ?> · WhatsApp <?= e(WHATSAPP_VISIBLE) ?></span>
        </div>
      </div>
      <div class="rc-num">
        <small>Comprobante de compra</small>
        <strong>N.º <?= e($c['numero']) ?></strong>
        <span class="badge <?= e($c['estado']) ?>"><?= e(estado_compra($c['estado'])) ?></span>
      </div>
    </header>

    <div class="rc-grid">
      <div>
        <h4>Cliente</h4>
        <p><?= e($c['u_nombre'] . ' ' . $c['u_apellido']) ?><br>
          <?php if ($c['u_cedula']): ?>C.I. <?= e($c['u_cedula']) ?><br><?php endif; ?>
          <?= e($c['u_email']) ?><?php if ($c['u_telefono']): ?><br>Tel. <?= e($c['u_telefono']) ?><?php endif; ?></p>
      </div>
      <div>
        <h4>Datos de la compra</h4>
        <p>Fecha de emisión: <?= e(fecha($c['creado_en'], true)) ?><br>
          Método de pago: <?= e(metodo_pago($c)) ?><?php if ($c['banco']): ?><br>Banco: <?= e($c['banco']) ?><?php endif; ?></p>
      </div>
      <div>
        <h4>Pasajero principal</h4>
        <p><?= e($c['pasajero_nombre']) ?><br>Documento: <?= e($c['pasajero_documento']) ?><br><?= e($c['pasajero_email']) ?> · <?= e($c['pasajero_telefono']) ?></p>
      </div>
      <div>
        <h4>Viaje</h4>
        <p>Fecha de salida: <?= e(fecha($c['fecha_viaje'])) ?><br>Salida desde Guayaquil<?php if ($c['notas']): ?><br>Notas: <?= e($c['notas']) ?><?php endif; ?></p>
      </div>
    </div>

    <table class="rc-table">
      <thead><tr><th>Descripción</th><th class="n">Cant.</th><th class="n">P. unitario</th><th class="n">Total</th></tr></thead>
      <tbody>
        <?php foreach ($detalle as $d): ?>
          <tr><td><?= e($d['descripcion']) ?></td><td class="n"><?= (int)$d['cantidad'] ?></td><td class="n"><?= dinero($d['precio_unitario']) ?></td><td class="n"><?= dinero($d['total']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="rc-totals">
      <div class="ln"><span>Subtotal</span><span><?= dinero($c['subtotal']) ?></span></div>
      <div class="ln"><span>IVA <?= (int)round((float)$c['iva'] / max(0.01, (float)$c['subtotal']) * 100) ?>%</span><span><?= dinero($c['iva']) ?></span></div>
      <div class="ln tot"><span>Total</span><span><?= dinero($c['total']) ?> USD</span></div>
    </div>

    <footer class="rc-foot">
      <span>Documento sin validez tributaria. Proyecto académico: empresa, datos y pagos ficticios.</span>
      <span>Atención: <?= e(EMPRESA_HORARIO) ?></span>
    </footer>
  </article>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
