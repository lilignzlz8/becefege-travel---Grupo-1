<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('ventas_dia');

$hoy = date('Y-m-d');
$f = is_string($_GET['fecha'] ?? null) ? $_GET['fecha'] : $hoy;
$dt = DateTimeImmutable::createFromFormat('!Y-m-d', $f);
if (!$dt || $f > $hoy) {
    $dt = new DateTimeImmutable('today');
}
$dia = $dt->format('Y-m-d');
$ini = $dia . ' 00:00:00';
$fin = $dt->modify('+1 day')->format('Y-m-d') . ' 00:00:00';

$compras = q("SELECT c.*, CONCAT(u.nombre, ' ', u.apellido) AS cliente, u.email AS cliente_email,
                     (SELECT SUM(d.cantidad) FROM compra_detalle d WHERE d.compra_id = c.id) AS viajeros,
                     (SELECT GROUP_CONCAT(CONCAT(d.descripcion, ' × ', d.cantidad) SEPARATOR '||') FROM compra_detalle d WHERE d.compra_id = c.id) AS paquetes
              FROM compras c JOIN usuarios u ON u.id = c.usuario_id
              WHERE c.creado_en >= ? AND c.creado_en < ? ORDER BY c.creado_en DESC", [$ini, $fin])->fetchAll();

// Exportar el día a CSV (Excel)
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ventas-' . $dia . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Hora', 'Comprobante', 'Cliente', 'Correo', 'Paquetes', 'Viajeros', 'Método', 'Estado', 'Subtotal', 'IVA', 'Total'], ';');
    foreach ($compras as $c) {
        fputcsv($out, [substr($c['creado_en'], 11, 5), $c['numero'], $c['cliente'], $c['cliente_email'], str_replace('||', ' | ', (string)$c['paquetes']),
            (int)$c['viajeros'], $c['metodo_pago'], $c['estado'], number_format((float)$c['subtotal'], 2, ',', ''), number_format((float)$c['iva'], 2, ',', ''), number_format((float)$c['total'], 2, ',', '')], ';');
    }
    exit;
}

