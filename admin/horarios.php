<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('turnos');

$turnos = q('SELECT * FROM turnos ORDER BY activo DESC, hora_inicio, hora_fin')->fetchAll();
$turnoIds = array_map('intval', array_column($turnos, 'id'));
$editar = (int)($_GET['turno'] ?? 0);
$t = ['id' => 0, 'nombre' => '', 'hora_inicio' => '08:00', 'hora_fin' => '13:00', 'activo' => 1];
if ($editar) {
    $t = q('SELECT * FROM turnos WHERE id = ?', [$editar])->fetch() ?: $t;
}
$errores = [];
$esHora = fn(string $h): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h);

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);

    if ($accion === 'horario') {
        // Guarda la cuadrícula semanal completa
        $empIds = array_map('intval', q("SELECT id FROM usuarios WHERE rol <> 'cliente' AND activo = 1")->fetchAll(PDO::FETCH_COLUMN));
        $grid = is_array($_POST['h'] ?? null) ? $_POST['h'] : [];
        $pdo = db();
        $pdo->beginTransaction();
        $n = 0;
        foreach ($empIds as $uid) {
            q('DELETE FROM horarios WHERE usuario_id = ?', [$uid]);
            foreach (range(1, 7) as $d) {
                $tid = (int)($grid[$uid][$d] ?? 0);
                if ($tid && in_array($tid, $turnoIds, true)) {
                    q('INSERT INTO horarios (usuario_id, dia_semana, turno_id) VALUES (?,?,?)', [$uid, $d, $tid]);
                    $n++;
                }
            }
        }
        $pdo->commit();
        flash('ok', "Horario semanal guardado ($n turnos asignados).");
        redirigir('admin/horarios.php');
    }
    if ($accion === 'turno_activo') {
        q('UPDATE turnos SET activo = 1 - activo WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
        flash('ok', 'Turno actualizado.');
        redirigir('admin/horarios.php');
    }
    if ($accion === 'turno_eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        $n = (int)q('SELECT COUNT(*) FROM horarios WHERE turno_id = ?', [$id])->fetchColumn();
        if ($n) {
            flash('error', "El turno está asignado $n veces en el horario. Cámbialo primero o desactívalo.");
        } else {
            q('DELETE FROM turnos WHERE id = ?', [$id]);
            flash('ok', 'Turno eliminado.');
        }
        redirigir('admin/horarios.php');
    }
    if ($accion === 'turno') {
        $t = ['id' => (int)($_POST['id'] ?? 0), 'nombre' => post('nombre', 40), 'hora_inicio' => post('hora_inicio', 5), 'hora_fin' => post('hora_fin', 5), 'activo' => empty($_POST['activo']) ? 0 : 1];
        if (mb_strlen($t['nombre']) < 3) {
            $errores['nombre'] = 'Escribe el nombre del turno.';
        }
        if (!$esHora($t['hora_inicio'])) {
            $errores['hora_inicio'] = 'Hora no válida.';
        }
        if (!$esHora($t['hora_fin'])) {
            $errores['hora_fin'] = 'Hora no válida.';
        } elseif (!isset($errores['hora_inicio']) && $t['hora_fin'] <= $t['hora_inicio']) {
            $errores['hora_fin'] = 'La salida debe ser después de la entrada.';
        }
        if (!$errores) {
            if ($t['id']) {
                q('UPDATE turnos SET nombre = ?, hora_inicio = ?, hora_fin = ?, activo = ? WHERE id = ?', [$t['nombre'], $t['hora_inicio'], $t['hora_fin'], $t['activo'], $t['id']]);
            } else {
                q('INSERT INTO turnos (nombre, hora_inicio, hora_fin, activo) VALUES (?,?,?,?)', [$t['nombre'], $t['hora_inicio'], $t['hora_fin'], $t['activo']]);
            }
            flash('ok', 'Turno "' . $t['nombre'] . '" guardado.');
            redirigir('admin/horarios.php');
        }
    }
}

