<?php
/** Utilidades de Recursos Humanos: turnos, horarios y asistencia. Requiere includes/app.php. */

/**
 * Personal activo con su turno programado y su registro de asistencia para una fecha.
 * Cada fila trae: id, nombre, apellido, rol, cargo, area, turno_id, turno, hora_inicio, hora_fin, y los campos a_* de asistencia.
 */
function plantilla_del_dia(string $fecha, ?int $areaId = null): array
{
    $dia = (int)(new DateTimeImmutable($fecha))->format('N');
    $sql = "SELECT u.id, u.nombre, u.apellido, u.rol, u.cargo, u.area_id, a.nombre AS area,
                   h.turno_id, t.nombre AS turno, t.hora_inicio, t.hora_fin,
                   s.id AS a_id, s.estado AS a_estado, s.hora_entrada AS a_entrada, s.hora_salida AS a_salida, s.observacion AS a_obs, s.turno_id AS a_turno
            FROM usuarios u
            LEFT JOIN areas a ON a.id = u.area_id
            LEFT JOIN horarios h ON h.usuario_id = u.id AND h.dia_semana = ?
            LEFT JOIN turnos t ON t.id = h.turno_id
            LEFT JOIN asistencias s ON s.usuario_id = u.id AND s.fecha = ?
            WHERE u.rol <> 'cliente' AND u.activo = 1 AND DATE(u.creado_en) <= ?";
    $params = [$dia, $fecha, $fecha];
    if ($areaId) {
        $sql .= ' AND u.area_id = ?';
        $params[] = $areaId;
    }
    return q($sql . ' ORDER BY a.nombre IS NULL, a.nombre, t.hora_inicio IS NULL, t.hora_inicio, u.nombre', $params)->fetchAll();
}

/** Estado calculado de una fila de plantilla_del_dia() en este momento. */
function estado_turno(array $r, string $fecha): string
{
    if ($r['a_estado']) {
        if (in_array($r['a_estado'], ['presente', 'tarde'], true)) {
            if ($r['a_salida']) {
                return 'salio';
            }
            return turno_terminado($r, $fecha) ? 'sin_salida' : 'en_turno';
        }
        return $r['a_estado'];
    }
    if (!$r['turno_id']) {
        return 'libre';
    }
    $hoy = date('Y-m-d');
    if ($fecha < $hoy || ($fecha === $hoy && date('H:i:s') > $r['hora_fin'])) {
        return 'sin_marcar';
    }
    if ($fecha === $hoy && date('H:i:s') >= $r['hora_inicio']) {
        return 'sin_marcar';
    }
    return 'programado';
}

function estado_turno_txt(string $e): string
{
    return [
        'en_turno' => 'En turno', 'salio' => 'Salió', 'sin_salida' => 'Sin salida marcada', 'sin_marcar' => 'Sin marcar', 'programado' => 'Programado',
        'libre' => 'Día libre', 'ausente' => 'Falta', 'permiso' => 'Permiso', 'vacaciones' => 'Vacaciones',
    ][$e] ?? ucfirst($e);
}

/** El turno ya terminó (con una hora de margen para horas extra). */
function turno_terminado(array $r, string $fecha): bool
{
    if ($fecha < date('Y-m-d')) {
        return true;
    }
    if ($fecha > date('Y-m-d') || !$r['hora_fin']) {
        return false;
    }
    return date('H:i:s') > date('H:i:s', strtotime('2000-01-01 ' . $r['hora_fin'] . ' +60 minutes'));
}

/** ¿Está trabajando en este momento? (hoy marcó entrada, no marcó salida y su turno no ha terminado) */
function de_turno_ahora(array $r): bool
{
    return in_array($r['a_estado'], ['presente', 'tarde'], true) && !$r['a_salida'] && !turno_terminado($r, date('Y-m-d'));
}

/** Estado (presente / tarde) según la hora de entrada y el inicio del turno. */
function estado_por_entrada(?string $entrada, ?string $inicio): string
{
    if (!$entrada || !$inicio) {
        return 'presente';
    }
    $limite = (new DateTimeImmutable('2000-01-01 ' . $inicio))->modify('+' . TOLERANCIA_MIN . ' minutes')->format('H:i:s');
    return $entrada > $limite ? 'tarde' : 'presente';
}

function minutos_atraso(?string $entrada, ?string $inicio): int
{
    if (!$entrada || !$inicio || $entrada <= $inicio) {
        return 0;
    }
    return intdiv(strtotime('2000-01-01 ' . $entrada) - strtotime('2000-01-01 ' . $inicio), 60);
}
