<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('clientes');

$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$esFecha = fn(string $f): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);
$desde = $esFecha($g('desde')) ? $g('desde') : '';
$hasta = $esFecha($g('hasta')) ? $g('hasta') : '';
$buscar = mb_substr($g('q'), 0, 80);

$sql = "SELECT u.*, COUNT(c.id) AS compras, COALESCE(SUM(CASE WHEN c.estado = 'pagada' THEN c.total END),0) AS gastado
        FROM usuarios u LEFT JOIN compras c ON c.usuario_id = u.id
        WHERE u.rol = 'cliente'";
$params = [];
if ($desde) {
    $sql .= ' AND u.creado_en >= ?';
    $params[] = $desde . ' 00:00:00';
}
if ($hasta) {
    $sql .= ' AND u.creado_en <= ?';
    $params[] = $hasta . ' 23:59:59';
}
if ($buscar !== '') {
    $sql .= " AND (CONCAT(u.nombre, ' ', u.apellido) LIKE ? OR u.email LIKE ? OR u.cedula LIKE ?)";
    $like = '%' . addcslashes($buscar, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' GROUP BY u.id ORDER BY u.creado_en DESC';
$clientes = q($sql, $params)->fetchAll();

$titulo = 'Clientes registrados';
$accionTop = puede('ventas_dia') ? '<a class="btn-outline" href="' . url('admin/ventas-dia.php') . '">Registros de hoy</a>' : '';
$seccion = 'clientes';
require __DIR__ . '/_header.php';
?>
<form class="panel toolbar" method="get" aria-label="Filtrar clientes">
  <div class="field grow"><label for="q">Buscar</label><input id="q" name="q" type="search" value="<?= e($buscar) ?>" placeholder="Nombre, correo o cédula"></div>
  <div class="field"><label for="desde">Registrados desde</label><input id="desde" name="desde" type="date" value="<?= e($desde) ?>"></div>
  <div class="field"><label for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" value="<?= e($hasta) ?>"></div>
  <button class="btn" type="submit">Filtrar</button>
  <?php if ($desde || $hasta || $buscar): ?><a class="btn-outline" href="<?= url('admin/clientes.php') ?>">Limpiar</a><?php endif; ?>
</form>

<section class="panel">
  <h2 class="panel-h"><?= count($clientes) ?> <?= count($clientes) === 1 ? 'cliente' : 'clientes' ?><?= $desde || $hasta ? ' en el rango' : '' ?></h2>
  <?php if (!$clientes): ?>
    <p class="muted">No hay clientes que coincidan con el filtro.</p>
  <?php else: ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Cliente</th><th>Correo</th><th>Cédula</th><th>Teléfono</th><th>Ciudad</th><th>Registro</th><th class="n">Compras</th><th class="n">Pagado</th></tr></thead>
      <tbody>
        <?php foreach ($clientes as $c): ?>
          <tr<?= $c['activo'] ? '' : ' class="muted-row"' ?>>
            <td><a class="link" href="<?= url('admin/cliente.php?id=' . $c['id']) ?>"><?= e($c['nombre'] . ' ' . $c['apellido']) ?></a></td>
            <td><?= e($c['email']) ?></td>
            <td><?= e($c['cedula']) ?></td>
            <td><?= e($c['telefono']) ?></td>
            <td><?= e($c['ciudad']) ?></td>
            <td><?= e(fecha($c['creado_en'])) ?></td>
            <td class="n"><?= (int)$c['compras'] ? '<a class="link" href="' . url('admin/compras.php?cliente=' . $c['id']) . '">' . (int)$c['compras'] . '</a>' : '0' ?></td>
            <td class="n"><?= dinero($c['gastado']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
