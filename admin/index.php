<?php
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/rrhh.php';
$yo = requiere_permiso('dashboard');

// Solo cuentan como ventas las compras pagadas
$ventas = q("SELECT COALESCE(SUM(total),0) total, COUNT(*) n FROM compras WHERE estado = 'pagada'")->fetch();
$pendientes = q("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM compras WHERE estado = 'pendiente'")->fetch();
$totalCompras = (int)q('SELECT COUNT(*) FROM compras')->fetchColumn();
$clientesNuevos = (int)q("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente' AND creado_en >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
$clientesTotal = (int)q("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn();
$ventasMes = (float)q("SELECT COALESCE(SUM(total),0) FROM compras WHERE estado = 'pagada' AND creado_en >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetchColumn();

$porCategoria = q("SELECT c.nombre, COALESCE(SUM(CASE WHEN co.id IS NOT NULL THEN d.total END),0) AS total
                   FROM categorias c
                   LEFT JOIN paquetes p ON p.categoria_id = c.id
                   LEFT JOIN compra_detalle d ON d.paquete_id = p.id
                   LEFT JOIN compras co ON co.id = d.compra_id AND co.estado = 'pagada'
                   GROUP BY c.id ORDER BY total DESC")->fetchAll();
$maxCat = max(1, ...array_map(fn($r) => (float)$r['total'], $porCategoria ?: [['total' => 1]]));

$meses = [];
for ($i = 5; $i >= 0; $i--) {
    $meses[date('Y-m', strtotime("first day of -$i month"))] = 0.0;
}
foreach (q("SELECT DATE_FORMAT(creado_en, '%Y-%m') m, SUM(total) t FROM compras WHERE estado = 'pagada' AND creado_en >= ? GROUP BY m", [array_key_first($meses) . '-01'])->fetchAll() as $r) {
    if (isset($meses[$r['m']])) {
        $meses[$r['m']] = (float)$r['t'];
    }
}
$maxMes = max(1, ...array_values($meses));
$nomMes = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

$recientes = q("SELECT c.id, c.usuario_id, c.numero, c.total, c.estado, c.metodo_pago, c.creado_en, CONCAT(u.nombre, ' ', u.apellido) cliente
                FROM compras c JOIN usuarios u ON u.id = c.usuario_id ORDER BY c.creado_en DESC LIMIT 6")->fetchAll();
$top = q("SELECT p.nombre, SUM(d.cantidad) viajeros FROM compra_detalle d JOIN paquetes p ON p.id = d.paquete_id JOIN compras c ON c.id = d.compra_id
          WHERE c.estado <> 'anulada' GROUP BY p.id ORDER BY viajeros DESC LIMIT 5")->fetchAll();

$hoyV = q("SELECT COUNT(DISTINCT c.id) n, COALESCE(SUM(d.cantidad),0) v FROM compras c JOIN compra_detalle d ON d.compra_id = c.id
           WHERE c.creado_en >= CURDATE() AND c.estado <> 'anulada'")->fetch();
$hoyT = (float)q("SELECT COALESCE(SUM(total),0) FROM compras WHERE creado_en >= CURDATE() AND estado <> 'anulada'")->fetchColumn();
$solPend = (int)q("SELECT COUNT(*) FROM solicitudes_cancelacion WHERE estado = 'pendiente'")->fetchColumn();
$porAtender = q("(SELECT 'sol' tipo, s.creado_en f, c.id, c.numero, CONCAT(u.nombre, ' ', u.apellido) cliente, s.motivo detalle, c.total
                  FROM solicitudes_cancelacion s JOIN compras c ON c.id = s.compra_id JOIN usuarios u ON u.id = s.usuario_id WHERE s.estado = 'pendiente')
                 UNION ALL
                 (SELECT 'pago', c.creado_en, c.id, c.numero, CONCAT(u.nombre, ' ', u.apellido), CONCAT(c.metodo_pago, ' · ', COALESCE(c.banco, '')), c.total
                  FROM compras c JOIN usuarios u ON u.id = c.usuario_id WHERE c.estado = 'pendiente')
                 ORDER BY f LIMIT 6")->fetchAll();
$equipo = plantilla_del_dia(date('Y-m-d'));
$deTurno = array_values(array_filter($equipo, 'de_turno_ahora'));
$programadosHoy = count(array_filter($equipo, fn($r) => $r['turno_id']));

$titulo = 'Hola, ' . $yo['nombre'];
$seccion = 'dashboard';
require __DIR__ . '/_header.php';
?>
<section class="kpis" aria-label="Indicadores">
  <div class="kpi"><span>Ventas totales</span><b><?= dinero($ventas['total']) ?></b><small><?= dinero($ventasMes) ?> este mes</small></div>
  <div class="kpi"><span>Número de compras</span><b><?= $totalCompras ?></b><small><?= (int)$ventas['n'] ?> pagadas · <?= (int)$pendientes['n'] ?> por verificar</small></div>
  <a class="kpi kpi-link" href="<?= url(puede('ventas_dia') ? 'admin/ventas-dia.php' : 'admin/compras.php') ?>"><span>Paquetes vendidos hoy</span><b><?= (int)$hoyV['v'] ?></b><small><?= (int)$hoyV['n'] ?> compras · <?= dinero($hoyT) ?></small></a>
  <div class="kpi"><span>Clientes nuevos (30 días)</span><b><?= $clientesNuevos ?></b><small><?= $clientesTotal ?> clientes registrados</small></div>
  <a class="kpi kpi-link" href="<?= url('admin/cancelaciones.php') ?>"><span>Por atender</span><b><?= $solPend + (int)$pendientes['n'] ?></b><small><?= $solPend ?> <?= $solPend === 1 ? 'cancelación' : 'cancelaciones' ?> · <?= (int)$pendientes['n'] ?> <?= (int)$pendientes['n'] === 1 ? 'pago' : 'pagos' ?> (<?= dinero($pendientes['t'], false) ?>)</small></a>
</section>

<?php require __DIR__ . '/_marcaje.php'; ?>

<div class="cols">
  <section class="panel" aria-labelledby="t-turno">
    <h2 class="panel-h" id="t-turno">De turno ahora <?php if (puede('asistencia')): ?><a class="link" href="<?= url('admin/asistencia.php') ?>">Asistencia</a><?php endif; ?></h2>
    <?php if (!$deTurno): ?>
      <p class="muted"><?= date('H') >= 18 || date('H') < 8 ? 'Fuera del horario de atención (8:00 a 18:00).' : 'Nadie ha marcado entrada todavía.' ?> <?= $programadosHoy ?> personas programadas hoy.</p>
    <?php else: ?>
      <ul class="on-duty">
        <?php foreach ($deTurno as $r): ?>
          <li>
            <span class="ini" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['nombre'], 0, 1) . mb_substr($r['apellido'], 0, 1))) ?><i class="dot"></i></span>
            <span><b><?= e($r['nombre'] . ' ' . $r['apellido']) ?></b><small><?= e($r['cargo'] ?: $r['area']) ?> · <?= e($r['turno'] ?? 'Sin turno') ?></small></span>
            <small class="when">Desde <?= hora($r['a_entrada']) ?><?= $r['hora_fin'] ? '<br>hasta ' . hora($r['hora_fin']) : '' ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <section class="panel" aria-labelledby="t-pend">
    <h2 class="panel-h" id="t-pend">Por atender <a class="link" href="<?= url('admin/cancelaciones.php') ?>">Ver todo</a></h2>
    <?php if (!$porAtender): ?>
      <p class="muted">Sin solicitudes ni pagos pendientes.</p>
    <?php else: ?>
      <ul class="todo">
        <?php foreach ($porAtender as $p): ?>
          <li>
            <span class="pill-s<?= $p['tipo'] === 'sol' ? ' on' : '' ?>"><?= $p['tipo'] === 'sol' ? 'Cancelar' : 'Verificar pago' ?></span>
            <span><a class="link" href="<?= url('admin/compra.php?id=' . $p['id']) ?>"><?= e($p['numero']) ?></a> · <?= e($p['cliente']) ?><small><?= e(ucfirst($p['detalle'])) ?> · <?= e(fecha($p['f'], true)) ?></small></span>
            <b><?= dinero($p['total'], false) ?></b>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<div class="cols">
  <section class="panel" aria-labelledby="t-cat">
    <h2 id="t-cat">Ventas por categoría <small class="muted" style="font-size:13px;letter-spacing:0">sin IVA</small></h2>
    <div class="bars" role="list">
      <?php foreach ($porCategoria as $i => $r): ?>
        <div class="bar" role="listitem">
          <span><?= e($r['nombre']) ?></span>
          <span class="track" aria-hidden="true"><span class="fill" style="width:<?= round((float)$r['total'] / $maxCat * 100, 1) ?>%;animation-delay:<?= $i * 0.08 ?>s"></span></span>
          <span class="v"><?= dinero($r['total'], false) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="panel" aria-labelledby="t-mes">
    <h2 id="t-mes">Ventas de los últimos 6 meses</h2>
    <div class="vbars" role="list">
      <?php $i = 0; foreach ($meses as $m => $v): ?>
        <div role="listitem" aria-label="<?= $nomMes[(int)substr($m, 5) - 1] ?>: <?= dinero($v) ?>"><span><?= $v ? '$' . number_format($v / 1000, 1, ',', '.') . 'k' : '' ?></span><i style="height:<?= max(2, round($v / $maxMes * 100)) ?>%;animation-delay:<?= $i++ * 0.07 ?>s"></i></div>
      <?php endforeach; ?>
    </div>
    <div class="vlabels" aria-hidden="true"><?php foreach ($meses as $m => $v): ?><span><?= $nomMes[(int)substr($m, 5) - 1] ?></span><?php endforeach; ?></div>
  </section>
</div>

<div class="cols">
  <section class="panel">
    <h2 class="panel-h">Compras recientes <a class="link" href="<?= url('admin/compras.php') ?>">Ver todas</a></h2>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Comprobante</th><th>Cliente</th><th>Fecha</th><th>Estado</th><th class="n">Total</th></tr></thead>
        <tbody>
          <?php foreach ($recientes as $c): ?>
            <tr>
              <td><a class="link" href="<?= url('admin/compra.php?id=' . $c['id']) ?>"><?= e($c['numero']) ?></a></td>
              <td><a class="link" href="<?= url('admin/cliente.php?id=' . $c['usuario_id']) ?>"><?= e($c['cliente']) ?></a></td>
              <td><?= e(fecha($c['creado_en'])) ?></td>
              <td><span class="badge <?= e($c['estado']) ?>"><?= e(ucfirst($c['estado'])) ?></span></td>
              <td class="n"><?= dinero($c['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <section class="panel">
    <h2>Paquetes más vendidos</h2>
    <div class="bars">
      <?php $maxTop = max(1, ...array_map(fn($r) => (int)$r['viajeros'], $top ?: [['viajeros' => 1]])); foreach ($top as $i => $r): ?>
        <div class="bar">
          <span><?= e($r['nombre']) ?></span>
          <span class="track" aria-hidden="true"><span class="fill" style="width:<?= round($r['viajeros'] / $maxTop * 100) ?>%;animation-delay:<?= $i * 0.08 ?>s"></span></span>
          <span class="v"><?= (int)$r['viajeros'] ?> viajeros</span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
