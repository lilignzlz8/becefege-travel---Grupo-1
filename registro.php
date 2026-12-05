<?php
require __DIR__ . '/includes/app.php';

$volver = volver_seguro($_GET['volver'] ?? $_POST['volver'] ?? null, '');
if (usuario()) {
    redirigir($volver);
}

$d = ['nombre' => '', 'apellido' => '', 'cedula' => '', 'telefono' => '', 'email' => ''];
$errores = [];
if (es_post()) {
    csrf_verificar();
    $d = [
        'nombre'   => post('nombre', 60),
        'apellido' => post('apellido', 60),
        'cedula'   => preg_replace('/\D/', '', post('cedula', 13)),
        'telefono' => preg_replace('/[^\d+]/', '', post('telefono', 20)),
        'email'    => mb_strtolower(post('email', 150)),
    ];
    $clave = (string)($_POST['password'] ?? '');
    $clave2 = (string)($_POST['password2'] ?? '');

    foreach (['nombre' => 'Escribe tu nombre.', 'apellido' => 'Escribe tu apellido.'] as $c => $m) {
        if (mb_strlen($d[$c]) < 2 || !preg_match('/^[\p{L} \'-]+$/u', $d[$c])) {
            $errores[$c] = $m;
        }
    }
    if (!preg_match('/^\d{10}$/', $d['cedula'])) {
        $errores['cedula'] = 'La cédula debe tener 10 dígitos.';
    }
    if (!preg_match('/^\+?\d{9,15}$/', $d['telefono'])) {
        $errores['telefono'] = 'Escribe un teléfono de 9 a 15 dígitos.';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $errores['email'] = 'Escribe un correo válido.';
    } elseif (q('SELECT 1 FROM usuarios WHERE email = ?', [$d['email']])->fetchColumn()) {
        $errores['email'] = 'Ya existe una cuenta con este correo. Inicia sesión.';
    }
    if (strlen($clave) < 8 || !preg_match('/[A-Za-z]/', $clave) || !preg_match('/\d/', $clave)) {
        $errores['password'] = 'Usa al menos 8 caracteres, con letras y números.';
    }
    if ($clave !== $clave2) {
        $errores['password2'] = 'Las contraseñas no coinciden.';
    }
    if (empty($_POST['terminos'])) {
        $errores['terminos'] = 'Debes aceptar los términos para crear la cuenta.';
    }

    if (!$errores) {
        q('INSERT INTO usuarios (nombre, apellido, cedula, telefono, email, password_hash, rol) VALUES (?,?,?,?,?,?,?)', [
            $d['nombre'], $d['apellido'], $d['cedula'], $d['telefono'], $d['email'], password_hash($clave, PASSWORD_DEFAULT), 'cliente',
        ]);
        $u = q('SELECT * FROM usuarios WHERE id = ?', [db()->lastInsertId()])->fetch();
        iniciar_sesion($u);
        flash('ok', 'Bienvenido, ' . $u['nombre'] . '. Tu cuenta está lista.');
        redirigir($volver);
    }
}
$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';

$titulo = 'Crear cuenta';
$pagina = 'login';
$navSolida = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth">
  <div class="auth-art">
    <img src="<?= asset('assets/img/site/auth.jpg') ?>" alt="Luz del sol entrando por las ventanillas de un avión">
    <div>
      <h2>Viaja con todo resuelto.</h2>
      <p>Con tu cuenta compras en línea, guardas tus comprobantes y ves el historial de tus viajes.</p>
    </div>
  </div>
  <div class="auth-form">
    <div class="in">
      <h1>Crear cuenta</h1>
      <p class="lead">¿Ya tienes una? <a class="link" href="<?= url('login.php' . ($volver !== url('') ? '?volver=' . rawurlencode($volver) : '')) ?>">Ingresa aquí</a>.</p>
      <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
      <form method="post" class="form" data-validate>
        <?= csrf_field() ?>
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <div class="two">
          <div class="field">
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" value="<?= e($d['nombre']) ?>" required minlength="2" maxlength="60" autocomplete="given-name"<?= $err('nombre') ?>>
            <?= $msg('nombre') ?>
          </div>
          <div class="field">
            <label for="apellido">Apellido</label>
            <input id="apellido" name="apellido" value="<?= e($d['apellido']) ?>" required minlength="2" maxlength="60" autocomplete="family-name"<?= $err('apellido') ?>>
            <?= $msg('apellido') ?>
          </div>
        </div>
        <div class="two">
          <div class="field">
            <label for="cedula">Cédula</label>
            <input id="cedula" name="cedula" value="<?= e($d['cedula']) ?>" required inputmode="numeric" pattern="\d{10}" maxlength="10" data-msg="La cédula debe tener 10 dígitos."<?= $err('cedula') ?>>
            <?= $msg('cedula') ?>
          </div>
          <div class="field">
            <label for="telefono">Celular</label>
            <input id="telefono" name="telefono" type="tel" value="<?= e($d['telefono']) ?>" required pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos." autocomplete="tel" placeholder="0991234567"<?= $err('telefono') ?>>
            <?= $msg('telefono') ?>
          </div>
        </div>
        <div class="field">
          <label for="email">Correo</label>
          <input id="email" name="email" type="email" value="<?= e($d['email']) ?>" required maxlength="150" autocomplete="email"<?= $err('email') ?>>
          <?= $msg('email') ?>
        </div>
        <div class="field">
          <label for="password">Contraseña</label>
          <div class="pass-wrap">
            <input id="password" name="password" type="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" data-msg="Usa al menos 8 caracteres, con letras y números." autocomplete="new-password"<?= $err('password') ?>>
            <button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button>
          </div>
          <?= $msg('password') ?>
          <span class="hint">Mínimo 8 caracteres, con letras y números.</span>
        </div>
        <div class="field">
          <label for="password2">Repite la contraseña</label>
          <input id="password2" name="password2" type="password" required autocomplete="new-password"<?= $err('password2') ?>>
          <?= $msg('password2') ?>
        </div>
        <div class="field">
          <label class="check"><input type="checkbox" id="terminos" name="terminos" value="1" required data-msg-req="Debes aceptar los términos."<?= $err('terminos') ?>> <span>Acepto los términos de uso y entiendo que es un proyecto académico con pagos simulados.</span></label>
          <?= $msg('terminos') ?>
        </div>
        <button class="btn btn-block" type="submit">Crear cuenta</button>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
