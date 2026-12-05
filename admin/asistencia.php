<?php
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/rrhh.php';
$yo = requiere_permiso('asistencia');

$hoy = date('Y-m-d');
$limiteFuturo = date('Y-m-d', strtotime('+60 days'));
$vista = ($_GET['vista'] ?? '') === 'mes' ? 'mes' : 'dia';
$fParam = is_string($_GET['fecha'] ?? null) ? $_GET['fecha'] : $hoy;
$dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fParam);
if (!$dt || $fParam > $limiteFuturo) {
    $dt = new DateTimeImmutable('today');
}
$fecha = $dt->format('Y-m-d');
$areaId = (int)($_GET['area'] ?? 0);
$areas = q('SELECT id, nombre FROM areas WHERE activo = 1 ORDER BY nombre')->fetchAll();
$turnos = q('SELECT * FROM turnos ORDER BY hora_inicio')->fetchAll();
$turnosPorId = array_column($turnos, null, 'id');
$esHora = fn(string $h): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h);

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $fPost = post('fecha', 10);
    $fd = DateTimeImmutable::createFromFormat('!Y-m-d', $fPost);
    if (!$fd || $fPost > $limiteFuturo) {
        flash('error', 'Fecha no válida.');
        redirigir('admin/asistencia.php');
    }
    $futuro = $fPost > $hoy;
    $volver = 'admin/asistencia.php?fecha=' . $fPost . ($areaId ? '&area=' . $areaId : '');
    $plan = array_column(plantilla_del_dia($fPost), null, 'id');

    if ($accion === 'todos') {
        // Marca presentes a quienes tienen turno ese día y aún no tienen registro
        $n = 0;
        foreach ($plan as $r) {
            if ($r['turno_id'] && !$r['a_estado'] && !$futuro) {
                q('INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, hora_entrada, registrado_por) VALUES (?,?,?,?,?,?)',
                    [$r['id'], $fPost, $r['turno_id'], 'presente', $r['hora_inicio'], $yo['id']]);
                $n++;
            }
        }
        flash('ok', $n ? "$n " . ($n === 1 ? 'persona marcada' : 'personas marcadas') . ' como presentes a la hora de su turno.' : 'No había personal programado sin registro.');
        redirigir($volver);
    }

    if ($accion === 'guardar') {
        $filas = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
        $errores = 0;
        $guardados = 0;
        foreach ($filas as $uid => $row) {
            $uid = (int)$uid;
            if (!isset($plan[$uid]) || !is_array($row)) {
                continue;
            }
            $estado = is_string($row['estado'] ?? null) ? $row['estado'] : '';
            $entrada = is_string($row['entrada'] ?? null) ? trim($row['entrada']) : '';
            $salida = is_string($row['salida'] ?? null) ? trim($row['salida']) : '';
            $obs = is_string($row['obs'] ?? null) ? mb_substr(trim($row['obs']), 0, 255) : '';
            $tid = (int)($row['turno'] ?? 0);
            $tid = isset($turnosPorId[$tid]) ? $tid : null;

            if ($estado === '') {
                if ($plan[$uid]['a_id']) {
                    q('DELETE FROM asistencias WHERE id = ?', [$plan[$uid]['a_id']]);
                    $guardados++;
                }
                continue;
            }
            if (!isset(ESTADOS_ASISTENCIA[$estado]) || ($futuro && in_array($estado, ['presente', 'tarde', 'ausente'], true))) {
                $errores++;
                continue;
            }
            $trabaja = in_array($estado, ['presente', 'tarde'], true);
            if ($trabaja) {
                if (!$esHora($entrada) || ($salida !== '' && (!$esHora($salida) || $salida <= $entrada))) {
                    $errores++;
                    continue;
                }
                // El atraso se calcula solo con la tolerancia
                $inicio = $tid ? $turnosPorId[$tid]['hora_inicio'] : null;
                $estado = estado_por_entrada($entrada . ':00', $inicio);
            } else {
                $entrada = $salida = '';
            }
            q('INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, hora_entrada, hora_salida, observacion, registrado_por)
               VALUES (?,?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE turno_id = VALUES(turno_id), estado = VALUES(estado), hora_entrada = VALUES(hora_entrada),
                                       hora_salida = VALUES(hora_salida), observacion = VALUES(observacion), registrado_por = VALUES(registrado_por)',
                [$uid, $fPost, $tid, $estado, $entrada ?: null, $salida ?: null, $obs ?: null, $yo['id']]);
            $guardados++;
        }
        if ($errores) {
            flash('error', "$errores " . ($errores === 1 ? 'fila no se guardó' : 'filas no se guardaron') . ': revisa que presentes y atrasos tengan hora de entrada válida, y que la salida sea posterior.');
        }
        if ($guardados || !$errores) {
            flash('ok', 'Asistencia del ' . fecha($fPost) . ' guardada.');
        }
        redirigir($volver);
    }
}

