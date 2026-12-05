<?php
require __DIR__ . '/includes/app.php';

$u = requiere_login();
$items = carrito_items();
if (!$items) {
    flash('info', 'Tu carrito está vacío. Agrega un paquete para comprar.');
    redirigir('carrito.php');
}
$t = totales($items);
$paso = ($_GET['paso'] ?? '') === 'pago' && !empty($_SESSION['checkout']['pasajero']) ? 'pago' : 'pasajero';
$errores = [];

/** Detecta la marca por el prefijo del número. */
function marca_tarjeta(string $n): string
{
    if (preg_match('/^4/', $n)) {
        return 'Visa';
    }
    if (preg_match('/^(5[1-5]|2[2-7])/', $n)) {
        return 'Mastercard';
    }
    return '';
}

/* ---------- Paso 2: datos del pasajero ---------- */
if (es_post() && post('paso') === 'pasajero') {
    csrf_verificar();
    $d = [
        'nombre'    => post('nombre', 120),
        'documento' => strtoupper(preg_replace('/\s+/', '', post('documento', 20))),
        'email'     => post('email', 150),
        'telefono'  => preg_replace('/[^\d+]/', '', post('telefono', 20)),
        'fecha'     => post('fecha', 10),
        'notas'     => post('notas', 500),
    ];
    if (mb_strlen($d['nombre']) < 5 || !preg_match('/^[\p{L} .\'-]+$/u', $d['nombre'])) {
        $errores['nombre'] = 'Escribe nombres y apellidos del pasajero.';
    }
    if (!preg_match('/^(\d{10}|[A-Z0-9]{6,15})$/', $d['documento'])) {
        $errores['documento'] = 'Usa una cédula de 10 dígitos o un pasaporte de 6 a 15 caracteres.';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $errores['email'] = 'Escribe un correo válido.';
    }
    if (!preg_match('/^\+?\d{9,15}$/', $d['telefono'])) {
        $errores['telefono'] = 'Escribe un teléfono de 9 a 15 dígitos.';
    }
    $min = date('Y-m-d', strtotime('+3 days'));
    $max = date('Y-m-d', strtotime('+1 year'));
    $fechaOk = DateTime::createFromFormat('Y-m-d', $d['fecha']);
    if (!$fechaOk || $fechaOk->format('Y-m-d') !== $d['fecha'] || $d['fecha'] < $min || $d['fecha'] > $max) {
        $errores['fecha'] = 'Elige una fecha entre ' . fecha($min) . ' y ' . fecha($max) . '.';
    }
    if (!$errores) {
        $_SESSION['checkout']['pasajero'] = $d;
        redirigir('checkout.php?paso=pago');
    }
    $paso = 'pasajero';
}

