<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('areas');

$editar = (int)($_GET['editar'] ?? 0);
$a = ['id' => 0, 'nombre' => '', 'descripcion' => '', 'activo' => 1];
if ($editar) {
    $a = q('SELECT * FROM areas WHERE id = ?', [$editar])->fetch() ?: $a;
}
$errores = [];

if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $id = (int)($_POST['id'] ?? 0);

    if ($accion === 'eliminar') {
        $n = (int)q("SELECT COUNT(*) FROM usuarios WHERE area_id = ? AND rol <> 'cliente'", [$id])->fetchColumn();
        if ($n) {
            flash('error', "No se puede eliminar: el área tiene $n " . ($n === 1 ? 'empleado' : 'empleados') . '. Muévelos a otra área o desactívala.');
        } else {
            q('DELETE FROM areas WHERE id = ?', [$id]);
            flash('ok', 'Área eliminada.');
        }
        redirigir('admin/areas.php');
    }
    if ($accion === 'activo') {
        q('UPDATE areas SET activo = 1 - activo WHERE id = ?', [$id]);
        flash('ok', 'Estado del área actualizado.');
        redirigir('admin/areas.php');
    }

    $a = ['id' => $id, 'nombre' => post('nombre', 80), 'descripcion' => post('descripcion', 255), 'activo' => empty($_POST['activo']) ? 0 : 1];
    if (mb_strlen($a['nombre']) < 3) {
        $errores['nombre'] = 'Escribe el nombre del área (mínimo 3 letras).';
    } elseif (q('SELECT 1 FROM areas WHERE nombre = ? AND id <> ?', [$a['nombre'], $id])->fetchColumn()) {
        $errores['nombre'] = 'Ya existe un área con ese nombre.';
    }
    if (!$errores) {
        if ($id) {
            q('UPDATE areas SET nombre = ?, descripcion = ?, activo = ? WHERE id = ?', [$a['nombre'], $a['descripcion'] ?: null, $a['activo'], $id]);
            flash('ok', 'Área actualizada.');
        } else {
            q('INSERT INTO areas (nombre, descripcion, activo) VALUES (?,?,?)', [$a['nombre'], $a['descripcion'] ?: null, $a['activo']]);
            flash('ok', 'Área "' . $a['nombre'] . '" creada. Ya puedes agregarle empleados.');
        }
        redirigir('admin/areas.php');
    }
}

