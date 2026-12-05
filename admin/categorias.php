<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('categorias');

$tipos = q('SELECT * FROM tipos_servicio ORDER BY id')->fetchAll();
$editar = (int)($_GET['editar'] ?? 0);
$c = ['id' => 0, 'tipo_servicio_id' => $tipos[0]['id'] ?? 0, 'nombre' => '', 'slug' => '', 'descripcion' => '', 'orden' => 0, 'activo' => 1];
if ($editar) {
    $c = q('SELECT * FROM categorias WHERE id = ?', [$editar])->fetch() ?: $c;
}
$errores = [];

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $id = (int)($_POST['id'] ?? 0);

    if ($accion === 'eliminar') {
        $n = (int)q('SELECT COUNT(*) FROM paquetes WHERE categoria_id = ?', [$id])->fetchColumn();
        if ($n) {
            flash('error', "No se puede eliminar: la categoría tiene $n paquetes. Muévelos a otra categoría o desactívala.");
        } else {
            q('DELETE FROM categorias WHERE id = ?', [$id]);
            flash('ok', 'Categoría eliminada.');
        }
        redirigir('admin/categorias.php');
    }
    if ($accion === 'activo') {
        q('UPDATE categorias SET activo = 1 - activo WHERE id = ?', [$id]);
        flash('ok', 'Visibilidad de la categoría actualizada.');
        redirigir('admin/categorias.php');
    }

    $c = [
        'id'               => $id,
        'tipo_servicio_id' => (int)($_POST['tipo_servicio_id'] ?? 0),
        'nombre'           => post('nombre', 80),
        'slug'             => slug(post('nombre', 80)),
        'descripcion'      => post('descripcion', 255),
        'orden'            => max(0, min(999, (int)($_POST['orden'] ?? 0))),
        'activo'           => !empty($_POST['activo']) ? 1 : 0,
    ];
    if (!in_array($c['tipo_servicio_id'], array_map('intval', array_column($tipos, 'id')), true)) $errores['tipo_servicio_id'] = 'Elige un tipo de servicio.';
    if (mb_strlen($c['nombre']) < 3) $errores['nombre'] = 'El nombre debe tener al menos 3 caracteres.';
    elseif (q('SELECT 1 FROM categorias WHERE slug = ? AND id <> ?', [$c['slug'], $id])->fetchColumn()) $errores['nombre'] = 'Ya existe una categoría con ese nombre.';

    if (!$errores) {
        $vals = [$c['tipo_servicio_id'], $c['nombre'], $c['slug'], $c['descripcion'] ?: null, $c['orden'], $c['activo']];
        if ($id) {
            q('UPDATE categorias SET tipo_servicio_id = ?, nombre = ?, slug = ?, descripcion = ?, orden = ?, activo = ? WHERE id = ?', [...$vals, $id]);
            // Los paquetes heredan el tipo de servicio de su categoría
            q('UPDATE paquetes SET tipo_servicio_id = ? WHERE categoria_id = ?', [$c['tipo_servicio_id'], $id]);
        } else {
            q('INSERT INTO categorias (tipo_servicio_id, nombre, slug, descripcion, orden, activo) VALUES (?,?,?,?,?,?)', $vals);
        }
        flash('ok', 'Categoría “' . $c['nombre'] . '” guardada.');
        redirigir('admin/categorias.php');
    }
}
$lista = q('SELECT c.*, t.nombre tipo, t.activo tipo_activo, COUNT(p.id) paquetes FROM categorias c JOIN tipos_servicio t ON t.id = c.tipo_servicio_id
            LEFT JOIN paquetes p ON p.categoria_id = c.id GROUP BY c.id ORDER BY t.id, c.orden, c.nombre')->fetchAll();
$err = fn(string $k) => isset($errores[$k]) ? ' aria-invalid="true" aria-describedby="' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="' . $k . '-err">' . e($errores[$k] ?? '') . '</span>';

$titulo = 'Categorías';
$seccion = 'categorias';
require __DIR__ . '/_header.php';
?>
<div class="cols">
  <section class="panel">
    <h2><?= count($lista) ?> categorías</h2>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Categoría</th><th>Tipo de servicio</th><th class="n">Orden</th><th class="n">Paquetes</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($lista as $r): ?>
            <tr<?= $r['activo'] ? '' : ' class="muted-row"' ?>>
              <td><b style="font-weight:500"><?= e($r['nombre']) ?></b><?php if ($r['descripcion']): ?><br><small class="muted"><?= e(mb_strimwidth($r['descripcion'], 0, 70, '…')) ?></small><?php endif; ?></td>
              <td><?= e($r['tipo']) ?><?= $r['tipo_activo'] ? '' : ' <small class="muted">(tipo inactivo)</small>' ?></td>
              <td class="n"><?= (int)$r['orden'] ?></td>
              <td class="n"><?= (int)$r['paquetes'] ?></td>
              <td><span class="pill-s <?= $r['activo'] ? 'on' : 'off' ?>"><?= $r['activo'] ? 'Activa' : 'Inactiva' ?></span></td>
              <td><div class="row-actions">
                <a class="btn-outline btn-sm" href="<?= url('admin/categorias.php?editar=' . $r['id']) ?>">Editar</a>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn-outline btn-sm" type="submit"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
                <form method="post" data-confirm="Se eliminará la categoría “<?= e($r['nombre']) ?>”. Solo es posible si no tiene paquetes." data-confirm-title="¿Eliminar categoría?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm" type="submit"<?= $r['paquetes'] ? ' disabled title="Tiene paquetes asociados"' : '' ?>>Eliminar</button></form>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel" id="form">
    <h2><?= $c['id'] ? 'Editar categoría' : 'Nueva categoría' ?></h2>
    <form method="post" class="form" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <div class="field">
        <label for="tipo_servicio_id">Tipo de servicio</label>
        <select id="tipo_servicio_id" name="tipo_servicio_id" required<?= $err('tipo_servicio_id') ?>>
          <?php foreach ($tipos as $t): ?><option value="<?= $t['id'] ?>"<?= (int)$c['tipo_servicio_id'] === (int)$t['id'] ? ' selected' : '' ?>><?= e($t['nombre']) ?><?= $t['activo'] ? '' : ' (inactivo)' ?></option><?php endforeach; ?>
        </select><?= $msg('tipo_servicio_id') ?>
        <?php if (puede('tipos')): ?><span class="hint">¿Necesitas otro? <a class="link" href="<?= url('admin/tipos.php') ?>">Crea un tipo de servicio</a>.</span><?php endif; ?>
      </div>
      <div class="field">
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" value="<?= e($c['nombre']) ?>" required minlength="3" maxlength="80"<?= $err('nombre') ?>><?= $msg('nombre') ?>
      </div>
      <div class="field">
        <label for="descripcion">Descripción <span class="opt">(opcional)</span></label>
        <textarea id="descripcion" name="descripcion" maxlength="255" rows="3"><?= e($c['descripcion']) ?></textarea>
        <span class="hint">Se muestra en la cabecera del catálogo filtrado.</span>
      </div>
      <div class="field">
        <label for="orden">Orden</label>
        <input id="orden" name="orden" type="number" min="0" max="999" value="<?= (int)$c['orden'] ?>">
      </div>
      <label class="check"><input type="checkbox" name="activo" value="1"<?= $c['activo'] ? ' checked' : '' ?>> <span>Activa (visible en el sitio)</span></label>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn" type="submit"><?= $c['id'] ? 'Guardar cambios' : 'Crear categoría' ?></button>
        <?php if ($c['id']): ?><a class="btn-outline" href="<?= url('admin/categorias.php') ?>">Cancelar</a><?php endif; ?>
      </div>
    </form>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