/* ---------- Paso 3: pago y registro de la compra ---------- */
if (es_post() && post('paso') === 'pago') {
    csrf_verificar();
    $pas = $_SESSION['checkout']['pasajero'] ?? null;
    if (!$pas) {
        redirigir('checkout.php');
    }
    $metodo = post('metodo', 20);
    $marca = null;
    $ultimos4 = null;
    $referencia = null;
    $banco = null;

    if ($metodo === 'tarjeta') {
        // El número completo y el CVV solo se usan para validar; nunca se guardan.
        $numero = preg_replace('/\D/', '', (string)($_POST['cc_numero'] ?? ''));
        $cvv = preg_replace('/\D/', '', (string)($_POST['cc_cvv'] ?? ''));
        $titular = post('cc_titular', 80);
        $venc = post('cc_venc', 5);
        $marca = marca_tarjeta($numero);
        if (strlen($numero) !== 16 || $marca === '') {
            $errores['cc_numero'] = 'Escribe un número de tarjeta Visa o Mastercard de 16 dígitos.';
        }
        if (mb_strlen($titular) < 4) {
            $errores['cc_titular'] = 'Escribe el nombre como aparece en la tarjeta.';
        }
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $venc, $m)) {
            $errores['cc_venc'] = 'Usa el formato MM/AA.';
        } else {
            $fin = DateTime::createFromFormat('!Y-m-d', '20' . $m[2] . '-' . $m[1] . '-01')->modify('last day of this month');
            if ($fin < new DateTime('today') || $fin > new DateTime('+15 years')) {
                $errores['cc_venc'] = 'La tarjeta está vencida o la fecha no es válida.';
            }
        }
        if (!preg_match('/^\d{3,4}$/', $cvv)) {
            $errores['cc_cvv'] = 'El CVV tiene 3 o 4 dígitos.';
        }
        $ultimos4 = substr($numero, -4);
        unset($numero, $cvv, $_POST['cc_numero'], $_POST['cc_cvv']);
    } elseif ($metodo === 'transferencia' || $metodo === 'deposito') {
        $referencia = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', post('referencia_' . $metodo, 30)));
        $banco = post('banco_' . $metodo, 60);
        if (strlen($referencia) < 4) {
            $errores['referencia_' . $metodo] = 'Escribe el número de comprobante (mínimo 4 caracteres).';
        }
        if ($banco === '') {
            $errores['banco_' . $metodo] = 'Selecciona el banco.';
        }
    } else {
        $errores['metodo'] = 'Elige un método de pago.';
    }

    if (!$errores) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('INSERT INTO compras (usuario_id, subtotal, iva, total, metodo_pago, tarjeta_marca, tarjeta_ultimos4, banco, referencia_pago, estado,
                    pasajero_nombre, pasajero_documento, pasajero_email, pasajero_telefono, fecha_viaje, notas)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $u['id'], $t['subtotal'], $t['iva'], $t['total'], $metodo, $marca, $ultimos4, $banco, $referencia,
                $metodo === 'tarjeta' ? 'pagada' : 'pendiente',
                $pas['nombre'], $pas['documento'], $pas['email'], $pas['telefono'], $pas['fecha'], $pas['notas'] ?: null,
            ]);
            $id = (int)$pdo->lastInsertId();
            $numero = 'BCF-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            q('UPDATE compras SET numero = ? WHERE id = ?', [$numero, $id]);
            foreach ($items as $i) {
                q('INSERT INTO compra_detalle (compra_id, paquete_id, descripcion, cantidad, precio_unitario, total) VALUES (?,?,?,?,?,?)', [
                    $id, $i['id'], $i['nombre'] . ' (' . duracion((int)$i['dias'], (int)$i['noches']) . ')', $i['cantidad'], $i['precio'], $i['total'],
                ]);
            }
            registrar_evento($id, 'creada', $metodo === 'tarjeta'
                ? 'Pago con ' . $marca . ' terminada en ' . $ultimos4 . ' aprobado.'
                : 'Compra registrada. Pago por ' . ($metodo === 'deposito' ? 'depósito' : 'transferencia') . ' pendiente de verificación.', (int)$u['id']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        unset($_SESSION['carrito'], $_SESSION['checkout']);
        redirigir('comprobante.php?n=' . $numero . '&nuevo=1');
    }
    $paso = 'pago';
}

$pas = $_SESSION['checkout']['pasajero'] ?? [
    'nombre' => trim($u['nombre'] . ' ' . $u['apellido']), 'documento' => $u['cedula'] ?? '', 'email' => $u['email'],
    'telefono' => $u['telefono'] ?? '', 'fecha' => '', 'notas' => '',
];
if (es_post() && post('paso') === 'pasajero') {
    $pas = array_merge($pas, array_intersect_key($_POST, $pas));
}
$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';
$metodoSel = post('metodo', 20) ?: 'tarjeta';