$validas = array_filter($compras, fn($c) => $c['estado'] !== 'anulada');
$kpi = [
    'paquetes'  => array_sum(array_map(fn($c) => (int)$c['viajeros'], $validas)),
    'compras'   => count($validas),
    'anuladas'  => count($compras) - count($validas),
    'cobrado'   => array_sum(array_map(fn($c) => $c['estado'] === 'pagada' ? (float)$c['total'] : 0, $compras)),
    'pendiente' => array_sum(array_map(fn($c) => $c['estado'] === 'pendiente' ? (float)$c['total'] : 0, $compras)),
];
$porPaquete = q("SELECT d.paquete_id, MIN(d.descripcion) AS nombre, p.slug, SUM(d.cantidad) AS viajeros, SUM(d.total) AS importe, COUNT(DISTINCT c.id) AS compras
                 FROM compra_detalle d JOIN compras c ON c.id = d.compra_id LEFT JOIN paquetes p ON p.id = d.paquete_id
                 WHERE c.creado_en >= ? AND c.creado_en < ? AND c.estado <> 'anulada'
                 GROUP BY d.paquete_id, p.slug ORDER BY viajeros DESC, importe DESC", [$ini, $fin])->fetchAll();
$registros = q("SELECT u.id, u.nombre, u.apellido, u.email, u.telefono, u.ciudad, u.creado_en,
                       (SELECT COUNT(*) FROM compras c WHERE c.usuario_id = u.id) AS compras
                FROM usuarios u WHERE u.rol = 'cliente' AND u.creado_en >= ? AND u.creado_en < ? ORDER BY u.creado_en DESC", [$ini, $fin])->fetchAll();

// Últimos 14 días hasta la fecha elegida
$serie = [];
for ($i = 13; $i >= 0; $i--) {
    $serie[$dt->modify("-$i day")->format('Y-m-d')] = ['compras' => 0, 'paquetes' => 0, 'total' => 0.0, 'registros' => 0];
}
$desde14 = array_key_first($serie) . ' 00:00:00';
foreach (q("SELECT DATE(c.creado_en) d, COUNT(DISTINCT c.id) n, SUM(c.total) t FROM compras c
            WHERE c.creado_en >= ? AND c.creado_en < ? AND c.estado <> 'anulada' GROUP BY d", [$desde14, $fin])->fetchAll() as $r) {
    $serie[$r['d']]['compras'] = (int)$r['n'];
    $serie[$r['d']]['total'] = (float)$r['t'];
}
foreach (q("SELECT DATE(c.creado_en) d, SUM(dd.cantidad) v FROM compras c JOIN compra_detalle dd ON dd.compra_id = c.id
            WHERE c.creado_en >= ? AND c.creado_en < ? AND c.estado <> 'anulada' GROUP BY d", [$desde14, $fin])->fetchAll() as $r) {
    $serie[$r['d']]['paquetes'] = (int)$r['v'];
}
foreach (q("SELECT DATE(creado_en) d, COUNT(*) n FROM usuarios WHERE rol = 'cliente' AND creado_en >= ? AND creado_en < ? GROUP BY d", [$desde14, $fin])->fetchAll() as $r) {
    $serie[$r['d']]['registros'] = (int)$r['n'];
}
$maxSerie = max(1, ...array_values(array_map(fn($s) => $s["total"], $serie)));
$diasTxt = ['', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'];

$ant = $dt->modify('-1 day')->format('Y-m-d');
$sig = $dt->modify('+1 day')->format('Y-m-d');
$esHoy = $dia === $hoy;

$titulo = $esHoy ? 'Ventas de hoy' : 'Ventas del ' . fecha($dia);
$seccion = 'ventas_dia';
$accionTop = '<a class="btn-outline" href="' . url('admin/ventas-dia.php?fecha=' . $dia . '&csv=1') . '">Exportar CSV</a>';
require __DIR__ . '/_header.php';
?>
<form class="panel toolbar day-nav" method="get" aria-label="Elegir día" data-autosubmit>
  <a class="btn-outline" href="<?= url('admin/ventas-dia.php?fecha=' . $ant) ?>" aria-label="Día anterior">←</a>
  <div class="field"><label for="fecha">Día</label><input id="fecha" name="fecha" type="date" value="<?= e($dia) ?>" max="<?= $hoy ?>"></div>
  <?php if (!$esHoy): ?>
    <a class="btn-outline" href="<?= url('admin/ventas-dia.php?fecha=' . $sig) ?>" aria-label="Día siguiente">→</a>
    <a class="btn-outline" href="<?= url('admin/ventas-dia.php') ?>">Hoy</a>
  <?php endif; ?>
  <noscript><button class="btn" type="submit">Ver</button></noscript>
  <p class="day-label"><?= e(DIAS_SEMANA[(int)$dt->format('N')]) ?>, <?= e(fecha($dia)) ?></p>
</form>

<section class="kpis" aria-label="Indicadores del día">
  <div class="kpi"><span>Paquetes vendidos</span><b><?= $kpi['paquetes'] ?></b><small>Cupos de viajero en <?= $kpi['compras'] ?> <?= $kpi['compras'] === 1 ? 'compra' : 'compras' ?></small></div>
  <div class="kpi"><span>Compras</span><b><?= $kpi['compras'] ?></b><small><?= $kpi['anuladas'] ? $kpi['anuladas'] . ' anulada' . ($kpi['anuladas'] > 1 ? 's' : '') . ' (no cuentan)' : 'Sin anulaciones' ?></small></div>
  <div class="kpi"><span>Cobrado</span><b><?= dinero($kpi['cobrado'], false) ?></b><small><?= dinero($kpi['pendiente']) ?> por verificar</small></div>
  <div class="kpi"><span>Usuarios registrados</span><b><?= count($registros) ?></b><small>Clientes nuevos del día</small></div>
</section>

<section class="panel" aria-labelledby="t-compras">
  <h2 class="panel-h" id="t-compras">Qué se compró y quién lo compró</h2>
  <?php if (!$compras): ?>
    <p class="muted">No hubo compras este día.</p>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Hora</th><th>Comprobante</th><th>Cliente</th><th>Paquetes</th><th>Pago</th><th>Estado</th><th class="n">Total</th></tr></thead>
        <tbody>
          <?php foreach ($compras as $c): ?>
            <tr<?= $c['estado'] === 'anulada' ? ' class="muted-row"' : '' ?>>
              <td><?= e(substr($c['creado_en'], 11, 5)) ?></td>
              <td><a class="link" href="<?= url('admin/compra.php?id=' . $c['id']) ?>"><?= e($c['numero']) ?></a></td>
              <td><a class="link" href="<?= url('admin/cliente.php?id=' . $c['usuario_id']) ?>"><?= e($c['cliente']) ?></a><br><small class="muted"><?= e($c['cliente_email']) ?></small></td>
              <td><?= implode('<br>', array_map('e', explode('||', (string)$c['paquetes']))) ?></td>
              <td><?= e(ucfirst($c['metodo_pago'])) ?></td>
              <td><span class="badge <?= e($c['estado']) ?>"><?= e(ucfirst($c['estado'])) ?></span></td>
              <td class="n"><?= dinero($c['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="cols">
  <section class="panel" aria-labelledby="t-paq">
    <h2 id="t-paq">Paquetes del día</h2>
    <?php if (!$porPaquete): ?>
      <p class="muted">Sin paquetes vendidos.</p>
    <?php else: $maxP = max(1, ...array_map(fn($r) => (int)$r['viajeros'], $porPaquete)); ?>
      <div class="bars">
        <?php foreach ($porPaquete as $i => $r): ?>
          <div class="bar">
            <span><?= e(preg_replace('/\s*\(.*\)$/', '', (string)$r['nombre'])) ?></span>
            <span class="track" aria-hidden="true"><span class="fill" style="width:<?= round($r['viajeros'] / $maxP * 100) ?>%;animation-delay:<?= $i * 0.08 ?>s"></span></span>
            <span class="v"><?= (int)$r['viajeros'] ?> · <?= dinero($r['importe'], false) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="t-reg">
    <h2 id="t-reg">Usuarios registrados</h2>
    <?php if (!$registros): ?>
      <p class="muted">Nadie se registró este día.</p>
    <?php else: ?>
      <ul class="people">
        <?php foreach ($registros as $r): ?>
          <li>
            <span class="ini" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['nombre'], 0, 1) . mb_substr($r['apellido'], 0, 1))) ?></span>
            <span><a class="link" href="<?= url('admin/cliente.php?id=' . $r['id']) ?>"><?= e($r['nombre'] . ' ' . $r['apellido']) ?></a><small><?= e($r['email']) ?><?= $r['ciudad'] ? ' · ' . e($r['ciudad']) : '' ?></small></span>
            <small class="when"><?= e(substr($r['creado_en'], 11, 5)) ?><br><?= (int)$r['compras'] ? (int)$r['compras'] . ' compra' . ((int)$r['compras'] > 1 ? 's' : '') : 'sin compras' ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="panel" aria-labelledby="t-14">
  <h2 id="t-14">Últimos 14 días</h2>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Día</th><th class="n">Compras</th><th class="n">Paquetes</th><th class="n">Registros</th><th style="width:34%">Ventas</th><th class="n">Total</th></tr></thead>
      <tbody>
        <?php foreach (array_reverse($serie, true) as $d => $s): $dd = new DateTimeImmutable($d); ?>
          <tr<?= $d === $dia ? ' class="row-on"' : '' ?>>
            <td><a class="link" href="<?= url('admin/ventas-dia.php?fecha=' . $d) ?>"><?= $diasTxt[(int)$dd->format('N')] ?> <?= e(fecha($d)) ?></a></td>
            <td class="n"><?= $s['compras'] ?: '·' ?></td>
            <td class="n"><?= $s['paquetes'] ?: '·' ?></td>
            <td class="n"><?= $s['registros'] ?: '·' ?></td>
            <td><span class="mini-bar" aria-hidden="true"><i style="width:<?= round($s['total'] / $maxSerie * 100, 1) ?>%"></i></span></td>
            <td class="n"><?= $s['total'] ? dinero($s['total']) : '·' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
