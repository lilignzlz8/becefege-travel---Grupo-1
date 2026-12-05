<?php
require __DIR__ . '/includes/app.php';

$u = usuario();
$asuntos = ['Información de un paquete', 'Viaje a medida', 'Estado de mi compra', 'Pagos y comprobantes', 'Otro'];
$d = [
    'nombre'   => $u ? trim($u['nombre'] . ' ' . $u['apellido']) : '',
    'email'    => $u['email'] ?? '',
    'telefono' => $u['telefono'] ?? '',
    'asunto'   => isset($_GET['paquete']) ? 'Información de un paquete' : '',
    'mensaje'  => isset($_GET['paquete']) ? 'Hola, quisiera más información sobre el paquete ' . mb_substr((string)$_GET['paquete'], 0, 80) . '.' : '',
];
$errores = [];
$enviado = false;

if (es_post()) {
    csrf_verificar();
    $d = [
        'nombre'   => post('nombre', 120),
        'email'    => mb_strtolower(post('email', 150)),
        'telefono' => preg_replace('/[^\d+]/', '', post('telefono', 20)),
        'asunto'   => post('asunto', 60),
        'mensaje'  => post('mensaje', 2000),
    ];
    // Campo trampa contra bots: debe llegar vacío
    $trampa = post('sitio_web', 100);
    if (mb_strlen($d['nombre']) < 3) {
        $errores['nombre'] = 'Escribe tu nombre.';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $errores['email'] = 'Escribe un correo válido.';
    }
    if ($d['telefono'] !== '' && !preg_match('/^\+?\d{9,15}$/', $d['telefono'])) {
        $errores['telefono'] = 'Escribe un teléfono de 9 a 15 dígitos o déjalo vacío.';
    }
    if (!in_array($d['asunto'], $asuntos, true)) {
        $errores['asunto'] = 'Elige un asunto.';
    }
    if (mb_strlen($d['mensaje']) < 10) {
        $errores['mensaje'] = 'Cuéntanos un poco más (mínimo 10 caracteres).';
    }
    if (!$errores) {
        if ($trampa === '') {
            q('INSERT INTO mensajes_contacto (usuario_id, nombre, email, telefono, asunto, mensaje) VALUES (?,?,?,?,?,?)', [
                $u['id'] ?? null, $d['nombre'], $d['email'], $d['telefono'] ?: null, $d['asunto'], $d['mensaje'],
            ]);
        }
        redirigir('contacto.php?enviado=1');
    }
}
$enviado = isset($_GET['enviado']);
$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';

$titulo = 'Contacto';
$pagina = 'contacto';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split>Hablemos de tu próximo viaje.</h1>
    <p>Escríbenos y un asesor te responderá de lunes a sábado, de 8:00 a 18:00.</p>
  </div>
</header>

<div class="shell">
  <div class="contact">
    <div class="contact-info">
      <div><h3>Oficina</h3><p><?= e(EMPRESA_DIRECCION) ?><br><?= e(EMPRESA_CIUDAD) ?></p></div>
      <div><h3>WhatsApp</h3><p><a href="<?= e(wa_link('Hola Becefegé Travel, quisiera información sobre sus paquetes.')) ?>" target="_blank" rel="noopener"><?= e(WHATSAPP_VISIBLE) ?></a></p></div>
      <div><h3>Correo</h3><p><a href="mailto:<?= e(EMPRESA_EMAIL) ?>"><?= e(EMPRESA_EMAIL) ?></a></p></div>
      <div><h3>Horario</h3><p><?= e(EMPRESA_HORARIO) ?></p></div>
      <div><h3>Empresa</h3><p><?= e(EMPRESA_RAZON) ?><br>RUC <?= e(EMPRESA_RUC) ?></p></div>
    </div>

    <div>
      <?php if ($enviado): ?>
        <div class="alert ok" role="status">Tu mensaje quedó registrado. Si es urgente, escríbenos por WhatsApp.</div>
      <?php endif; ?>
      <form method="post" class="box form" data-validate>
        <?= csrf_field() ?>
        <div><h2>Envíanos un mensaje</h2><p class="muted">Todos los campos son obligatorios salvo el teléfono.</p></div>
        <div class="field" style="position:absolute;left:-9999px" aria-hidden="true">
          <label for="sitio_web">No llenar</label><input id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
        </div>
        <div class="two">
          <div class="field">
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" value="<?= e($d['nombre']) ?>" required minlength="3" maxlength="120" autocomplete="name"<?= $err('nombre') ?>>
            <?= $msg('nombre') ?>
          </div>
          <div class="field">
            <label for="email">Correo</label>
            <input id="email" name="email" type="email" value="<?= e($d['email']) ?>" required maxlength="150" autocomplete="email"<?= $err('email') ?>>
            <?= $msg('email') ?>
          </div>
        </div>
        <div class="two">
          <div class="field">
            <label for="telefono">Teléfono <span class="opt">(opcional)</span></label>
            <input id="telefono" name="telefono" type="tel" value="<?= e($d['telefono']) ?>" pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos." autocomplete="tel"<?= $err('telefono') ?>>
            <?= $msg('telefono') ?>
          </div>
          <div class="field">
            <label for="asunto">Asunto</label>
            <select id="asunto" name="asunto" required data-msg-req="Elige un asunto."<?= $err('asunto') ?>>
              <option value="">Selecciona</option>
              <?php foreach ($asuntos as $a): ?><option<?= $d['asunto'] === $a ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
            </select>
            <?= $msg('asunto') ?>
          </div>
        </div>
        <div class="field">
          <label for="mensaje">Mensaje</label>
          <textarea id="mensaje" name="mensaje" required minlength="10" maxlength="2000"<?= $err('mensaje') ?>><?= e($d['mensaje']) ?></textarea>
          <?= $msg('mensaje') ?>
        </div>
        <button class="btn" type="submit">Enviar mensaje</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
