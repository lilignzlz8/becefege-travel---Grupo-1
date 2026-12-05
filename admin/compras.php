<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('compras');

$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$esFecha = fn(string $f): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);
$estado = in_array($g('estado'), ['pagada', 'pendiente', 'anulada'], true) ? $g('estado') : '';
$metodo = in_array($g('metodo'), ['tarjeta', 'transferencia', 'deposito'], true) ? $g('metodo') : '';
$desde = $esFecha($g('desde')) ? $g('desde') : '';
$hasta = $esFecha($g('hasta')) ? $g('hasta') : '';
$buscar = mb_substr($g('q'), 0, 80);
$cliente = (int)$g('cliente');

$sql = "SELECT c.*, CONCAT(u.nombre, ' ', u.apellido) AS cliente, u.email,
               (SELECT GROUP_CONCAT(CONCAT(d.descripcion, ' × ', d.cantidad) SEPARATOR '||') FROM compra_detalle d WHERE d.compra_id = c.id) AS productos
        FROM compras c JOIN usuarios u ON u.id = c.usuario_id WHERE 1 = 1";
$params = [];
foreach ([['c.estado = ?', $estado], ['c.metodo_pago = ?', $metodo]] as [$cond, $v]) {
    if ($v !== '') {
        $sql .= " AND $cond";
        $params[] = $v;
    }
}
if ($cliente) {
    $sql .= ' AND c.usuario_id = ?';
    $params[] = $cliente;
}
if ($desde) {
    $sql .= ' AND c.creado_en >= ?';
    $params[] = $desde . ' 00:00:00';
}
if ($hasta) {
    $sql .= ' AND c.creado_en <= ?';
    $params[] = $hasta . ' 23:59:59';
}
if ($buscar !== '') {
    $sql .= " AND (c.numero LIKE ? OR CONCAT(u.nombre, ' ', u.apellido) LIKE ? OR u.email LIKE ?)";
    $like = '%' . addcslashes($buscar, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY c.creado_en DESC';
$compras = q($sql, $params)->fetchAll();
$suma = array_sum(array_map(fn($c) => $c['estado'] === 'pagada' ? (float)$c['total'] : 0, $compras));

$titulo = 'Compras';
$seccion = 'compras';
require __DIR__ . '/_header.php';
?>
<form class="panel toolbar" method="get" aria-label="Filtrar compras">
  <?php if ($cliente): ?><input type="hidden" name="cliente" value="<?= $cliente ?>"><?php endif; ?>
  <div class="field grow"><label for="q">Buscar</label><input id="q" name="q" type="search" value="<?= e($buscar) ?>" placeholder="N.º de comprobante o cliente"></div>
  <div class="field"><label for="estado">Estado</label>
    <select id="estado" name="estado"><option value="">Todos</option><?php foreach (['pagada' => 'Pagada', 'pendiente' => 'Pendiente', 'anulada' => 'Anulada'] as $k => $v): ?><option value="<?= $k ?>"<?= $estado === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="metodo">Método</label>
    <select id="metodo" name="metodo"><option value="">Todos</option><?php foreach (['tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'deposito' => 'Depósito'] as $k => $v): ?><option value="<?= $k ?>"<?= $metodo === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="desde">Desde</label><input id="desde" name="desde" type="date" value="<?= e($desde) ?>"></div>
  <div class="field"><label for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" value="<?= e($hasta) ?>"></div>
  <button class="btn" type="submit">Filtrar</button>
  <?php if ($estado || $metodo || $desde || $hasta || $buscar || $cliente): ?><a class="btn-outline" href="<?= url('admin/compras.php') ?>">Limpiar</a><?php endif; ?>
</form>

<section class="panel">
  <h2 class="panel-h"><?= count($compras) ?> compras <small class="muted" style="font-size:14px;letter-spacing:0">Pagado en la selección: <?= dinero($suma) ?></small></h2>
  <?php if (!$compras): ?>
    <p class="muted">No hay compras con esos filtros.</p>
  <?php else: ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Comprobante</th><th>Cliente</th><th>Productos</th><th>Método de pago</th><th>Fecha</th><th>Estado</th><th class="n">Total</th><th><span class="sr-only">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($compras as $c): ?>
          <tr>
            <td><b style="font-weight:500"><?= e($c['numero']) ?></b></td>
            <td><a class="link" href="<?= url('admin/cliente.php?id=' . $c['usuario_id']) ?>"><?= e($c['cliente']) ?></a><br><small class="muted"><?= e($c['email']) ?></small></td>
            <td><?= implode('<br>', array_map('e', explode('||', (string)$c['productos']))) ?></td>
            <td><?= e(metodo_pago($c)) ?></td>
            <td><?= e(fecha($c['creado_en'], true)) ?></td>
            <td><span class="badge <?= e($c['estado']) ?>"><?= e(ucfirst($c['estado'])) ?></span></td>
            <td class="n"><?= dinero($c['total']) ?></td>
            <td><div class="row-actions">
              <a class="btn-outline btn-sm" href="<?= url('admin/compra.php?id=' . $c['id']) ?>">Detalle</a>
              <a class="btn-outline btn-sm" href="<?= url('comprobante.php?n=' . rawurlencode($c['numero'])) ?>">Comprobante</a>
            </div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
