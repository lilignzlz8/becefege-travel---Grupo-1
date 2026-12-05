<?php
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/rrhh.php';
$yo = requiere_permiso('perfil');

$modo = in_array($_GET['editar'] ?? '', ['datos', 'clave'], true) ? $_GET['editar'] : '';
$errores = [];
$d = [
    'nombre' => $yo['nombre'], 'apellido' => $yo['apellido'], 'cedula' => (string)$yo['cedula'], 'telefono' => (string)$yo['telefono'],
    'email' => $yo['email'], 'direccion' => (string)$yo['direccion'], 'ciudad' => (string)$yo['ciudad'], 'fecha_nacimiento' => (string)$yo['fecha_nacimiento'],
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
        $errores = validar_persona($d, (int)$yo['id']);
        $cambiaCorreo = $d['email'] !== $yo['email'];
        if ($cambiaCorreo && !password_verify((string)($_POST['clave_actual'] ?? ''), $yo['password_hash'])) {
            $errores['clave_actual'] = 'Para cambiar tu usuario escribe tu contraseña actual.';
        }
        if (!$errores) {
            q('UPDATE usuarios SET nombre = ?, apellido = ?, cedula = ?, telefono = ?, email = ?, direccion = ?, ciudad = ?, fecha_nacimiento = ? WHERE id = ?', [
                $d['nombre'], $d['apellido'], $d['cedula'], $d['telefono'], $d['email'], $d['direccion'] ?: null, $d['ciudad'] ?: null, $d['fecha_nacimiento'] ?: null, $yo['id'],
            ]);
            flash('ok', 'Tus datos se actualizaron.');
            redirigir('admin/perfil.php');
        }
    } elseif ($accion === 'clave') {
        $modo = 'clave';
        $actual = (string)($_POST['clave_actual'] ?? '');
        $nueva = (string)($_POST['clave_nueva'] ?? '');
        if (!password_verify($actual, $yo['password_hash'])) {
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
            q('UPDATE usuarios SET password_hash = ? WHERE id = ?', [password_hash($nueva, PASSWORD_DEFAULT), $yo['id']]);
            session_regenerate_id(true);
            flash('ok', 'Tu contraseña se cambió. Si usabas una clave temporal, ya no sirve.');
            redirigir('admin/perfil.php');
        }
    }
}

