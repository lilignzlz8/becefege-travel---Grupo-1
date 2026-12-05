<?php
require __DIR__ . '/includes/app.php';

$volver = volver_seguro($_GET['volver'] ?? $_POST['volver'] ?? null, '');
if (usuario()) {
    redirigir(es_staff() ? url('admin/') : $volver);
}

$error = '';
$email = '';
if (es_post()) {
    csrf_verificar();
    $email = mb_strtolower(post('email', 150));
    $clave = (string)($_POST['password'] ?? '');

    // Freno simple contra fuerza bruta: 5 intentos fallidos bloquean 60 segundos
    if (($_SESSION['bloqueo'] ?? 0) > time()) {
        $error = 'Demasiados intentos. Espera ' . ($_SESSION['bloqueo'] - time()) . ' segundos e intenta de nuevo.';
    } else {
        $u = q('SELECT * FROM usuarios WHERE email = ?', [$email])->fetch();
        if ($u && password_verify($clave, $u['password_hash'])) {
            if (!$u['activo']) {
                $error = 'Tu cuenta está desactivada. Comunícate con el administrador.';
            } else {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    q('UPDATE usuarios SET password_hash = ? WHERE id = ?', [password_hash($clave, PASSWORD_DEFAULT), $u['id']]);
                }
                iniciar_sesion($u);
                flash('ok', 'Hola, ' . $u['nombre'] . '. Iniciaste sesión.');
                $destino = es_staff($u) && $volver === url('') ? url('admin/') : $volver;
                redirigir($destino);
            }
        } else {
            $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
            if ($_SESSION['intentos'] >= 5) {
                $_SESSION['bloqueo'] = time() + 60;
                $_SESSION['intentos'] = 0;
            }
            $error = 'El correo o la contraseña no son correctos.';
        }
    }
}

$titulo = 'Ingresar';
$pagina = 'login';
$navSolida = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth">
  <div class="auth-art">
    <img src="<?= asset('assets/img/site/auth.jpg') ?>" alt="Luz del sol entrando por las ventanillas de un avión">
    <div>
      <h2>Tu próximo viaje empieza aquí.</h2>
      <p>Ingresa para pagar en línea, descargar tus comprobantes y revisar tus compras.</p>
    </div>
  </div>
  <div class="auth-form">
    <div class="in">
      <h1>Ingresar</h1>
      <p class="lead">¿Primera vez? <a class="link" href="<?= url('registro.php' . ($volver !== url('') ? '?volver=' . rawurlencode($volver) : '')) ?>">Crea tu cuenta</a> en un minuto.</p>
      <?php if ($error): ?><div class="alert" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form" data-validate>
        <?= csrf_field() ?>
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <div class="field">
          <label for="email">Correo</label>
          <input id="email" name="email" type="email" value="<?= e($email) ?>" required autocomplete="username" autofocus>
        </div>
        <div class="field">
          <label for="password">Contraseña</label>
          <div class="pass-wrap">
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button>
          </div>
        </div>
        <button class="btn btn-block" type="submit">Ingresar</button>
      </form>
      <div class="demo">
        <b>Cuentas de prueba</b> (proyecto académico)<br>
        Cliente: cliente@becefege.test · Cliente123<br>
        Administrador: admin@becefege.test · Admin123*
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