$empleados = q("SELECT u.id, u.nombre, u.apellido, u.cargo, a.nombre AS area FROM usuarios u LEFT JOIN areas a ON a.id = u.area_id
                WHERE u.rol <> 'cliente' AND u.activo = 1 ORDER BY a.nombre IS NULL, a.nombre, u.nombre")->fetchAll();
$asig = [];
foreach (q('SELECT * FROM horarios')->fetchAll() as $h) {
    $asig[(int)$h['usuario_id']][(int)$h['dia_semana']] = (int)$h['turno_id'];
}
$cobertura = array_fill(1, 7, 0);
foreach ($asig as $dias) {
    foreach ($dias as $d => $tid) {
        $cobertura[$d]++;
    }
}
$usoTurno = array_count_values(array_merge(...array_map('array_values', $asig ?: [[]])));
$horas = function (array $tr): string {
    $m = (strtotime('2000-01-01 ' . $tr['hora_fin']) - strtotime('2000-01-01 ' . $tr['hora_inicio'])) / 3600;
    return rtrim(rtrim(number_format($m, 1, ',', ''), '0'), ',') . ' h';
};
$err = fn(string $k) => isset($errores[$k]) ? ' aria-invalid="true" aria-describedby="' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="' . $k . '-err">' . e($errores[$k] ?? '') . '</span>';
$hoyN = (int)date('N');

$titulo = 'Turnos y horarios';
$seccion = 'turnos';
$accionTop = '<a class="btn-outline" href="' . url('admin/asistencia.php') . '">Ir a asistencia</a>';
require __DIR__ . '/_header.php';
?>
<section class="panel" aria-labelledby="t-sem">
  <h2 class="panel-h" id="t-sem">Horario semanal <small class="muted" style="font-size:13px;letter-spacing:0">elige el turno de cada persona por día</small></h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="horario">
    <div class="tbl-wrap">
      <table class="tbl sched">
        <thead>
          <tr><th>Empleado</th><?php foreach (DIAS_SEMANA as $n => $d): ?><th<?= $n === $hoyN ? ' class="today"' : '' ?>><?= e(mb_substr($d, 0, 3)) ?><small><?= $cobertura[$n] ?> pers.</small></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($empleados as $em): ?>
            <tr id="emp-<?= $em['id'] ?>">
              <td><b style="font-weight:500"><?= e($em['nombre'] . ' ' . $em['apellido']) ?></b><br><small class="muted"><?= e($em['area'] ?: 'Sin área') ?></small></td>
              <?php foreach (DIAS_SEMANA as $n => $d): $sel = $asig[(int)$em['id']][$n] ?? 0; ?>
                <td<?= $n === $hoyN ? ' class="today"' : '' ?>>
                  <label class="sr-only" for="h-<?= $em['id'] ?>-<?= $n ?>"><?= e($em['nombre'] . ', ' . $d) ?></label>
                  <select class="sched-sel<?= $sel ? ' on' : '' ?>" id="h-<?= $em['id'] ?>-<?= $n ?>" name="h[<?= $em['id'] ?>][<?= $n ?>]">
                    <option value="0">Libre</option>
                    <?php foreach ($turnos as $tr): if (!$tr['activo'] && (int)$tr['id'] !== $sel) continue; ?><option value="<?= $tr['id'] ?>"<?= $sel === (int)$tr['id'] ? ' selected' : '' ?>><?= e($tr['nombre']) ?></option><?php endforeach; ?>
                  </select>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="sticky-actions"><button class="btn" type="submit">Guardar horario</button></div>
  </form>
</section>

<div class="cols">
  <section class="panel" aria-labelledby="t-tur">
    <h2 id="t-tur">Tipos de turno</h2>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Turno</th><th>Horario</th><th class="n">Horas</th><th class="n">Asignado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($turnos as $tr): ?>
            <tr<?= $tr['activo'] ? '' : ' class="muted-row"' ?>>
              <td><b style="font-weight:500"><?= e($tr['nombre']) ?></b><?= $tr['activo'] ? '' : ' <small>(inactivo)</small>' ?></td>
              <td><?= hora($tr['hora_inicio']) ?> a <?= hora($tr['hora_fin']) ?></td>
              <td class="n"><?= $horas($tr) ?></td>
              <td class="n"><?= $usoTurno[(int)$tr['id']] ?? 0 ?> días</td>
              <td><div class="row-actions">
                <a class="btn-outline btn-sm" href="<?= url('admin/horarios.php?turno=' . $tr['id'] . '#f-turno') ?>">Editar</a>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="turno_activo"><input type="hidden" name="id" value="<?= $tr['id'] ?>"><button class="btn-outline btn-sm" type="submit"><?= $tr['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
                <?php if (empty($usoTurno[(int)$tr['id']])): ?>
                  <form method="post" data-confirm="Se eliminará el turno <?= e($tr['nombre']) ?>." data-confirm-title="¿Eliminar turno?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="accion" value="turno_eliminar"><input type="hidden" name="id" value="<?= $tr['id'] ?>"><button class="btn-outline btn-sm" type="submit">Eliminar</button></form>
                <?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel" id="f-turno" aria-labelledby="t-ft">
    <h2 class="panel-h" id="t-ft"><?= $t['id'] ? 'Editar turno' : 'Nuevo turno' ?><?php if ($t['id']): ?> <a class="link" href="<?= url('admin/horarios.php') ?>">Cancelar</a><?php endif; ?></h2>
    <form method="post" class="form" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="turno"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
      <div class="field"><label for="tnombre">Nombre</label><input id="tnombre" name="nombre" value="<?= e($t['nombre']) ?>" required minlength="3" maxlength="40" placeholder="Fin de semana"<?= $err('nombre') ?>><?= $msg('nombre') ?></div>
      <div class="two">
        <div class="field"><label for="hora_inicio">Entrada</label><input id="hora_inicio" name="hora_inicio" type="time" value="<?= e(hora($t['hora_inicio'])) ?>" required<?= $err('hora_inicio') ?>><?= $msg('hora_inicio') ?></div>
        <div class="field"><label for="hora_fin">Salida</label><input id="hora_fin" name="hora_fin" type="time" value="<?= e(hora($t['hora_fin'])) ?>" required<?= $err('hora_fin') ?>><?= $msg('hora_fin') ?></div>
      </div>
      <label class="check"><input type="checkbox" name="activo" value="1"<?= $t['activo'] ? ' checked' : '' ?>> <span>Turno activo</span></label>
      <button class="btn" type="submit"><?= $t['id'] ? 'Guardar turno' : 'Crear turno' ?></button>
      <p class="hint" style="font-size:13px;color:#666;margin:0">Tolerancia de entrada: <?= TOLERANCIA_MIN ?> minutos. Después se registra como atraso.</p>
    </form>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
