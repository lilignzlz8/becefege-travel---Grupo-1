<?php
require dirname(__DIR__) . '/includes/app.php';
$yo = requiere_permiso('empleados');

$roles = ['administrador' => 'Administrador', 'vendedor' => 'Vendedor', 'soporte' => 'Soporte'];
$descRol = [
    'administrador' => 'Acceso total: Recursos Humanos, áreas, turnos, asistencia y tipos de servicio.',
    'vendedor'      => 'Ventas del día, compras (confirma y anula), clientes, paquetes y categorías.',
    'soporte'       => 'Consulta de compras y clientes, mensajes y registro de solicitudes de cancelación.',
];
$areas = q('SELECT * FROM areas ORDER BY activo DESC, nombre')->fetchAll();
$areasActivas = array_filter($areas, fn($a) => $a['activo']);
$areaIds = array_map('intval', array_column($areas, 'id'));

$editarId = (int)($_GET['editar'] ?? 0);
$vacio = ['id' => 0, 'nombre' => '', 'apellido' => '', 'cedula' => '', 'email' => '', 'telefono' => '', 'rol' => 'vendedor', 'area_id' => (int)($_GET['area'] ?? 0), 'cargo' => ''];
$f = $vacio;
if ($editarId) {
    $f = q("SELECT id, nombre, apellido, cedula, email, telefono, rol, area_id, cargo FROM usuarios WHERE id = ? AND rol <> 'cliente'", [$editarId])->fetch() ?: $vacio;
}
$errores = [];

/** Genera una clave temporal legible (sin caracteres ambiguos). */
function clave_temporal(): string
{
    $c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) {
        $s .= $c[random_int(0, strlen($c) - 1)];
    }
    return $s . random_int(2, 9);
}

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $id = (int)($_POST['id'] ?? 0);
    $emp = $id ? q("SELECT * FROM usuarios WHERE id = ? AND rol <> 'cliente'", [$id])->fetch() : null;
    $esYo = $emp && (int)$emp['id'] === (int)$yo['id'];

    if ($accion === 'guardar') {
        $f = [
            'id'       => $emp ? (int)$emp['id'] : 0,
            'nombre'   => post('nombre', 60),
            'apellido' => post('apellido', 60),
            'cedula'   => post('cedula', 13),
            'email'    => post('email', 150),
            'telefono' => post('telefono', 20),
            'rol'      => post('rol', 20),
            'area_id'  => (int)($_POST['area_id'] ?? 0),
            'cargo'    => post('cargo', 80),
        ];
        $d = ['nombre' => $f['nombre'], 'apellido' => $f['apellido'], 'email' => $f['email']];
        if ($f['cedula'] !== '') {
            $d['cedula'] = $f['cedula'];
        }
        if ($f['telefono'] !== '') {
            $d['telefono'] = $f['telefono'];
        }
        $errores = validar_persona($d, $f['id'] ?: null);
        $f = array_merge($f, $d);
        if ($id && !$emp) {
            $errores['nombre'] = 'El empleado no existe.';
        }
        if ($esYo && $f['rol'] !== $emp['rol']) {
            $errores['rol'] = 'No puedes cambiar tu propio rol.';
        } elseif (!isset($roles[$f['rol']])) {
            $errores['rol'] = 'Elige un rol.';
        }
        if (!in_array($f['area_id'], $areaIds, true)) {
            $errores['area_id'] = 'Elige el área donde trabajará.';
        }
        if (mb_strlen($f['cargo']) < 3) {
            $errores['cargo'] = 'Escribe el cargo, por ejemplo Asesor de viajes.';
        }
        $clave = (string)($_POST['clave'] ?? '');
        if (!$emp) {
            if ($clave === '') {
                $clave = clave_temporal();
            } elseif (!clave_valida($clave)) {
                $errores['clave'] = 'Usa al menos 8 caracteres, con letras y números, o déjalo vacío para generarla.';
            }
        }
        if (!$errores) {
            $vals = [$f['nombre'], $f['apellido'], $f['cedula'] ?: null, $f['email'], $f['telefono'] ?: null, $f['rol'], $f['area_id'], $f['cargo']];
            if ($emp) {
                q('UPDATE usuarios SET nombre = ?, apellido = ?, cedula = ?, email = ?, telefono = ?, rol = ?, area_id = ?, cargo = ? WHERE id = ?', [...$vals, $emp['id']]);
                flash('ok', 'Datos de ' . $f['nombre'] . ' actualizados.');
            } else {
                q('INSERT INTO usuarios (nombre, apellido, cedula, email, telefono, rol, area_id, cargo, password_hash) VALUES (?,?,?,?,?,?,?,?,?)', [...$vals, password_hash($clave, PASSWORD_DEFAULT)]);
                $_SESSION['clave_mostrar'] = ['email' => $f['email'], 'clave' => $clave];
                $_SESSION['clave_mostrar']['nuevo_id'] = (int)db()->lastInsertId();
                flash('ok', $f['nombre'] . ' se unió a ' . (array_column($areas, 'nombre', 'id')[$f['area_id']] ?? 'el equipo') . '.');
            }
            redirigir('admin/empleados.php');
        }
        $editarId = $f['id'];
    } elseif (!$emp) {
        flash('error', 'Empleado no encontrado.');
        redirigir('admin/empleados.php');
    } elseif ($accion === 'activo') {
        if ($esYo) {
            flash('error', 'No puedes desactivar tu propia cuenta.');
        } else {
            q('UPDATE usuarios SET activo = 1 - activo WHERE id = ?', [$id]);
            flash('ok', $emp['nombre'] . ($emp['activo'] ? ' fue desactivado y ya no puede ingresar.' : ' fue reactivado.'));
        }
        redirigir('admin/empleados.php');
    } elseif ($accion === 'clave') {
        $clave = clave_temporal();
        q('UPDATE usuarios SET password_hash = ? WHERE id = ?', [password_hash($clave, PASSWORD_DEFAULT), $id]);
        $_SESSION['clave_mostrar'] = ['email' => $emp['email'], 'clave' => $clave];
        flash('ok', 'Clave de ' . $emp['nombre'] . ' restablecida.');
        redirigir('admin/empleados.php');
    }
}

