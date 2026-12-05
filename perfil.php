<?php
require __DIR__ . '/includes/app.php';

$u = requiere_login();
if (es_staff($u)) {
    redirigir('admin/perfil.php');
}

$modo = $_GET['editar'] ?? '';
$modo = in_array($modo, ['datos', 'clave'], true) ? $modo : '';
$errores = [];
$d = [
    'nombre' => $u['nombre'], 'apellido' => $u['apellido'], 'cedula' => (string)$u['cedula'], 'telefono' => (string)$u['telefono'],
    'email' => $u['email'], 'direccion' => (string)$u['direccion'], 'ciudad' => (string)$u['ciudad'], 'fecha_nacimiento' => (string)$u['fecha_nacimiento'],
];

if (es_post()) {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'datos') {
        $modo = 'datos';
        $d = [
            'nombre' => post('nombre', 60), 'apellido' => post('apellido', 60), 'cedula' => post('cedula', 13), 'telefono' => post('telefono', 20),
            'email' => post('email', 150), 'direccion' => post('direccion', 200), 'ciudad' => post('ciudad', 80), 'fecha_nacimiento' => post('fecha_nacimiento', 10),
        ];
        $errores = validar_persona($d, (int)$u['id']);
        if ($d['ciudad'] !== '' && !preg_match('/^[\p{L} .\'-]{2,80}$/u', $d['ciudad'])) {
            $errores['ciudad'] = 'Escribe una ciudad válida.';
        }
        // Cambiar el correo cambia el usuario de acceso: se pide la contraseña actual
        $cambiaCorreo = $d['email'] !== $u['email'];
        if ($cambiaCorreo && !password_verify((string)($_POST['clave_actual'] ?? ''), $u['password_hash'])) {
            $errores['clave_actual'] = 'Para cambiar el correo escribe tu contraseña actual.';
        }
        if (!$errores) {
            q('UPDATE usuarios SET nombre = ?, apellido = ?, cedula = ?, telefono = ?, email = ?, direccion = ?, ciudad = ?, fecha_nacimiento = ? WHERE id = ?', [
                $d['nombre'], $d['apellido'], $d['cedula'], $d['telefono'], $d['email'],
                $d['direccion'] ?: null, $d['ciudad'] ?: null, $d['fecha_nacimiento'] ?: null, $u['id'],
            ]);
            flash('ok', $cambiaCorreo ? 'Datos actualizados. Desde ahora ingresas con ' . $d['email'] . '.' : 'Tus datos se actualizaron.');
            redirigir('perfil.php');
        }
    } elseif ($accion === 'clave') {
        $modo = 'clave';
        $actual = (string)($_POST['clave_actual'] ?? '');
        $nueva = (string)($_POST['clave_nueva'] ?? '');
        if (!password_verify($actual, $u['password_hash'])) {
            $errores['clave_actual'] = 'La contraseña actual no es correcta.';
        }
        if (!clave_valida($nueva)) {
            $errores['clave_nueva'] = 'Usa al menos 8 caracteres, con letras y números.';
        } elseif ($nueva === $actual) {
            $errores['clave_nueva'] = 'La nueva contraseña debe ser distinta a la actual.';
        }
        if ($nueva !== (string)($_POST['clave_nueva2'] ?? '')) {
            $errores['clave_nueva2'] = 'Las contraseñas no coinciden.';
        }
        if (!$errores) {
            q('UPDATE usuarios SET password_hash = ? WHERE id = ?', [password_hash($nueva, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            flash('ok', 'Tu contraseña se cambió correctamente.');
            redirigir('perfil.php');
        }
    }
}

$resumen = q("SELECT COUNT(*) compras,
                     COALESCE(SUM(CASE WHEN estado <> 'anulada' THEN total END), 0) invertido,
                     COUNT(DISTINCT CASE WHEN estado <> 'anulada' THEN id END) activas
              FROM compras WHERE usuario_id = ?", [$u['id']])->fetch();
$viajeros = (int)q("SELECT COALESCE(SUM(d.cantidad),0) FROM compra_detalle d JOIN compras c ON c.id = d.compra_id WHERE c.usuario_id = ? AND c.estado <> 'anulada'", [$u['id']])->fetchColumn();
$proximo = q("SELECT c.numero, c.fecha_viaje, c.estado, (SELECT d.descripcion FROM compra_detalle d WHERE d.compra_id = c.id ORDER BY d.id LIMIT 1) paquete,
                     (SELECT p.imagen FROM compra_detalle d JOIN paquetes p ON p.id = d.paquete_id WHERE d.compra_id = c.id ORDER BY d.id LIMIT 1) imagen
              FROM compras c WHERE c.usuario_id = ? AND c.estado <> 'anulada' AND c.fecha_viaje >= CURDATE()
              ORDER BY c.fecha_viaje LIMIT 1", [$u['id']])->fetch();
$solicitudes = (int)q("SELECT COUNT(*) FROM solicitudes_cancelacion WHERE usuario_id = ? AND estado = 'pendiente'", [$u['id']])->fetchColumn();

$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';
$iniciales = mb_strtoupper(mb_substr($u['nombre'], 0, 1) . mb_substr($u['apellido'], 0, 1));
$falta = fn(?string $v) => $v !== null && $v !== '' ? e($v) : '<span class="muted">Sin registrar</span>';
$diasViaje = $proximo ? (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable($proximo['fecha_viaje']))->format('%a') : 0;

$titulo = 'Mi cuenta';
$pagina = 'cuenta';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split>Mi cuenta</h1>
    <p>Tus datos, tu seguridad y tus viajes en un solo lugar.</p>
  </div>
</header>
<div class="shell">
  <nav class="acct-nav" aria-label="Mi cuenta">
    <a href="<?= url('perfil.php') ?>" aria-current="page">Perfil</a>
    <a href="<?= url('mis-compras.php') ?>">Mis compras<?php if ($solicitudes): ?> <small>· <?= $solicitudes ?> en revisión</small><?php endif; ?></a>
  </nav>

  <div class="acct">
    <aside class="acct-side">
      <div class="profile-card">
        <span class="avatar" aria-hidden="true"><?= e($iniciales) ?></span>
        <h2><?= e($u['nombre'] . ' ' . $u['apellido']) ?></h2>
        <p><?= e($u['email']) ?></p>
        <small>Cliente desde <?= e(fecha($u['creado_en'])) ?></small>
        <dl class="profile-stats">
          <div><dt>Compras</dt><dd><?= (int)$resumen['compras'] ?></dd></div>
          <div><dt>Viajeros</dt><dd><?= $viajeros ?></dd></div>
          <div><dt>Invertido</dt><dd><?= dinero($resumen['invertido'], false) ?></dd></div>
        </dl>
      </div>
      <?php if ($proximo): ?>
        <a class="next-trip" href="<?= url('comprobante.php?n=' . rawurlencode($proximo['numero'])) ?>">
          <?php if ($proximo['imagen']): ?><img src="<?= e(img_sm($proximo['imagen'])) ?>" alt="" loading="lazy"><?php endif; ?>
          <span>
            <small>Próximo viaje · <?= $diasViaje === 0 ? 'sale hoy' : 'en ' . $diasViaje . ($diasViaje === 1 ? ' día' : ' días') ?></small>
            <b><?= e(preg_replace('/\s*\(.*\)$/', '', (string)$proximo['paquete'])) ?></b>
            <em><?= e(fecha($proximo['fecha_viaje'])) ?> · <?= e($proximo['numero']) ?></em>
          </span>
        </a>
      <?php else: ?>
        <div class="next-trip empty-trip">
          <span><small>Próximo viaje</small><b>Aún no tienes un viaje programado.</b><a class="link" href="<?= url('catalogo.php') ?>">Explorar paquetes</a></span>
        </div>
      <?php endif; ?>
    </aside>

    <div class="acct-main">
      <?php if ($modo === 'datos'): ?>
        <section class="box" aria-labelledby="t-edit">
          <h2 id="t-edit">Editar mis datos</h2>
          <p class="muted">Estos datos se usan para prellenar tus compras y para contactarte sobre tus viajes.</p>
          <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
          <form method="post" class="form" data-validate>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="datos">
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
                <label for="fecha_nacimiento">Fecha de nacimiento <span class="opt">opcional</span></label>
                <input id="fecha_nacimiento" name="fecha_nacimiento" type="date" value="<?= e($d['fecha_nacimiento']) ?>" max="<?= date('Y-m-d', strtotime('-16 years')) ?>" autocomplete="bday"<?= $err('fecha_nacimiento') ?>>
                <?= $msg('fecha_nacimiento') ?>
              </div>
            </div>
            <div class="two">
              <div class="field">
                <label for="telefono">Celular</label>
                <input id="telefono" name="telefono" type="tel" value="<?= e($d['telefono']) ?>" required pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos." autocomplete="tel"<?= $err('telefono') ?>>
                <?= $msg('telefono') ?>
              </div>
              <div class="field">
                <label for="ciudad">Ciudad <span class="opt">opcional</span></label>
                <input id="ciudad" name="ciudad" value="<?= e($d['ciudad']) ?>" maxlength="80" autocomplete="address-level2"<?= $err('ciudad') ?>>
                <?= $msg('ciudad') ?>
              </div>
            </div>
            <div class="field">
              <label for="direccion">Dirección <span class="opt">opcional</span></label>
              <input id="direccion" name="direccion" value="<?= e($d['direccion']) ?>" maxlength="200" autocomplete="street-address">
            </div>
            <div class="field">
              <label for="email">Correo (es tu usuario para ingresar)</label>
              <input id="email" name="email" type="email" value="<?= e($d['email']) ?>" required maxlength="150" autocomplete="email" data-original="<?= e($u['email']) ?>"<?= $err('email') ?>>
              <?= $msg('email') ?>
            </div>
            <div class="field" data-si-cambia-correo>
              <label for="clave_actual">Contraseña actual <span class="opt">solo si cambias el correo</span></label>
              <div class="pass-wrap">
                <input id="clave_actual" name="clave_actual" type="password" autocomplete="current-password"<?= $err('clave_actual') ?>>
                <button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button>
              </div>
              <?= $msg('clave_actual') ?>
            </div>
            <div class="form-actions">
              <a class="btn-outline" href="<?= url('perfil.php') ?>">Cancelar</a>
              <button class="btn" type="submit">Guardar cambios</button>
            </div>
          </form>
        </section>

      <?php elseif ($modo === 'clave'): ?>
        <section class="box" aria-labelledby="t-clave">
          <h2 id="t-clave">Cambiar contraseña</h2>
          <p class="muted">Por seguridad, primero confirma tu contraseña actual.</p>
          <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
          <form method="post" class="form" data-validate>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="clave">
            <input type="email" name="usuario" value="<?= e($u['email']) ?>" autocomplete="username" hidden>
            <div class="field">
              <label for="clave_actual">Contraseña actual</label>
              <div class="pass-wrap">
                <input id="clave_actual" name="clave_actual" type="password" required autocomplete="current-password"<?= $err('clave_actual') ?>>
                <button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button>
              </div>
              <?= $msg('clave_actual') ?>
            </div>
            <div class="field">
              <label for="clave_nueva">Nueva contraseña</label>
              <div class="pass-wrap">
                <input id="clave_nueva" name="clave_nueva" type="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" data-msg="Usa al menos 8 caracteres, con letras y números." autocomplete="new-password"<?= $err('clave_nueva') ?>>
                <button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button>
              </div>
              <?= $msg('clave_nueva') ?>
              <span class="hint">Mínimo 8 caracteres, con letras y números.</span>
            </div>
            <div class="field">
              <label for="clave_nueva2">Repite la nueva contraseña</label>
              <input id="clave_nueva2" name="clave_nueva2" type="password" required autocomplete="new-password" data-igual="clave_nueva" data-msg="Las contraseñas no coinciden."<?= $err('clave_nueva2') ?>>
              <?= $msg('clave_nueva2') ?>
            </div>
            <div class="form-actions">
              <a class="btn-outline" href="<?= url('perfil.php') ?>">Cancelar</a>
              <button class="btn" type="submit">Cambiar contraseña</button>
            </div>
          </form>
        </section>

      <?php else: ?>
        <section class="box" aria-labelledby="t-datos">
          <div class="box-h">
            <h2 id="t-datos">Datos personales</h2>
            <a class="btn-outline btn-sm" href="<?= url('perfil.php?editar=datos') ?>">Actualizar datos</a>
          </div>
          <dl class="data-list">
            <div><dt>Nombre completo</dt><dd><?= e($u['nombre'] . ' ' . $u['apellido']) ?></dd></div>
            <div><dt>Cédula</dt><dd><?= $falta($u['cedula']) ?></dd></div>
            <div><dt>Correo</dt><dd><?= e($u['email']) ?></dd></div>
            <div><dt>Celular</dt><dd><?= $falta($u['telefono']) ?></dd></div>
            <div><dt>Fecha de nacimiento</dt><dd><?= $u['fecha_nacimiento'] ? e(fecha($u['fecha_nacimiento'])) : $falta(null) ?></dd></div>
            <div><dt>Ciudad</dt><dd><?= $falta($u['ciudad']) ?></dd></div>
            <div class="wide"><dt>Dirección</dt><dd><?= $falta($u['direccion']) ?></dd></div>
          </dl>
        </section>

        <section class="box" aria-labelledby="t-seg">
          <div class="box-h">
            <h2 id="t-seg">Seguridad</h2>
            <a class="btn-outline btn-sm" href="<?= url('perfil.php?editar=clave') ?>">Cambiar contraseña</a>
          </div>
          <dl class="data-list">
            <div><dt>Usuario</dt><dd><?= e($u['email']) ?></dd></div>
            <div><dt>Contraseña</dt><dd aria-label="Oculta">••••••••</dd></div>
            <div><dt>Último ingreso</dt><dd><?= $u['ultimo_acceso'] ? e(fecha($u['ultimo_acceso'], true)) : 'Hoy' ?></dd></div>
            <div><dt>Cuenta creada</dt><dd><?= e(fecha($u['creado_en'])) ?></dd></div>
          </dl>
        </section>

        <section class="box help-box">
          <div>
            <h2>¿Necesitas cancelar o cambiar un viaje?</h2>
            <p class="muted">Desde <a class="link" href="<?= url('mis-compras.php') ?>">Mis compras</a> puedes enviar la solicitud de cancelación, o escríbenos por WhatsApp al <?= e(WHATSAPP_VISIBLE) ?>.</p>
          </div>
          <a class="btn" href="<?= url('mis-compras.php') ?>">Ver mis compras</a>
        </section>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
