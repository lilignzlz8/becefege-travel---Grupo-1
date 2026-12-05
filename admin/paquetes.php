<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('paquetes');

/* ---------- Acciones: ocultar/mostrar, destacar, eliminar ---------- */
if (es_post()) {
    csrf_verificar();
    $id = (int)($_POST['id'] ?? 0);
    $p = q('SELECT * FROM paquetes WHERE id = ?', [$id])->fetch();
    if ($p) {
        switch (post('accion', 20)) {
            case 'visible':
                q('UPDATE paquetes SET visible = 1 - visible WHERE id = ?', [$id]);
                flash('ok', '“' . $p['nombre'] . '” ahora está ' . ($p['visible'] ? 'oculto en el sitio.' : 'visible en el sitio.'));
                break;
            case 'destacado':
                q('UPDATE paquetes SET destacado = 1 - destacado WHERE id = ?', [$id]);
                flash('ok', '“' . $p['nombre'] . '” ' . ($p['destacado'] ? 'ya no aparece en portada.' : 'aparecerá en la portada.'));
                break;
            case 'eliminar':
                // Las compras conservan la descripción del paquete (compra_detalle.paquete_id queda en NULL)
                $fotos = q('SELECT archivo FROM paquete_fotos WHERE paquete_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
                q('DELETE FROM paquetes WHERE id = ?', [$id]);
                borrar_subida($p['imagen']);
                foreach ($fotos as $f) {
                    borrar_subida($f);
                }
                flash('ok', 'Eliminaste “' . $p['nombre'] . '”. Las compras anteriores conservan su detalle.');
                break;
        }
    }
    redirigir('admin/paquetes.php' . (!empty($_POST['volver_qs']) ? '?' . preg_replace('/[^\w=&%.-]/', '', (string)$_POST['volver_qs']) : ''));
}

$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$buscar = mb_substr($g('q'), 0, 80);
$cat = (int)$g('cat');
$vis = in_array($g('vis'), ['1', '0'], true) ? $g('vis') : '';
$categorias = q('SELECT c.id, c.nombre, t.nombre tipo FROM categorias c JOIN tipos_servicio t ON t.id = c.tipo_servicio_id ORDER BY t.id, c.orden, c.nombre')->fetchAll();

$sql = "SELECT p.*, c.nombre AS categoria, t.nombre AS tipo,
               (SELECT COALESCE(SUM(d.cantidad),0) FROM compra_detalle d WHERE d.paquete_id = p.id) AS vendidos
        FROM paquetes p JOIN categorias c ON c.id = p.categoria_id JOIN tipos_servicio t ON t.id = p.tipo_servicio_id WHERE 1 = 1";
$params = [];
if ($buscar !== '') {
    $sql .= ' AND (p.nombre LIKE ? OR p.destino LIKE ?)';
    $like = '%' . addcslashes($buscar, '%_\\') . '%';
    array_push($params, $like, $like);
}
if ($cat) {
    $sql .= ' AND p.categoria_id = ?';
    $params[] = $cat;
}
if ($vis !== '') {
    $sql .= ' AND p.visible = ?';
    $params[] = (int)$vis;
}
$paquetes = q($sql . ' ORDER BY c.orden, p.nombre', $params)->fetchAll();
$qs = http_build_query(array_filter(['q' => $buscar, 'cat' => $cat ?: '', 'vis' => $vis], fn($v) => $v !== ''));

$titulo = 'Paquetes';
$seccion = 'paquetes';
$accionTop = '<a class="btn" href="' . url('admin/paquete-form.php') . '">+ Nuevo paquete</a>';
require __DIR__ . '/_header.php';
?>
<form class="panel toolbar" method="get" aria-label="Filtrar paquetes">
  <div class="field grow"><label for="q">Buscar</label><input id="q" name="q" type="search" value="<?= e($buscar) ?>" placeholder="Nombre o destino"></div>
  <div class="field"><label for="cat">Categoría</label>
    <select id="cat" name="cat"><option value="">Todas</option><?php foreach ($categorias as $c): ?><option value="<?= $c['id'] ?>"<?= $cat === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="vis">Visibilidad</label>
    <select id="vis" name="vis"><option value="">Todos</option><option value="1"<?= $vis === '1' ? ' selected' : '' ?>>Visibles</option><option value="0"<?= $vis === '0' ? ' selected' : '' ?>>Ocultos</option></select></div>
  <button class="btn" type="submit">Filtrar</button>
  <?php if ($qs): ?><a class="btn-outline" href="<?= url('admin/paquetes.php') ?>">Limpiar</a><?php endif; ?>
</form>

<section class="panel">
  <h2 class="panel-h"><?= count($paquetes) ?> paquetes</h2>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th><span class="sr-only">Foto</span></th><th>Paquete</th><th>Categoría</th><th>Duración</th><th class="n">Precio</th><th class="n">Vendidos</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($paquetes as $p): ?>
          <tr<?= $p['visible'] ? '' : ' class="muted-row"' ?>>
            <td><img class="thumb" src="<?= e(img_sm($p['imagen'])) ?>" alt="" loading="lazy"></td>
            <td><b style="font-weight:500"><?= e($p['nombre']) ?></b><br><small class="muted"><?= e($p['destino']) ?></small></td>
            <td><?= e($p['categoria']) ?><br><small class="muted"><?= e($p['tipo']) ?></small></td>
            <td><?= (int)$p['dias'] ?>D / <?= (int)$p['noches'] ?>N</td>
            <td class="n"><?= dinero($p['precio']) ?></td>
            <td class="n"><?= (int)$p['vendidos'] ?></td>
            <td>
              <span class="pill-s <?= $p['visible'] ? 'on' : 'off' ?>"><?= $p['visible'] ? 'Visible' : 'Oculto' ?></span>
              <?php if ($p['destacado']): ?><span class="pill-s">Portada</span><?php endif; ?>
            </td>
            <td><div class="row-actions">
              <a class="btn-outline btn-sm" href="<?= url('admin/paquete-form.php?id=' . $p['id']) ?>">Editar</a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="visible"><input type="hidden" name="volver_qs" value="<?= e($qs) ?>"><button class="btn-outline btn-sm" type="submit"><?= $p['visible'] ? 'Ocultar' : 'Mostrar' ?></button></form>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="destacado"><input type="hidden" name="volver_qs" value="<?= e($qs) ?>"><button class="btn-outline btn-sm" type="submit" aria-label="<?= $p['destacado'] ? 'Quitar de portada' : 'Destacar en portada' ?>"><?= $p['destacado'] ? '★' : '☆' ?></button></form>
              <form method="post" data-confirm="Se eliminará “<?= e($p['nombre']) ?>” y sus fotos. Las compras anteriores conservan su detalle. Si solo quieres retirarlo del sitio, usa Ocultar." data-confirm-title="¿Eliminar paquete?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="volver_qs" value="<?= e($qs) ?>"><button class="btn btn-sm" type="submit">Eliminar</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