$titulo = $paso === 'pago' ? 'Pago' : 'Datos del pasajero';
$pagina = 'carrito';
if ($paso === 'pago') {
    $scripts = ['assets/js/pago.js'];
}
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split><?= $paso === 'pago' ? 'Método de pago' : 'Datos del pasajero' ?></h1>
    <p><?= $paso === 'pago' ? 'Pago simulado con fines académicos. Usa datos ficticios.' : 'Quién viaja y cuándo. Usaremos estos datos en tu comprobante.' ?></p>
  </div>
</header>

<div class="shell">
  <ol class="steps" aria-label="Pasos de la compra">
    <li class="done"><a href="<?= url('carrito.php') ?>">Resumen</a></li>
    <li<?= $paso === 'pasajero' ? ' aria-current="step"' : ' class="done"' ?>><?= $paso === 'pago' ? '<a href="' . url('checkout.php') . '">Pasajero</a>' : 'Pasajero' ?></li>
    <li<?= $paso === 'pago' ? ' aria-current="step"' : '' ?>>Pago</li>
    <li>Confirmación</li>
  </ol>

  <?php if ($errores): ?>
    <div class="alert" role="alert">Revisa los campos marcados antes de continuar.</div>
  <?php endif; ?>

  <div class="split-2">
    <?php if ($paso === 'pasajero'): ?>
      <form method="post" action="<?= url('checkout.php') ?>" class="box form" data-validate>
        <?= csrf_field() ?>
        <input type="hidden" name="paso" value="pasajero">
        <div>
          <h2>Pasajero principal</h2>
          <p class="muted">Si viajan varias personas, indica sus nombres en observaciones.</p>
        </div>
        <div class="field">
          <label for="nombre">Nombres y apellidos</label>
          <input id="nombre" name="nombre" value="<?= e($pas['nombre']) ?>" required minlength="5" maxlength="120" autocomplete="name"<?= $err('nombre') ?>>
          <?= $msg('nombre') ?>
        </div>
        <div class="two">
          <div class="field">
            <label for="documento">Cédula o pasaporte</label>
            <input id="documento" name="documento" value="<?= e($pas['documento']) ?>" required pattern="(\d{10}|[A-Za-z0-9]{6,15})" data-msg="Cédula de 10 dígitos o pasaporte de 6 a 15 caracteres." maxlength="15"<?= $err('documento') ?>>
            <?= $msg('documento') ?>
          </div>
          <div class="field">
            <label for="telefono">Teléfono</label>
            <input id="telefono" name="telefono" type="tel" value="<?= e($pas['telefono']) ?>" required pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos." autocomplete="tel" placeholder="0991234567"<?= $err('telefono') ?>>
            <?= $msg('telefono') ?>
          </div>
        </div>
        <div class="two">
          <div class="field">
            <label for="email">Correo</label>
            <input id="email" name="email" type="email" value="<?= e($pas['email']) ?>" required maxlength="150" autocomplete="email"<?= $err('email') ?>>
            <?= $msg('email') ?>
          </div>
          <div class="field">
            <label for="fecha">Fecha de salida</label>
            <input id="fecha" name="fecha" type="date" value="<?= e($pas['fecha']) ?>" required min="<?= date('Y-m-d', strtotime('+3 days')) ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" data-msg="Elige una fecha desde dentro de 3 días y hasta 1 año."<?= $err('fecha') ?>>
            <?= $msg('fecha') ?>
          </div>
        </div>
        <div class="field">
          <label for="notas">Observaciones <span class="opt">(opcional)</span></label>
          <textarea id="notas" name="notas" maxlength="500" placeholder="Acompañantes, alergias, preferencias de habitación..."><?= e($pas['notas']) ?></textarea>
        </div>
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
          <a class="arrow-link" href="<?= url('carrito.php') ?>"><span>←</span> Volver al resumen</a>
          <button class="btn" type="submit">Continuar al pago</button>
        </div>
      </form>

    <?php else: ?>
      <form method="post" action="<?= url('checkout.php?paso=pago') ?>" class="box" id="form-pago" data-validate autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="paso" value="pago">
        <fieldset class="paytabs">
          <legend class="label">Elige cómo pagar</legend>
          <?php foreach (['tarjeta' => ['Tarjeta', 'Crédito o débito'], 'transferencia' => ['Transferencia', 'Desde tu banca en línea'], 'deposito' => ['Depósito', 'En ventanilla o agente']] as $k => [$n, $d]): ?>
            <div class="paytab">
              <input type="radio" name="metodo" id="m-<?= $k ?>" value="<?= $k ?>"<?= $metodoSel === $k ? ' checked' : '' ?>>
              <label for="m-<?= $k ?>"><b><?= $n ?></b><span><?= $d ?></span></label>
            </div>
          <?php endforeach; ?>
        </fieldset>

        <div class="paypanel" data-panel="tarjeta"<?= $metodoSel !== 'tarjeta' ? ' hidden' : '' ?>>
          <div class="cc-stage" aria-hidden="true">
            <div class="cc" id="cc">
              <div class="cc-face">
                <div class="cc-top"><div class="chip-ic"></div><div class="cc-brand" id="cc-brand"></div></div>
                <div class="cc-num" id="cc-num">•••• •••• •••• ••••</div>
                <div class="cc-row"><div class="nm"><small>Titular</small><span id="cc-nm">NOMBRE APELLIDO</span></div><div><small>Vence</small><span id="cc-ex">MM/AA</span></div></div>
              </div>
              <div class="cc-face cc-back">
                <div class="cc-strip"></div>
                <div class="cc-cvv" id="cc-cv">•••</div>
                <p>Tarjeta ficticia para pruebas. Becefegé Travel no guarda el número completo ni el CVV.</p>
              </div>
            </div>
          </div>
          <div class="form">
            <div class="field">
              <label for="cc_numero">Número de tarjeta <span class="card-brand-tag" id="cc-brand-tag" aria-live="polite"></span></label>
              <input id="cc_numero" name="cc_numero" inputmode="numeric" autocomplete="off" placeholder="0000 0000 0000 0000" maxlength="19" required data-msg-req="Escribe el número de la tarjeta."<?= $err('cc_numero') ?>>
              <?= $msg('cc_numero') ?>
              <span class="hint">Prueba con 4111 1111 1111 1111 (Visa) o 5555 5555 5555 4444 (Mastercard).</span>
            </div>
            <div class="field">
              <label for="cc_titular">Nombre del titular</label>
              <input id="cc_titular" name="cc_titular" autocomplete="off" required minlength="4" maxlength="80" value="<?= e(post('cc_titular', 80)) ?>" placeholder="Como aparece en la tarjeta"<?= $err('cc_titular') ?>>
              <?= $msg('cc_titular') ?>
            </div>
            <div class="two">
              <div class="field">
                <label for="cc_venc">Vencimiento (MM/AA)</label>
                <input id="cc_venc" name="cc_venc" inputmode="numeric" autocomplete="off" placeholder="08/29" maxlength="5" required pattern="(0[1-9]|1[0-2])\/\d{2}" data-msg="Usa el formato MM/AA." value="<?= e(post('cc_venc', 5)) ?>"<?= $err('cc_venc') ?>>
                <?= $msg('cc_venc') ?>
              </div>
              <div class="field">
                <label for="cc_cvv">CVV</label>
                <input id="cc_cvv" name="cc_cvv" type="password" inputmode="numeric" autocomplete="off" placeholder="•••" maxlength="4" required pattern="\d{3,4}" data-msg="El CVV tiene 3 o 4 dígitos."<?= $err('cc_cvv') ?>>
                <?= $msg('cc_cvv') ?>
              </div>
            </div>
          </div>
        </div>

        <?php foreach (['transferencia' => 'Transferencia bancaria', 'deposito' => 'Depósito bancario'] as $k => $n): ?>
        <div class="paypanel" data-panel="<?= $k ?>"<?= $metodoSel !== $k ? ' hidden' : '' ?>>
          <div class="bank">
            <b><?= $n ?> a nombre de <?= e(EMPRESA_RAZON) ?></b><br>
            RUC <?= e(EMPRESA_RUC) ?><br>
            Banco del Pacífico · Cuenta corriente N.º 0000-123456 (ficticia)<br>
            Banco Pichincha · Cuenta corriente N.º 0000-654321 (ficticia)<br>
            Monto a <?= $k === 'deposito' ? 'depositar' : 'transferir' ?>: <b><?= dinero($t['total']) ?></b>
          </div>
          <div class="form">
            <div class="two">
              <div class="field">
                <label for="banco_<?= $k ?>">Banco</label>
                <select id="banco_<?= $k ?>" name="banco_<?= $k ?>" required data-msg-req="Selecciona el banco."<?= $err('banco_' . $k) ?>>
                  <option value="">Selecciona</option>
                  <?php foreach (['Banco del Pacífico', 'Banco Pichincha', 'Banco Guayaquil', 'Produbanco', 'Banco Bolivariano', 'Otro'] as $b): ?>
                    <option<?= post('banco_' . $k, 60) === $b ? ' selected' : '' ?>><?= $b ?></option>
                  <?php endforeach; ?>
                </select>
                <?= $msg('banco_' . $k) ?>
              </div>
              <div class="field">
                <label for="referencia_<?= $k ?>">N.º de comprobante</label>
                <input id="referencia_<?= $k ?>" name="referencia_<?= $k ?>" required minlength="4" maxlength="30" pattern="[A-Za-z0-9-]{4,30}" data-msg="Usa letras, números o guiones (4 a 30)." value="<?= e(post('referencia_' . $k, 30)) ?>" placeholder="Ej. 784512"<?= $err('referencia_' . $k) ?>>
                <?= $msg('referencia_' . $k) ?>
              </div>
            </div>
            <p class="hint muted" style="margin:0;font-size:13px">Tu compra quedará pendiente hasta que verifiquemos el <?= $k === 'deposito' ? 'depósito' : 'pago' ?> (máximo 24 horas hábiles).</p>
          </div>
        </div>
        <?php endforeach; ?>

        <button class="btn btn-block" type="submit" style="margin-top:28px" id="btn-pagar">
          <span class="spin-sm" aria-hidden="true"></span><span data-label>Pagar <?= dinero($t['total']) ?></span>
        </button>
        <p class="secure">
          <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 0 1 8 0v3" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
          Conexión protegida. Solo guardamos la marca y los últimos 4 dígitos.
        </p>
      </form>
    <?php endif; ?>

    <aside class="summary" aria-label="Resumen de la compra">
      <h2>Tu viaje</h2>
      <?php foreach ($items as $i): ?>
        <div class="ln"><span><?= e($i['nombre']) ?> × <?= (int)$i['cantidad'] ?></span><span><?= dinero($i['total']) ?></span></div>
      <?php endforeach; ?>
      <div class="ln"><span>Subtotal</span><span><?= dinero($t['subtotal']) ?></span></div>
      <div class="ln"><span>IVA <?= (int)(IVA * 100) ?>%</span><span><?= dinero($t['iva']) ?></span></div>
      <div class="ln tot"><span>Total</span><span><?= dinero($t['total']) ?></span></div>
      <?php if ($paso === 'pago'): ?>
        <p class="note">Pasajero: <?= e($pas['nombre']) ?> · Salida: <?= e(fecha($pas['fecha'])) ?></p>
      <?php endif; ?>
    </aside>
  </div>
</div>

<div class="processing" id="processing" role="alertdialog" aria-modal="true" aria-labelledby="proc-t" aria-describedby="proc-m">
  <div>
    <div class="spin"></div>
    <h2 id="proc-t">Procesando pago…</h2>
    <p id="proc-m" aria-live="polite">Conectando con el banco emisor</p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