// Filtros
$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$fArea = (int)$g('f_area');
$fRol = isset($roles[$g('f_rol')]) ? $g('f_rol') : '';
$fEstado = in_array($g('f_estado'), ['activos', 'inactivos'], true) ? $g('f_estado') : '';
$buscar = mb_substr($g('q'), 0, 80);

$sql = "SELECT u.*, a.nombre AS area,
               (SELECT GROUP_CONCAT(h.dia_semana ORDER BY h.dia_semana) FROM horarios h WHERE h.usuario_id = u.id) AS dias,
               (SELECT t.nombre FROM horarios h JOIN turnos t ON t.id = h.turno_id WHERE h.usuario_id = u.id GROUP BY t.id ORDER BY COUNT(*) DESC LIMIT 1) AS turno
        FROM usuarios u LEFT JOIN areas a ON a.id = u.area_id WHERE u.rol <> 'cliente'";
$params = [];
if ($fArea) { $sql .= ' AND u.area_id = ?'; $params[] = $fArea; }
if ($fRol) { $sql .= ' AND u.rol = ?'; $params[] = $fRol; }
if ($fEstado) { $sql .= ' AND u.activo = ' . ($fEstado === 'activos' ? 1 : 0); }
if ($buscar !== '') {
    $sql .= " AND (CONCAT(u.nombre, ' ', u.apellido) LIKE ? OR u.email LIKE ? OR u.cargo LIKE ?)";
    $like = '%' . addcslashes($buscar, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$empleados = q($sql . " ORDER BY u.activo DESC, a.nombre, FIELD(u.rol, 'administrador', 'vendedor', 'soporte'), u.nombre", $params)->fetchAll();
$porArea = q("SELECT a.id, a.nombre, a.activo, COUNT(u.id) n FROM areas a LEFT JOIN usuarios u ON u.area_id = a.id AND u.activo = 1 AND u.rol <> 'cliente' GROUP BY a.id ORDER BY a.nombre")->fetchAll();
$totalActivos = (int)q("SELECT COUNT(*) FROM usuarios WHERE rol <> 'cliente' AND activo = 1")->fetchColumn();

$mostrar = $_SESSION['clave_mostrar'] ?? null;
unset($_SESSION['clave_mostrar']);
$err = fn(string $k) => isset($errores[$k]) ? ' aria-invalid="true" aria-describedby="' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="' . $k . '-err">' . e($errores[$k] ?? '') . '</span>';
$diasCortos = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
$editando = (int)$f['id'] > 0;

$titulo = 'Recursos Humanos';
$seccion = 'empleados';
$accionTop = '<a class="btn-outline" href="' . url('admin/areas.php') . '">Áreas</a><a class="btn" href="' . url('admin/empleados.php#form-emp') . '">Nuevo empleado</a>';
require __DIR__ . '/_header.php';
?>
<?php if ($mostrar): ?>
  <div class="alert ok" role="status" style="background:#fff">
    <div>Clave temporal para <b><?= e($mostrar['email']) ?></b>: <span class="secret"><?= e($mostrar['clave']) ?></span><br>
    <small class="muted">Se muestra una sola vez. Entrégala al empleado; se guarda cifrada con password_hash.</small>
    <?php if (!empty($mostrar['nuevo_id'])): ?><br><a class="link" href="<?= url('admin/horarios.php#emp-' . (int)$mostrar['nuevo_id']) ?>">Siguiente paso: asignar su horario semanal</a><?php endif; ?></div>
  </div>
<?php endif; ?>

<nav class="area-chips" aria-label="Empleados por área">
  <a href="<?= url('admin/empleados.php') ?>"<?= !$fArea ? ' aria-current="true"' : '' ?>><b><?= $totalActivos ?></b> Todo el equipo</a>
  <?php foreach ($porArea as $a): ?>
    <a href="<?= url('admin/empleados.php?f_area=' . $a['id']) ?>"<?= $fArea === (int)$a['id'] ? ' aria-current="true"' : '' ?><?= $a['activo'] ? '' : ' class="off"' ?>><b><?= (int)$a['n'] ?></b> <?= e($a['nombre']) ?></a>
  <?php endforeach; ?>
  <a href="<?= url('admin/areas.php#nueva') ?>" class="add-chip">+ Nueva área</a>
</nav>

<div class="cols cols-wide">
  <section class="panel">
    <form class="toolbar" method="get" aria-label="Filtrar empleados" style="margin-bottom:18px" data-autosubmit>
      <div class="field grow"><label for="q">Buscar</label><input id="q" name="q" type="search" value="<?= e($buscar) ?>" placeholder="Nombre, correo o cargo"></div>
      <div class="field"><label for="f_area">Área</label><select id="f_area" name="f_area"><option value="">Todas</option><?php foreach ($areas as $a): ?><option value="<?= $a['id'] ?>"<?= $fArea === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="f_rol">Rol</label><select id="f_rol" name="f_rol"><option value="">Todos</option><?php foreach ($roles as $k => $v): ?><option value="<?= $k ?>"<?= $fRol === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="f_estado">Estado</label><select id="f_estado" name="f_estado"><option value="">Todos</option><option value="activos"<?= $fEstado === 'activos' ? ' selected' : '' ?>>Activos</option><option value="inactivos"<?= $fEstado === 'inactivos' ? ' selected' : '' ?>>Inactivos</option></select></div>
      <noscript><button class="btn" type="submit">Filtrar</button></noscript>
    </form>
    <?php if (!$empleados): ?>
      <div class="empty" style="padding:40px 0"><h3>Sin empleados con ese filtro</h3><p>Esta área todavía no tiene personal.</p><?php if ($fArea): ?><a class="btn" href="<?= url('admin/empleados.php?area=' . $fArea . '#form-emp') ?>">Agregar empleado a esta área</a><?php endif; ?></div>
    <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Empleado</th><th>Área y cargo</th><th>Rol</th><th>Horario</th><th>Último acceso</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($empleados as $em): $esYo = (int)$em['id'] === (int)$yo['id']; $dias = $em['dias'] ? array_map('intval', explode(',', $em['dias'])) : []; ?>
            <tr<?= $em['activo'] ? '' : ' class="muted-row"' ?><?= (int)$f['id'] === (int)$em['id'] ? ' aria-current="true" style="background:#fafafa"' : '' ?>>
              <td><b style="font-weight:500"><?= e($em['nombre'] . ' ' . $em['apellido']) ?></b><?= $esYo ? ' <small class="muted">(tú)</small>' : '' ?><br><small class="muted"><?= e($em['email']) ?></small></td>
              <td><?= $em['area'] ? e($em['area']) : '<span class="muted">Sin área</span>' ?><br><small class="muted"><?= e($em['cargo'] ?: 'Sin cargo') ?></small></td>
              <td><?= e($roles[$em['rol']] ?? $em['rol']) ?></td>
              <td>
                <?php if ($dias): ?>
                  <span class="week" aria-label="Trabaja: <?= e(implode(', ', array_map(fn($d) => DIAS_SEMANA[$d], $dias))) ?>"><?php foreach ($diasCortos as $n => $l): ?><i<?= in_array($n, $dias, true) ? ' class="on"' : '' ?>><?= $l ?></i><?php endforeach; ?></span>
                  <br><small class="muted"><?= e($em['turno']) ?></small>
                <?php else: ?>
                  <a class="link" href="<?= url('admin/horarios.php#emp-' . $em['id']) ?>">Asignar horario</a>
                <?php endif; ?>
              </td>
              <td><?= $em['ultimo_acceso'] ? e(fecha($em['ultimo_acceso'], true)) : '<span class="muted">Nunca</span>' ?></td>
              <td><span class="pill-s <?= $em['activo'] ? 'on' : 'off' ?>"><?= $em['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
              <td><div class="row-actions">
                <a class="btn-outline btn-sm" href="<?= url('admin/empleados.php?editar=' . $em['id'] . '#form-emp') ?>">Editar</a>
                <form method="post" data-confirm="Se generará una clave temporal nueva para <?= e($em['email']) ?>. La anterior dejará de funcionar." data-confirm-title="¿Restablecer clave?" data-confirm-btn="Restablecer"><?= csrf_field() ?><input type="hidden" name="accion" value="clave"><input type="hidden" name="id" value="<?= $em['id'] ?>"><button class="btn-outline btn-sm" type="submit">Clave</button></form>
                <?php if (!$esYo): ?>
                <form method="post" <?= $em['activo'] ? 'data-confirm="' . e($em['nombre']) . ' no podrá ingresar al panel hasta que lo reactives." data-confirm-title="¿Desactivar empleado?" data-confirm-btn="Desactivar"' : '' ?>><?= csrf_field() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="id" value="<?= $em['id'] ?>"><button class="<?= $em['activo'] ? 'btn' : 'btn-outline' ?> btn-sm" type="submit"><?= $em['activo'] ? 'Desactivar' : 'Reactivar' ?></button></form>
                <?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="panel" id="form-emp">
    <h2 class="panel-h"><?= $editando ? 'Editar a ' . e($f['nombre']) : 'Nuevo empleado' ?><?php if ($editando): ?> <a class="link" href="<?= url('admin/empleados.php') ?>">Cancelar</a><?php endif; ?></h2>
    <?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados.</div><?php endif; ?>
    <form method="post" class="form" data-validate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="guardar">
      <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
      <div class="two">
        <div class="field"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="<?= e($f['nombre']) ?>" required minlength="2" maxlength="60"<?= $err('nombre') ?>><?= $msg('nombre') ?></div>
        <div class="field"><label for="apellido">Apellido</label><input id="apellido" name="apellido" value="<?= e($f['apellido']) ?>" required minlength="2" maxlength="60"<?= $err('apellido') ?>><?= $msg('apellido') ?></div>
      </div>
      <div class="two">
        <div class="field">
          <label for="area_id">Área</label>
          <select id="area_id" name="area_id" required data-msg-req="Elige el área."<?= $err('area_id') ?>>
            <option value="">Elige un área</option>
            <?php foreach ($areas as $a): ?><option value="<?= $a['id'] ?>"<?= (int)$f['area_id'] === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['nombre']) ?><?= $a['activo'] ? '' : ' (inactiva)' ?></option><?php endforeach; ?>
          </select><?= $msg('area_id') ?>
        </div>
        <div class="field"><label for="cargo">Cargo</label><input id="cargo" name="cargo" value="<?= e($f['cargo']) ?>" required minlength="3" maxlength="80" placeholder="Asesor de viajes" list="cargos"<?= $err('cargo') ?>><?= $msg('cargo') ?>
          <datalist id="cargos"><option>Asesor de viajes</option><option>Asesora corporativa</option><option>Agente de atención al cliente</option><option>Community manager</option><option>Contador</option><option>Gerente general</option></datalist>
        </div>
      </div>
      <div class="field"><label for="email">Usuario (correo)</label><input id="email" name="email" type="email" value="<?= e($f['email']) ?>" required maxlength="150"<?= $err('email') ?>><?= $msg('email') ?></div>
      <div class="two">
        <div class="field"><label for="cedula">Cédula <span class="opt">opcional</span></label><input id="cedula" name="cedula" value="<?= e((string)$f['cedula']) ?>" inputmode="numeric" pattern="\d{10}" maxlength="10" data-msg="La cédula debe tener 10 dígitos."<?= $err('cedula') ?>><?= $msg('cedula') ?></div>
        <div class="field"><label for="telefono">Teléfono <span class="opt">opcional</span></label><input id="telefono" name="telefono" type="tel" value="<?= e((string)$f['telefono']) ?>" maxlength="20" pattern="\+?[\d\s-]{9,18}" data-msg="Escribe un teléfono de 9 a 15 dígitos."<?= $err('telefono') ?>><?= $msg('telefono') ?></div>
      </div>
      <div class="field">
        <label for="rol">Rol en el panel</label>
        <select id="rol" name="rol" required<?= $err('rol') ?><?= $editando && (int)$f['id'] === (int)$yo['id'] ? ' disabled' : '' ?>><?php foreach ($roles as $k => $v): ?><option value="<?= $k ?>"<?= $f['rol'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select><?= $msg('rol') ?>
        <?php if ($editando && (int)$f['id'] === (int)$yo['id']): ?><input type="hidden" name="rol" value="<?= e($f['rol']) ?>"><span class="hint">No puedes cambiar tu propio rol.</span><?php endif; ?>
      </div>
      <?php if (!$editando): ?>
      <div class="field">
        <label for="clave">Clave <span class="opt">opcional</span></label>
        <div class="pass-wrap"><input id="clave" name="clave" type="password" minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" data-msg="Mínimo 8 caracteres, con letras y números." autocomplete="new-password"<?= $err('clave') ?>><button type="button" class="pass-toggle" data-pass-toggle aria-pressed="false">Mostrar</button></div>
        <?= $msg('clave') ?>
        <span class="hint">Déjala vacía para generar una clave temporal segura.</span>
      </div>
      <?php endif; ?>
      <button class="btn" type="submit"><?= $editando ? 'Guardar cambios' : 'Crear empleado' ?></button>
    </form>
    <h3 style="font-size:14px;text-transform:uppercase;letter-spacing:.06em;font-weight:500;margin:32px 0 10px">Permisos por rol</h3>
    <dl class="dl"><?php foreach ($descRol as $k => $v): ?><dt><?= $roles[$k] ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?></dl>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