$diasCortos = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];

if ($vista === 'dia') {
    $plan = plantilla_del_dia($fecha, $areaId ?: null);
    $esHoy = $fecha === $hoy;
    $futuro = $fecha > $hoy;
    $cnt = ['programados' => 0, 'presentes' => 0, 'tarde' => 0, 'faltas' => 0, 'permisos' => 0];
    $ahora = [];
    foreach ($plan as $r) {
        $est = estado_turno($r, $fecha);
        if ($r['turno_id']) $cnt['programados']++;
        if (in_array($r['a_estado'], ['presente', 'tarde'], true)) $cnt['presentes']++;
        if ($r['a_estado'] === 'tarde') $cnt['tarde']++;
        if ($r['a_estado'] === 'ausente' || $est === 'sin_marcar') $cnt['faltas']++;
        if (in_array($r['a_estado'], ['permiso', 'vacaciones'], true)) $cnt['permisos']++;
        if ($esHoy && de_turno_ahora($r)) $ahora[] = $r;
    }
    $ant = $dt->modify('-1 day')->format('Y-m-d');
    $sig = $dt->modify('+1 day')->format('Y-m-d');
} else {
    $mes = is_string($_GET['mes'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $_GET['mes']) ? $_GET['mes'] : date('Y-m');
    $ini = new DateTimeImmutable($mes . '-01');
    $nDias = (int)$ini->format('t');
    $empleados = q("SELECT u.id, u.nombre, u.apellido, u.cargo, DATE(u.creado_en) AS desde, a.nombre AS area FROM usuarios u LEFT JOIN areas a ON a.id = u.area_id
                    WHERE u.rol <> 'cliente' AND u.activo = 1" . ($areaId ? ' AND u.area_id = ' . $areaId : '') . ' ORDER BY a.nombre, u.nombre')->fetchAll();
    $reg = [];
    foreach (q('SELECT s.*, t.hora_inicio FROM asistencias s LEFT JOIN turnos t ON t.id = s.turno_id WHERE s.fecha BETWEEN ? AND ?', [$ini->format('Y-m-d'), $ini->format('Y-m-t')])->fetchAll() as $s) {
        $reg[(int)$s['usuario_id']][(int)substr($s['fecha'], 8, 2)] = $s;
    }
    $horario = [];
    foreach (q('SELECT * FROM horarios')->fetchAll() as $h) {
        $horario[(int)$h['usuario_id']][(int)$h['dia_semana']] = true;
    }
    $codigo = ['presente' => 'P', 'tarde' => 'A', 'ausente' => 'F', 'permiso' => 'Pe', 'vacaciones' => 'V', 'libre' => 'L'];
    $mesAnt = $ini->modify('-1 month')->format('Y-m');
    $mesSig = $ini->modify('+1 month')->format('Y-m');
    $mesesTxt = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
}

$titulo = 'Asistencia';
$seccion = 'asistencia';
$accionTop = $vista === 'dia'
    ? '<a class="btn-outline" href="' . url('admin/asistencia.php?vista=mes&mes=' . substr($fecha, 0, 7) . ($areaId ? '&area=' . $areaId : '')) . '">Reporte mensual</a><a class="btn-outline" href="' . url('admin/horarios.php') . '">Turnos</a>'
    : '<a class="btn-outline" href="' . url('admin/asistencia.php') . '">Asistencia de hoy</a>';
require __DIR__ . '/_header.php';
?>
<?php if ($vista === 'dia'): ?>
<form class="panel toolbar day-nav" method="get" aria-label="Elegir día" data-autosubmit>
  <a class="btn-outline" href="<?= url('admin/asistencia.php?fecha=' . $ant . ($areaId ? '&area=' . $areaId : '')) ?>" aria-label="Día anterior">←</a>
  <div class="field"><label for="fecha">Día</label><input id="fecha" name="fecha" type="date" value="<?= e($fecha) ?>" max="<?= $limiteFuturo ?>"></div>
  <a class="btn-outline" href="<?= url('admin/asistencia.php?fecha=' . $sig . ($areaId ? '&area=' . $areaId : '')) ?>" aria-label="Día siguiente">→</a>
  <div class="field"><label for="area">Área</label><select id="area" name="area"><option value="">Todas</option><?php foreach ($areas as $a): ?><option value="<?= $a['id'] ?>"<?= $areaId === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?></select></div>
  <?php if (!$esHoy): ?><a class="btn-outline" href="<?= url('admin/asistencia.php') ?>">Hoy</a><?php endif; ?>
  <noscript><button class="btn" type="submit">Ver</button></noscript>
  <p class="day-label"><?= e(DIAS_SEMANA[(int)$dt->format('N')]) ?>, <?= e(fecha($fecha)) ?><?= $futuro ? ' · planificación' : '' ?></p>
</form>

<section class="kpis" aria-label="Resumen del día">
  <div class="kpi"><span><?= $esHoy ? 'De turno ahora' : 'Asistieron' ?></span><b><?= $esHoy ? count($ahora) : $cnt['presentes'] ?></b><small><?= $cnt['programados'] ?> programados para el día</small></div>
  <div class="kpi"><span>Presentes</span><b><?= $cnt['presentes'] ?></b><small><?= $cnt['tarde'] ?> con atraso (más de <?= TOLERANCIA_MIN ?> min)</small></div>
  <div class="kpi"><span>Faltas o sin marcar</span><b><?= $cnt['faltas'] ?></b><small>Turno iniciado sin registro de entrada</small></div>
  <div class="kpi"><span>Permisos y vacaciones</span><b><?= $cnt['permisos'] ?></b><small>Ausencias justificadas</small></div>
</section>

<?php if ($esHoy): ?>
<section class="panel" aria-labelledby="t-ahora">
  <h2 class="panel-h" id="t-ahora">Asesores de turno ahora <small class="muted" style="font-size:13px;letter-spacing:0"><?= date('H:i') ?></small></h2>
  <?php if (!$ahora): ?>
    <p class="muted">Nadie tiene la entrada marcada sin salida en este momento<?= date('H') >= 18 ? ' (la jornada terminó a las 18:00)' : '' ?>.</p>
  <?php else: ?>
    <ul class="on-duty">
      <?php foreach ($ahora as $r): ?>
        <li>
          <span class="ini" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['nombre'], 0, 1) . mb_substr($r['apellido'], 0, 1))) ?><i class="dot"></i></span>
          <span><b><?= e($r['nombre'] . ' ' . $r['apellido']) ?></b><small><?= e($r['cargo'] ?: $r['area']) ?> · <?= e($r['turno'] ?? 'Sin turno') ?><?= $r['hora_fin'] ? ' hasta ' . hora($r['hora_fin']) : '' ?></small></span>
          <small class="when">Entró <?= hora($r['a_entrada']) ?><?= $r['a_estado'] === 'tarde' ? '<br><em>atraso ' . minutos_atraso($r['a_entrada'], $r['hora_inicio']) . ' min</em>' : '' ?></small>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel" aria-labelledby="t-reg">
  <h2 class="panel-h" id="t-reg">Registro de asistencia
    <?php if (!$futuro): ?>
      <form method="post" data-confirm="Quienes tienen turno y no tienen registro quedarán como presentes a la hora de inicio de su turno." data-confirm-title="¿Marcar presentes?">
        <?= csrf_field() ?><input type="hidden" name="accion" value="todos"><input type="hidden" name="fecha" value="<?= e($fecha) ?>">
        <button class="btn-outline btn-sm" type="submit">Marcar presentes a los programados</button>
      </form>
    <?php endif; ?>
  </h2>
  <?php if (!$plan): ?>
    <p class="muted">No hay personal activo en esta área.</p>
  <?php else: ?>
  <form method="post" class="att-form">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar"><input type="hidden" name="fecha" value="<?= e($fecha) ?>">
    <div class="tbl-wrap">
      <table class="tbl att">
        <thead><tr><th>Empleado</th><th>Turno</th><th>Estado</th><th>Entrada</th><th>Salida</th><th>Observación</th><th>Situación</th></tr></thead>
        <tbody>
          <?php foreach ($plan as $r): $uid = (int)$r['id']; $est = estado_turno($r, $fecha); $tSel = (int)($r['a_turno'] ?: $r['turno_id']); ?>
            <tr data-att-row>
              <td><b style="font-weight:500"><?= e($r['nombre'] . ' ' . $r['apellido']) ?></b><br><small class="muted"><?= e($r['area'] ?: 'Sin área') ?> · <?= e($r['cargo']) ?></small></td>
              <td>
                <label class="sr-only" for="t-<?= $uid ?>">Turno de <?= e($r['nombre']) ?></label>
                <select id="t-<?= $uid ?>" name="a[<?= $uid ?>][turno]" class="sm-input">
                  <option value="0">Sin turno</option>
                  <?php foreach ($turnos as $t): ?><option value="<?= $t['id'] ?>"<?= $tSel === (int)$t['id'] ? ' selected' : '' ?>><?= e($t['nombre']) ?> <?= hora($t['hora_inicio']) ?>-<?= hora($t['hora_fin']) ?></option><?php endforeach; ?>
                </select>
              </td>
              <td>
                <label class="sr-only" for="e-<?= $uid ?>">Estado de <?= e($r['nombre']) ?></label>
                <select id="e-<?= $uid ?>" name="a[<?= $uid ?>][estado]" class="sm-input" data-att-estado>
                  <option value="">Sin registro</option>
                  <?php foreach (ESTADOS_ASISTENCIA as $k => $v): if ($futuro && in_array($k, ['presente', 'tarde', 'ausente'], true)) continue; ?><option value="<?= $k ?>"<?= $r['a_estado'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
                </select>
              </td>
              <td><label class="sr-only" for="in-<?= $uid ?>">Entrada</label><input id="in-<?= $uid ?>" class="sm-input" type="time" name="a[<?= $uid ?>][entrada]" value="<?= hora($r['a_entrada']) ?>" data-att-hora<?= $futuro ? ' disabled data-futuro' : '' ?>></td>
              <td><label class="sr-only" for="out-<?= $uid ?>">Salida</label><input id="out-<?= $uid ?>" class="sm-input" type="time" name="a[<?= $uid ?>][salida]" value="<?= hora($r['a_salida']) ?>" data-att-hora<?= $futuro ? ' disabled data-futuro' : '' ?>></td>
              <td><label class="sr-only" for="o-<?= $uid ?>">Observación</label><input id="o-<?= $uid ?>" class="sm-input" name="a[<?= $uid ?>][obs]" value="<?= e($r['a_obs']) ?>" maxlength="255" placeholder="Opcional"></td>
              <td><span class="st st-<?= e($est) ?>"><?= e(estado_turno_txt($est)) ?></span><?php if ($r['a_estado'] === 'tarde'): ?><br><small class="muted"><?= minutos_atraso($r['a_entrada'], $r['hora_inicio']) ?> min tarde</small><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="sticky-actions"><span class="muted" style="font-size:13px;margin-right:auto">Entrada después de <?= TOLERANCIA_MIN ?> min del inicio del turno = atraso automático.</span><button class="btn" type="submit">Guardar asistencia</button></div>
  </form>
  <?php endif; ?>
</section>

<?php else: ?>
<form class="panel toolbar day-nav" method="get" aria-label="Elegir mes" data-autosubmit>
  <input type="hidden" name="vista" value="mes">
  <a class="btn-outline" href="<?= url('admin/asistencia.php?vista=mes&mes=' . $mesAnt . ($areaId ? '&area=' . $areaId : '')) ?>" aria-label="Mes anterior">←</a>
  <div class="field"><label for="mes">Mes</label><input id="mes" name="mes" type="month" value="<?= e($mes) ?>"></div>
  <a class="btn-outline" href="<?= url('admin/asistencia.php?vista=mes&mes=' . $mesSig . ($areaId ? '&area=' . $areaId : '')) ?>" aria-label="Mes siguiente">→</a>
  <div class="field"><label for="area">Área</label><select id="area" name="area"><option value="">Todas</option><?php foreach ($areas as $a): ?><option value="<?= $a['id'] ?>"<?= $areaId === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?></select></div>
  <noscript><button class="btn" type="submit">Ver</button></noscript>
  <p class="day-label"><?= ucfirst($mesesTxt[(int)$ini->format('n') - 1]) ?> de <?= $ini->format('Y') ?></p>
</form>

<section class="panel" aria-labelledby="t-mes">
  <h2 class="panel-h" id="t-mes">Reporte mensual
    <span class="legend" aria-label="Leyenda"><i class="c-P">P</i> Presente <i class="c-A">A</i> Atraso <i class="c-F">F</i> Falta <i class="c-Pe">Pe</i> Permiso <i class="c-V">V</i> Vacaciones <i class="c-x">·</i> Sin marcar</span>
  </h2>
  <div class="tbl-wrap">
    <table class="tbl month">
      <thead>
        <tr>
          <th>Empleado</th>
          <?php for ($d = 1; $d <= $nDias; $d++): $fd = $ini->setDate((int)$ini->format('Y'), (int)$ini->format('n'), $d); ?>
            <th class="<?= $fd->format('Y-m-d') === $hoy ? 'today' : '' ?><?= (int)$fd->format('N') === 7 ? ' sun' : '' ?>"><?= $diasCortos[(int)$fd->format('N')] ?><br><?= $d ?></th>
          <?php endfor; ?>
          <th class="n">Asist.</th><th class="n">Atrasos</th><th class="n">Faltas</th><th class="n">Puntual</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($empleados as $em): $uid = (int)$em['id']; $tot = ['asis' => 0, 'tarde' => 0, 'min' => 0, 'faltas' => 0]; ?>
          <tr>
            <td><b style="font-weight:500"><?= e($em['nombre'] . ' ' . $em['apellido']) ?></b><br><small class="muted"><?= e($em['area'] ?: 'Sin área') ?></small></td>
            <?php for ($d = 1; $d <= $nDias; $d++):
                $fd = $ini->setDate((int)$ini->format('Y'), (int)$ini->format('n'), $d);
                $fs = $fd->format('Y-m-d');
                $s = $reg[$uid][$d] ?? null;
                $cod = '';
                if ($s) {
                    $cod = $codigo[$s['estado']];
                    if (in_array($s['estado'], ['presente', 'tarde'], true)) $tot['asis']++;
                    if ($s['estado'] === 'tarde') { $tot['tarde']++; $tot['min'] += minutos_atraso($s['hora_entrada'], $s['hora_inicio']); }
                    if ($s['estado'] === 'ausente') $tot['faltas']++;
                } elseif (!empty($horario[$uid][(int)$fd->format('N')]) && $fs < $hoy && $fs >= $em['desde']) {
                    $cod = 'x';
                    $tot['faltas']++;
                } ?>
              <td class="cell<?= $fs === $hoy ? ' today' : '' ?>"><?php if ($cod !== ''): ?><a class="c-<?= $cod ?>" href="<?= url('admin/asistencia.php?fecha=' . $fs) ?>" title="<?= e(fecha($fs)) ?>: <?= e($s ? ESTADOS_ASISTENCIA[$s['estado']] . ($s['hora_entrada'] ? ' ' . hora($s['hora_entrada']) : '') : 'Sin marcar') ?>"><?= $cod === 'x' ? '·' : $cod ?></a><?php endif; ?></td>
            <?php endfor; ?>
            <td class="n"><?= $tot['asis'] ?></td>
            <td class="n"><?= $tot['tarde'] ?><?= $tot['min'] ? '<br><small class="muted">' . $tot['min'] . ' min</small>' : '' ?></td>
            <td class="n"><?= $tot['faltas'] ?></td>
            <td class="n"><?= $tot['asis'] ? round(($tot['asis'] - $tot['tarde']) / $tot['asis'] * 100) . '%' : '·' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
