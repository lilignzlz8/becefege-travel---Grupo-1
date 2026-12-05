<?php
/** Marcado propio de entrada y salida del personal (desde el resumen o Mi perfil). */
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/rrhh.php';
$yo = requiere_permiso('perfil');

if (!es_post()) {
    redirigir('admin/');
}
csrf_verificar();
$volver = volver_seguro($_POST['volver'] ?? null, 'admin/');
$hoy = date('Y-m-d');
$ahora = date('H:i:s');
$mio = null;
foreach (plantilla_del_dia($hoy) as $r) {
    if ((int)$r['id'] === (int)$yo['id']) {
        $mio = $r;
    }
}
$accion = $_POST['accion'] ?? '';

if (!$mio) {
    flash('error', 'No se encontró tu ficha de empleado.');
} elseif ($accion === 'entrada') {
    if ($mio['a_estado']) {
        flash('info', 'Tu asistencia de hoy ya está registrada (' . (ESTADOS_ASISTENCIA[$mio['a_estado']] ?? $mio['a_estado']) . ').');
    } else {
        $estado = estado_por_entrada($ahora, $mio['hora_inicio']);
        q('INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, hora_entrada, observacion, registrado_por) VALUES (?,?,?,?,?,?,?)',
            [$yo['id'], $hoy, $mio['turno_id'], $estado, $ahora, $mio['turno_id'] ? null : 'Entrada fuera de horario programado', $yo['id']]);
        flash('ok', 'Entrada marcada a las ' . substr($ahora, 0, 5) . ($estado === 'tarde' ? ' con ' . minutos_atraso($ahora, $mio['hora_inicio']) . ' min de atraso.' : '. ¡Buen turno!'));
    }
} elseif ($accion === 'salida') {
    if ($mio['a_salida']) {
        flash('info', 'Ya marcaste tu salida a las ' . hora($mio['a_salida']) . '.');
    } elseif (!in_array($mio['a_estado'], ['presente', 'tarde'], true)) {
        flash('error', 'Primero marca tu entrada.');
    } else {
        q('UPDATE asistencias SET hora_salida = ? WHERE id = ?', [$ahora, $mio['a_id']]);
        flash('ok', 'Salida marcada a las ' . substr($ahora, 0, 5) . '. Hasta mañana.');
    }
}
redirigir($volver);