$areas = q("SELECT a.*, COUNT(u.id) AS total, SUM(u.activo = 1) AS activos,
                   GROUP_CONCAT(CASE WHEN u.activo = 1 THEN CONCAT(u.nombre, ' ', u.apellido, '|', COALESCE(u.cargo, '')) END ORDER BY u.nombre SEPARATOR '||') AS personas
            FROM areas a LEFT JOIN usuarios u ON u.area_id = a.id AND u.rol <> 'cliente'
            GROUP BY a.id ORDER BY a.activo DESC, a.nombre")->fetchAll();
$sinArea = (int)q("SELECT COUNT(*) FROM usuarios WHERE rol <> 'cliente' AND activo = 1 AND area_id IS NULL")->fetchColumn();
$err = fn(string $k) => isset($errores[$k]) ? ' aria-invalid="true" aria-describedby="' . $k . '-err"' : '';
$msg = fn(string $k) => '<span class="err-msg" id="' . $k . '-err">' . e($errores[$k] ?? '') . '</span>';

$titulo = 'Áreas de la empresa';
$seccion = 'areas';
$accionTop = '<a class="btn-outline" href="' . url('admin/empleados.php') . '">Ver empleados</a>';
require __DIR__ . '/_header.php';
?>
<?php if ($sinArea): ?><div class="alert"><?= $sinArea ?> <?= $sinArea === 1 ? 'empleado activo no tiene' : 'empleados activos no tienen' ?> área asignada.&nbsp;<a class="link" href="<?= url('admin/empleados.php') ?>">Asignar</a></div><?php endif; ?>
<div class="cols cols-wide">
  <section class="area-grid" aria-label="Áreas">
    <?php foreach ($areas as $ar): $personas = $ar['personas'] ? explode('||', $ar['personas']) : []; ?>
      <article class="panel area<?= $ar['activo'] ? '' : ' off' ?>">
        <header>
          <h2><?= e($ar['nombre']) ?></h2>
          <span class="pill-s <?= $ar['activo'] ? 'on' : 'off' ?>"><?= $ar['activo'] ? 'Activa' : 'Inactiva' ?></span>
        </header>
        <p class="muted"><?= e($ar['descripcion'] ?: 'Sin descripción.') ?></p>
        <p class="area-n"><b><?= (int)$ar['activos'] ?></b> <?= (int)$ar['activos'] === 1 ? 'persona' : 'personas' ?></p>
        <?php if ($personas): ?>
          <ul class="area-people">
            <?php foreach (array_slice($personas, 0, 5) as $p): [$nom, $cargo] = explode('|', $p) + [1 => '']; ?>
              <li><span class="ini" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nom, 0, 1) . mb_substr((string)strrchr($nom, ' '), 1, 1))) ?></span><span><?= e($nom) ?><small><?= e($cargo) ?></small></span></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="area-empty">Área nueva, aún sin personal.</p>
        <?php endif; ?>
        <footer class="row-actions" style="justify-content:flex-start">
          <?php if ($ar['activo']): ?><a class="btn btn-sm" href="<?= url('admin/empleados.php?area=' . $ar['id'] . '#form-emp') ?>">Agregar empleado</a><?php endif; ?>
          <a class="btn-outline btn-sm" href="<?= url('admin/empleados.php?f_area=' . $ar['id']) ?>">Ver equipo</a>
          <a class="btn-outline btn-sm" href="<?= url('admin/areas.php?editar=' . $ar['id'] . '#nueva') ?>">Editar</a>
          <form method="post"<?= $ar['activo'] ? ' data-confirm="El área no aparecerá al crear empleados nuevos. Su personal actual no cambia." data-confirm-title="¿Desactivar área?"' : '' ?>><?= csrf_field() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="id" value="<?= $ar['id'] ?>"><button class="btn-outline btn-sm" type="submit"><?= $ar['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
          <?php if (!(int)$ar['total']): ?>
            <form method="post" data-confirm="Se eliminará el área <?= e($ar['nombre']) ?>." data-confirm-title="¿Eliminar área?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $ar['id'] ?>"><button class="btn-outline btn-sm" type="submit">Eliminar</button></form>
          <?php endif; ?>
        </footer>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="panel" id="nueva" style="align-self:start">
    <h2 class="panel-h"><?= $a['id'] ? 'Editar área' : 'Nueva área' ?><?php if ($a['id']): ?> <a class="link" href="<?= url('admin/areas.php') ?>">Cancelar</a><?php endif; ?></h2>
    <p class="muted" style="margin:-8px 0 18px;font-size:14px">Crea áreas para crecer: Marketing, Contabilidad, Operaciones... Luego agrega empleados a cada una.</p>
    <form method="post" class="form" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
      <div class="field"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="<?= e($a['nombre']) ?>" required minlength="3" maxlength="80" placeholder="Operaciones"<?= $err('nombre') ?>><?= $msg('nombre') ?></div>
      <div class="field"><label for="descripcion">Descripción <span class="opt">opcional</span></label><textarea id="descripcion" name="descripcion" maxlength="255" style="min-height:90px" placeholder="Qué hace esta área."><?= e((string)$a['descripcion']) ?></textarea></div>
      <label class="check"><input type="checkbox" name="activo" value="1"<?= $a['activo'] ? ' checked' : '' ?>> <span>Área activa</span></label>
      <button class="btn" type="submit"><?= $a['id'] ? 'Guardar cambios' : 'Crear área' ?></button>
    </form>
  </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