$area = $yo['area_id'] ? q('SELECT nombre FROM areas WHERE id = ?', [$yo['area_id']])->fetchColumn() : null;
$miHorario = q('SELECT h.dia_semana, t.nombre, t.hora_inicio, t.hora_fin FROM horarios h JOIN turnos t ON t.id = h.turno_id WHERE h.usuario_id = ? ORDER BY h.dia_semana', [$yo['id']])->fetchAll();
$miHorario = array_column($miHorario, null, 'dia_semana');
$horasSemana = array_sum(array_map(fn($h) => (strtotime('2000-01-01 ' . $h['hora_fin']) - strtotime('2000-01-01 ' . $h['hora_inicio'])) / 3600, $miHorario));
$res = q("SELECT SUM(estado IN ('presente','tarde')) asis, SUM(estado = 'tarde') tarde, SUM(estado = 'ausente') faltas, SUM(estado IN ('permiso','vacaciones')) permisos
          FROM asistencias WHERE usuario_id = ? AND fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", [$yo['id']])->fetch();
$ultimas = q('SELECT s.*, t.hora_inicio FROM asistencias s LEFT JOIN turnos t ON t.id = s.turno_id WHERE s.usuario_id = ? AND s.fecha <= CURDATE() ORDER BY s.fecha DESC LIMIT 10', [$yo['id']])->fetchAll();
$proximas = q("SELECT * FROM asistencias WHERE usuario_id = ? AND fecha > CURDATE() ORDER BY fecha LIMIT 5", [$yo['id']])->fetchAll();

$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';
$nada = '<span class="muted">Sin registrar</span>';
$rolTxt = ['administrador' => 'Administrador', 'vendedor' => 'Vendedor', 'soporte' => 'Soporte'][$yo['rol']] ?? $yo['rol'];
$hoyN = (int)date('N');
$volverMarcaje = url('admin/perfil.php');

$titulo = 'Mi perfil';
$seccion = 'perfil';
require __DIR__ . '/_header.php';
?>
<?php require __DIR__ . '/_marcaje.php'; ?>

<div class="cols">
  <?php if ($modo === 'datos'): ?>
    <section class="panel" aria-labelledby="t-ed">
      <h2 class="panel-h" id="t-ed">Editar mis datos <a class="link" href="<?= url('admin/perfil.php') ?>">Cancelar</a></h2>
      <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
      <form method="post" class="form" data-validate>
        <?= csrf_field() ?><input type="hidden" name="accion" value="datos">
        <div class="two">
          <div class="field"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="<?= e($d['nombre']) ?>" required minlength="2" maxlength="60"<?= $err('nombre') ?>><?= $msg('nombre') ?></div>
          <div class="field"><label for="apellido">Apellido</label><input id="apellido" name="apellido" value="<?= e($d['apellido']) ?>" required minlength="2" maxlength="60"<?= $err('apellido') ?>><?= $msg('apellido') ?></div>
        </div>
        <div class="two">
          <div class="field"><label for="cedula">Cédula</label><input id="cedula" name="cedula" value="<?= e($d['cedula']) ?>" required inputmode="numeric" pattern="\d{10}" maxlength="10" data-msg="La cédula debe tener 10 dígitos."<?= $err('cedula') ?>><?= $msg('cedula') ?></div>
          <div class="field"><label for="telefono">Celular</label><input id="telefono" name="telefono" type="tel" value="<?= e($d['telefono']) ?>" required pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos."<?= $err('telefono') ?>><?= $msg('telefono') ?></div>
        </div>
        <div class="two">
          <div class="field"><label for="fecha_nacimiento">Nacimiento <span class="opt">opcional</span></label><input id="fecha_nacimiento" name="fecha_nacimiento" type="date" value="<?= e($d['fecha_nacimiento']) ?>" max="<?= date('Y-m-d', strtotime('-16 years')) ?>"<?= $err('fecha_nacimiento') ?>><?= $msg('fecha_nacimiento') ?></div>
          <div class="field"><label for="ciudad">Ciudad <span class="opt">opcional</span></label><input id="ciudad" name="ciudad" value="<?= e($d['ciudad']) ?>" maxlength="80"></div>
        </div>
        <div class="field"><label for="direccion">Dirección <span class="opt">opcional</span></label><input id="direccion" name="direccion" value="<?= e($d['direccion']) ?>" maxlength="200"></div>
        <div class="field"><label for="email">Usuario (correo)</label><input id="email" name="email" type="email" value="<?= e($d['email']) ?>" required maxlength="150" data-original="<?= e($yo['email']) ?>"<?= $err('email') ?>><?= $msg('email') ?></div>
        <div class="field" data-si-cambia-correo>
          <label for="clave_actual">Contraseña actual <span class="opt">solo si cambias el correo</span></label>
          <div class="pass-wrap"><input id="clave_actual" name="clave_actual" type="password" autocomplete="current-password"<?= $err('clave_actual') ?>><button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button></div>
          <?= $msg('clave_actual') ?>
        </div>
        <div class="form-actions"><button class="btn" type="submit">Guardar cambios</button></div>
      </form>
    </section>
  <?php elseif ($modo === 'clave'): ?>
    <section class="panel" aria-labelledby="t-cl">
      <h2 class="panel-h" id="t-cl">Cambiar contraseña <a class="link" href="<?= url('admin/perfil.php') ?>">Cancelar</a></h2>
      <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
      <form method="post" class="form" data-validate>
        <?= csrf_field() ?><input type="hidden" name="accion" value="clave">
        <input type="email" name="usuario" value="<?= e($yo['email']) ?>" autocomplete="username" hidden>
        <div class="field"><label for="clave_actual">Contraseña actual</label><div class="pass-wrap"><input id="clave_actual" name="clave_actual" type="password" required autocomplete="current-password"<?= $err('clave_actual') ?>><button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button></div><?= $msg('clave_actual') ?></div>
        <div class="field"><label for="clave_nueva">Nueva contraseña</label><div class="pass-wrap"><input id="clave_nueva" name="clave_nueva" type="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" data-msg="Usa al menos 8 caracteres, con letras y números." autocomplete="new-password"<?= $err('clave_nueva') ?>><button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button></div><?= $msg('clave_nueva') ?></div>
        <div class="field"><label for="clave_nueva2">Repite la nueva contraseña</label><input id="clave_nueva2" name="clave_nueva2" type="password" required autocomplete="new-password" data-igual="clave_nueva" data-msg="Las contraseñas no coinciden."<?= $err('clave_nueva2') ?>><?= $msg('clave_nueva2') ?></div>
        <div class="form-actions"><button class="btn" type="submit">Cambiar contraseña</button></div>
      </form>
    </section>
  <?php else: ?>
    <section class="panel" aria-labelledby="t-d">
      <h2 class="panel-h" id="t-d">Mis datos <span class="row-actions"><a class="btn-outline btn-sm" href="<?= url('admin/perfil.php?editar=datos') ?>">Actualizar datos</a><a class="btn-outline btn-sm" href="<?= url('admin/perfil.php?editar=clave') ?>">Cambiar contraseña</a></span></h2>
      <dl class="dl">
        <dt>Nombre</dt><dd><?= e($yo['nombre'] . ' ' . $yo['apellido']) ?></dd>
        <dt>Cargo</dt><dd><?= $yo['cargo'] ? e($yo['cargo']) : $nada ?></dd>
        <dt>Área</dt><dd><?= $area ? e($area) : $nada ?></dd>
        <dt>Rol</dt><dd><?= e($rolTxt) ?></dd>
        <dt>Usuario</dt><dd><?= e($yo['email']) ?></dd>
        <dt>Cédula</dt><dd><?= $yo['cedula'] ? e($yo['cedula']) : $nada ?></dd>
        <dt>Celular</dt><dd><?= $yo['telefono'] ? e($yo['telefono']) : $nada ?></dd>
        <dt>Nacimiento</dt><dd><?= $yo['fecha_nacimiento'] ? e(fecha($yo['fecha_nacimiento'])) : $nada ?></dd>
        <dt>Ciudad</dt><dd><?= $yo['ciudad'] ? e($yo['ciudad']) : $nada ?></dd>
        <dt>Dirección</dt><dd><?= $yo['direccion'] ? e($yo['direccion']) : $nada ?></dd>
        <dt>En la empresa desde</dt><dd><?= e(fecha($yo['creado_en'])) ?></dd>
      </dl>
    </section>
  <?php endif; ?>

  <section class="panel" aria-labelledby="t-h">
    <h2 class="panel-h" id="t-h">Mi horario <small class="muted" style="font-size:13px;letter-spacing:0"><?= rtrim(rtrim(number_format($horasSemana, 1, ',', ''), '0'), ',') ?> h por semana</small></h2>
    <ul class="my-week">
      <?php foreach (DIAS_SEMANA as $n => $dName): $h = $miHorario[$n] ?? null; ?>
        <li<?= $n === $hoyN ? ' class="today"' : '' ?>><b><?= e($dName) ?></b><span><?= $h ? e($h['nombre']) . ' · ' . hora($h['hora_inicio']) . ' a ' . hora($h['hora_fin']) : '<span class="muted">Libre</span>' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <h3 class="mini-h">Últimos 30 días</h3>
    <dl class="mini-stats">
      <div><dt>Asistencias</dt><dd><?= (int)$res['asis'] ?></dd></div>
      <div><dt>Atrasos</dt><dd><?= (int)$res['tarde'] ?></dd></div>
      <div><dt>Faltas</dt><dd><?= (int)$res['faltas'] ?></dd></div>
      <div><dt>Permisos</dt><dd><?= (int)$res['permisos'] ?></dd></div>
    </dl>
    <?php if ($proximas): ?>
      <h3 class="mini-h">Próximas ausencias aprobadas</h3>
      <ul class="timeline-s"><?php foreach ($proximas as $p): ?><li><b><?= e(fecha($p['fecha'])) ?> · <?= e(ESTADOS_ASISTENCIA[$p['estado']]) ?></b><?php if ($p['observacion']): ?><small><?= e($p['observacion']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($ultimas): ?>
      <h3 class="mini-h">Mis últimos registros</h3>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Fecha</th><th>Estado</th><th>Entrada</th><th>Salida</th></tr></thead>
          <tbody>
            <?php foreach ($ultimas as $s): ?>
              <tr><td><?= e(fecha($s['fecha'])) ?></td><td><?= e(ESTADOS_ASISTENCIA[$s['estado']]) ?><?= $s['estado'] === 'tarde' ? ' <small class="muted">' . minutos_atraso($s['hora_entrada'], $s['hora_inicio']) . ' min</small>' : '' ?></td><td><?= hora($s['hora_entrada']) ?: '·' ?></td><td><?= hora($s['hora_salida']) ?: '·' ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
