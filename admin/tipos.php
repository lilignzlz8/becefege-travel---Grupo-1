<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('tipos');

$editar = (int)($_GET['editar'] ?? 0);
$t = ['id' => 0, 'nombre' => '', 'descripcion' => '', 'activo' => 1];
if ($editar) {
    $t = q('SELECT * FROM tipos_servicio WHERE id = ?', [$editar])->fetch() ?: $t;
}
$errores = [];

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $id = (int)($_POST['id'] ?? 0);
    if ($accion === 'eliminar') {
        $n = (int)q('SELECT COUNT(*) FROM categorias WHERE tipo_servicio_id = ?', [$id])->fetchColumn();
        if ($n) {
            flash('error', "No se puede eliminar: el tipo tiene $n categorías. Desactívalo en su lugar.");
        } else {
            q('DELETE FROM tipos_servicio WHERE id = ?', [$id]);
            flash('ok', 'Tipo de servicio eliminado.');
        }
        redirigir('admin/tipos.php');
    }
    if ($accion === 'activo') {
        q('UPDATE tipos_servicio SET activo = 1 - activo WHERE id = ?', [$id]);
        flash('ok', 'Estado del tipo de servicio actualizado. Sus categorías y paquetes se muestran u ocultan en el sitio.');
        redirigir('admin/tipos.php');
    }
    $t = ['id' => $id, 'nombre' => post('nombre', 80), 'descripcion' => post('descripcion', 255), 'activo' => !empty($_POST['activo']) ? 1 : 0];
    $slug = slug($t['nombre']);
    if (mb_strlen($t['nombre']) < 3) $errores['nombre'] = 'El nombre debe tener al menos 3 caracteres.';
    elseif (q('SELECT 1 FROM tipos_servicio WHERE slug = ? AND id <> ?', [$slug, $id])->fetchColumn()) $errores['nombre'] = 'Ya existe un tipo con ese nombre.';
    if (!$errores) {
        if ($id) {
            q('UPDATE tipos_servicio SET nombre = ?, slug = ?, descripcion = ?, activo = ? WHERE id = ?', [$t['nombre'], $slug, $t['descripcion'] ?: null, $t['activo'], $id]);
        } else {
            q('INSERT INTO tipos_servicio (nombre, slug, descripcion, activo) VALUES (?,?,?,?)', [$t['nombre'], $slug, $t['descripcion'] ?: null, $t['activo']]);
        }
        flash('ok', 'Tipo de servicio “' . $t['nombre'] . '” guardado.');
        redirigir('admin/tipos.php');
    }
}
$lista = q('SELECT t.*, (SELECT COUNT(*) FROM categorias c WHERE c.tipo_servicio_id = t.id) categorias,
                   (SELECT COUNT(*) FROM paquetes p WHERE p.tipo_servicio_id = t.id) paquetes
            FROM tipos_servicio t ORDER BY t.id')->fetchAll();

$titulo = 'Tipos de servicio';
$seccion = 'tipos';
require __DIR__ . '/_header.php';
?>
<div class="alert ok" style="background:#fff">Los tipos de servicio agrupan categorías. Hoy se venden paquetes turísticos; para vender hoteles, transporte o seguros, crea o activa el tipo, agrégale categorías y carga sus productos desde Paquetes. No hace falta tocar código.</div>
<div class="cols">
  <section class="panel">
    <h2><?= count($lista) ?> tipos de servicio</h2>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Tipo</th><th class="n">Categorías</th><th class="n">Productos</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($lista as $r): ?>
            <tr<?= $r['activo'] ? '' : ' class="muted-row"' ?>>
              <td><b style="font-weight:500"><?= e($r['nombre']) ?></b><?php if ($r['descripcion']): ?><br><small class="muted"><?= e($r['descripcion']) ?></small><?php endif; ?></td>
              <td class="n"><?= (int)$r['categorias'] ?></td>
              <td class="n"><?= (int)$r['paquetes'] ?></td>
              <td><span class="pill-s <?= $r['activo'] ? 'on' : 'off' ?>"><?= $r['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
              <td><div class="row-actions">
                <a class="btn-outline btn-sm" href="<?= url('admin/tipos.php?editar=' . $r['id']) ?>">Editar</a>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn-outline btn-sm" type="submit"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
                <form method="post" data-confirm="Se eliminará el tipo “<?= e($r['nombre']) ?>”. Solo es posible si no tiene categorías." data-confirm-title="¿Eliminar tipo de servicio?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm" type="submit"<?= $r['categorias'] ? ' disabled title="Tiene categorías"' : '' ?>>Eliminar</button></form>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <section class="panel">
    <h2><?= $t['id'] ? 'Editar tipo' : 'Nuevo tipo de servicio' ?></h2>
    <form method="post" class="form" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
      <div class="field">
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" value="<?= e($t['nombre']) ?>" required minlength="3" maxlength="80" placeholder="Ej. Cruceros"<?= isset($errores['nombre']) ? ' aria-invalid="true" aria-describedby="nombre-err"' : '' ?>>
        <span class="err-msg" id="nombre-err"><?= e($errores['nombre'] ?? '') ?></span>
      </div>
      <div class="field">
        <label for="descripcion">Descripción <span class="opt">(opcional)</span></label>
        <textarea id="descripcion" name="descripcion" maxlength="255" rows="3"><?= e($t['descripcion']) ?></textarea>
      </div>
      <label class="check"><input type="checkbox" name="activo" value="1"<?= $t['activo'] ? ' checked' : '' ?>> <span>Activo (sus categorías se ven en el sitio)</span></label>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn" type="submit"><?= $t['id'] ? 'Guardar cambios' : 'Crear tipo' ?></button>
        <?php if ($t['id']): ?><a class="btn-outline" href="<?= url('admin/tipos.php') ?>">Cancelar</a><?php endif; ?>
      </div>
    </form>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
