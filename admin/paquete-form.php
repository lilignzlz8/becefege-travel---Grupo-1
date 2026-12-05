<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('paquetes');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = $id ? q('SELECT * FROM paquetes WHERE id = ?', [$id])->fetch() : null;
if ($id && !$p) {
    flash('error', 'El paquete no existe.');
    redirigir('admin/paquetes.php');
}
$p ??= ['id' => 0, 'categoria_id' => '', 'nombre' => '', 'slug' => '', 'destino' => '', 'resumen' => '', 'descripcion' => '', 'itinerario' => '',
        'incluye' => '', 'no_incluye' => '', 'dias' => 3, 'noches' => 2, 'precio' => '', 'imagen' => null, 'imagen_alt' => '', 'etiqueta' => '', 'destacado' => 0, 'visible' => 1];
$fotos = $id ? q('SELECT * FROM paquete_fotos WHERE paquete_id = ? ORDER BY orden, id', [$id])->fetchAll() : [];
$categorias = q('SELECT c.id, c.nombre, c.activo, t.id tipo_id, t.nombre tipo FROM categorias c JOIN tipos_servicio t ON t.id = c.tipo_servicio_id ORDER BY t.id, c.orden, c.nombre')->fetchAll();
$errores = [];

if (es_post()) {
    csrf_verificar();
    $d = [
        'categoria_id' => (int)($_POST['categoria_id'] ?? 0),
        'nombre'       => post('nombre', 120),
        'slug'         => slug(post('slug', 140) ?: post('nombre', 120)),
        'destino'      => post('destino', 120),
        'resumen'      => post('resumen', 255),
        'descripcion'  => post('descripcion', 5000),
        'itinerario'   => post('itinerario', 8000),
        'incluye'      => post('incluye', 3000),
        'no_incluye'   => post('no_incluye', 3000),
        'dias'         => (int)($_POST['dias'] ?? 0),
        'noches'       => (int)($_POST['noches'] ?? 0),
        'precio'       => str_replace(',', '.', post('precio', 12)),
        'imagen_alt'   => post('imagen_alt', 200),
        'etiqueta'     => post('etiqueta', 30),
        'destacado'    => !empty($_POST['destacado']) ? 1 : 0,
        'visible'      => !empty($_POST['visible']) ? 1 : 0,
    ];
    $cat = null;
    foreach ($categorias as $c) {
        if ((int)$c['id'] === $d['categoria_id']) {
            $cat = $c;
        }
    }
    if (!$cat) $errores['categoria_id'] = 'Elige una categoría.';
    if (mb_strlen($d['nombre']) < 3) $errores['nombre'] = 'El nombre debe tener al menos 3 caracteres.';
    if (q('SELECT 1 FROM paquetes WHERE slug = ? AND id <> ?', [$d['slug'], $id])->fetchColumn()) $errores['slug'] = 'Ya existe un paquete con esta dirección (slug).';
    if (mb_strlen($d['destino']) < 3) $errores['destino'] = 'Indica el destino.';
    if (mb_strlen($d['resumen']) < 10) $errores['resumen'] = 'Escribe un resumen de al menos 10 caracteres.';
    if (mb_strlen($d['descripcion']) < 20) $errores['descripcion'] = 'Escribe una descripción de al menos 20 caracteres.';
    if ($d['dias'] < 1 || $d['dias'] > 60) $errores['dias'] = 'Entre 1 y 60 días.';
    if ($d['noches'] < 0 || $d['noches'] > $d['dias']) $errores['noches'] = 'Las noches no pueden superar a los días.';
    if (!is_numeric($d['precio']) || (float)$d['precio'] <= 0 || (float)$d['precio'] > 100000) $errores['precio'] = 'Escribe un precio válido mayor a 0.';
    if (count(lineas($d['itinerario'])) > 0 && count(lineas($d['itinerario'])) !== $d['dias']) $errores['itinerario'] = 'El itinerario tiene ' . count(lineas($d['itinerario'])) . ' líneas y el paquete ' . $d['dias'] . ' días. Escribe una línea por día.';

    $errImg = null;
    $nueva = null;
    if (!$errores) {
        $nueva = subir_imagen($_FILES['imagen'] ?? [], $errImg);
        if ($errImg) $errores['imagen'] = $errImg;
    }
    if (!$errores && !$nueva && !$p['imagen']) {
        $errores['imagen'] = 'Sube una foto principal (JPG, PNG o WebP, máximo 2 MB).';
    }

    if (!$errores) {
        $d['precio'] = round((float)$d['precio'], 2);
        $d['tipo_servicio_id'] = $cat['tipo_id'];
        $d['etiqueta'] = $d['etiqueta'] ?: null;
        $d['imagen_alt'] = $d['imagen_alt'] ?: 'Fotografía de ' . $d['destino'];
        if ($nueva) {
            $d['imagen'] = $nueva;
        }
        $cols = array_keys($d);
        if ($id) {
            q('UPDATE paquetes SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?', [...array_values($d), $id]);
            if ($nueva && $p['imagen'] !== $nueva) {
                borrar_subida($p['imagen']);
            }
        } else {
            q('INSERT INTO paquetes (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($d));
            $id = (int)db()->lastInsertId();
        }
        // Quitar fotos de galería marcadas
        foreach ((array)($_POST['borrar_foto'] ?? []) as $fid) {
            $f = q('SELECT * FROM paquete_fotos WHERE id = ? AND paquete_id = ?', [(int)$fid, $id])->fetch();
            if ($f) {
                q('DELETE FROM paquete_fotos WHERE id = ?', [$f['id']]);
                borrar_subida($f['archivo']);
            }
        }
        // Fotos adicionales
        $avisos = [];
        $orden = (int)q('SELECT COALESCE(MAX(orden),1) FROM paquete_fotos WHERE paquete_id = ?', [$id])->fetchColumn();
        foreach (array_slice(archivos_multiples('galeria'), 0, 6) as $arch) {
            $e = null;
            $ruta = subir_imagen($arch, $e);
            if ($ruta) {
                q('INSERT INTO paquete_fotos (paquete_id, archivo, alt, orden) VALUES (?,?,?,?)', [$id, $ruta, 'Fotografía de ' . $d['destino'], ++$orden]);
            } elseif ($e) {
                $avisos[] = $arch['name'] . ': ' . $e;
            }
        }
        flash('ok', 'Paquete “' . $d['nombre'] . '” guardado.');
        if ($avisos) {
            flash('error', 'Algunas fotos no se subieron. ' . implode(' ', $avisos));
        }
        redirigir('admin/paquetes.php');
    }
    $p = array_merge($p, $d);
}
$err = fn(string $c) => isset($errores[$c]) ? ' aria-invalid="true" aria-describedby="' . $c . '-err"' : '';
$msg = fn(string $c) => '<span class="err-msg" id="' . $c . '-err">' . e($errores[$c] ?? '') . '</span>';

$titulo = $id ? 'Editar paquete' : 'Nuevo paquete';
$seccion = 'paquetes';
$accionTop = '<a class="btn-outline" href="' . url('admin/paquetes.php') . '">← Paquetes</a>' . ($id && $p['visible'] ? '<a class="btn-outline" target="_blank" rel="noopener" href="' . url('paquete.php?p=' . rawurlencode($p['slug'])) . '">Ver en el sitio ↗</a>' : '');
require __DIR__ . '/_header.php';
?>
<?php if ($errores): ?><div class="alert" role="alert">Revisa los campos marcados. <?= isset($errores['imagen']) && !isset($errores['nombre']) ? 'Si ya elegiste una foto, vuelve a seleccionarla.' : '' ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" data-validate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <input type="hidden" name="MAX_FILE_SIZE" value="<?= 2 * 1024 * 1024 ?>">
  <div class="form-grid">
    <div class="panel">
      <div class="field">
        <label for="nombre">Nombre del paquete</label>
        <input id="nombre" name="nombre" value="<?= e($p['nombre']) ?>" required minlength="3" maxlength="120"<?= $err('nombre') ?>><?= $msg('nombre') ?>
      </div>
      <div class="two">
        <div class="field">
          <label for="slug">Dirección web (slug)</label>
          <input id="slug" name="slug" value="<?= e($p['slug']) ?>" maxlength="140" pattern="[a-z0-9-]*" data-msg="Solo minúsculas, números y guiones."<?= $err('slug') ?>><?= $msg('slug') ?>
          <span class="hint">Se genera desde el nombre si lo dejas vacío.</span>
        </div>
        <div class="field">
          <label for="destino">Destino</label>
          <input id="destino" name="destino" value="<?= e($p['destino']) ?>" required minlength="3" maxlength="120" placeholder="Ciudad, país"<?= $err('destino') ?>><?= $msg('destino') ?>
        </div>
      </div>
      <div class="field">
        <label for="resumen">Resumen</label>
        <input id="resumen" name="resumen" value="<?= e($p['resumen']) ?>" required minlength="10" maxlength="255"<?= $err('resumen') ?>><?= $msg('resumen') ?>
        <span class="hint">Una frase que aparece en las tarjetas del catálogo.</span>
      </div>
      <div class="field">
        <label for="descripcion">Descripción</label>
        <textarea id="descripcion" name="descripcion" required minlength="20" rows="6"<?= $err('descripcion') ?>><?= e($p['descripcion']) ?></textarea><?= $msg('descripcion') ?>
        <span class="hint">Separa los párrafos con una línea en blanco.</span>
      </div>
      <div class="field">
        <label for="itinerario">Itinerario día por día</label>
        <textarea id="itinerario" name="itinerario" rows="7" placeholder="Llegada a Cusco|Traslado al hotel y tarde libre&#10;City tour|Qorikancha y Sacsayhuamán"<?= $err('itinerario') ?>><?= e($p['itinerario']) ?></textarea><?= $msg('itinerario') ?>
        <span class="hint">Una línea por día con el formato: Título|Detalle.</span>
      </div>
      <div class="two">
        <div class="field">
          <label for="incluye">Qué incluye</label>
          <textarea id="incluye" name="incluye" rows="6"><?= e($p['incluye']) ?></textarea>
          <span class="hint">Un elemento por línea.</span>
        </div>
        <div class="field">
          <label for="no_incluye">Qué no incluye</label>
          <textarea id="no_incluye" name="no_incluye" rows="6"><?= e($p['no_incluye']) ?></textarea>
          <span class="hint">Un elemento por línea.</span>
        </div>
      </div>
    </div>

    <div style="display:grid;gap:24px">
      <div class="panel">
        <div class="field">
          <label for="categoria_id">Categoría</label>
          <select id="categoria_id" name="categoria_id" required data-msg-req="Elige una categoría."<?= $err('categoria_id') ?>>
            <option value="">Selecciona</option>
            <?php $tipoAct = null; foreach ($categorias as $c): if ($tipoAct !== $c['tipo']): if ($tipoAct !== null) echo '</optgroup>'; $tipoAct = $c['tipo']; ?><optgroup label="<?= e($c['tipo']) ?>"><?php endif; ?>
              <option value="<?= $c['id'] ?>"<?= (int)$p['categoria_id'] === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['nombre']) ?><?= $c['activo'] ? '' : ' (inactiva)' ?></option>
            <?php endforeach; if ($tipoAct !== null) echo '</optgroup>'; ?>
          </select><?= $msg('categoria_id') ?>
        </div>
        <div class="three">
          <div class="field"><label for="dias">Días</label><input id="dias" name="dias" type="number" min="1" max="60" value="<?= (int)$p['dias'] ?>" required<?= $err('dias') ?>><?= $msg('dias') ?></div>
          <div class="field"><label for="noches">Noches</label><input id="noches" name="noches" type="number" min="0" max="60" value="<?= (int)$p['noches'] ?>" required<?= $err('noches') ?>><?= $msg('noches') ?></div>
          <div class="field"><label for="precio">Precio USD</label><input id="precio" name="precio" inputmode="decimal" value="<?= e($p['precio']) ?>" required pattern="\d+([.,]\d{1,2})?" data-msg="Ejemplo: 1250 o 1250.50"<?= $err('precio') ?>><?= $msg('precio') ?></div>
        </div>
        <div class="field">
          <label for="etiqueta">Etiqueta <span class="opt">(opcional)</span></label>
          <input id="etiqueta" name="etiqueta" value="<?= e($p['etiqueta']) ?>" maxlength="30" placeholder="Más vendido, Oferta...">
        </div>
        <label class="check"><input type="checkbox" name="visible" value="1"<?= $p['visible'] ? ' checked' : '' ?>> <span>Visible en el sitio</span></label>
        <label class="check"><input type="checkbox" name="destacado" value="1"<?= $p['destacado'] ? ' checked' : '' ?>> <span>Destacar en la portada</span></label>
      </div>

      <div class="panel">
        <h2 style="font-size:18px;margin:0">Foto principal</h2>
        <img class="preview-img" id="prev" src="<?= e($p['imagen'] ? img_url($p['imagen']) : img_url(null)) ?>" alt="Vista previa de la foto principal">
        <div class="field">
          <div class="drop">
            <b><?= $p['imagen'] ? 'Reemplazar foto' : 'Elegir foto' ?></b>
            <span data-file>JPG, PNG o WebP · máximo 2 MB</span>
            <input type="file" name="imagen" id="imagen" accept="image/jpeg,image/png,image/webp" data-preview="#prev" aria-label="Foto principal"<?= $p['imagen'] ? '' : ' required data-msg-req="Sube una foto principal."' ?><?= $err('imagen') ?>>
          </div>
          <?= $msg('imagen') ?>
        </div>
        <div class="field">
          <label for="imagen_alt">Texto alternativo de la foto</label>
          <input id="imagen_alt" name="imagen_alt" value="<?= e($p['imagen_alt']) ?>" maxlength="200" placeholder="Describe la foto para lectores de pantalla">
        </div>
      </div>

      <div class="panel">
        <h2 style="font-size:18px;margin:0">Galería</h2>
        <?php if ($fotos): ?>
          <div class="gal-edit">
            <?php foreach ($fotos as $f): ?>
              <label><img src="<?= e(img_url($f['archivo'])) ?>" alt="<?= e($f['alt']) ?>"><span><input type="checkbox" name="borrar_foto[]" value="<?= $f['id'] ?>"> Quitar</span></label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="drop">
          <b>Agregar fotos</b>
          <span id="gal-info">Hasta 6 a la vez · máximo 2 MB cada una</span>
          <input type="file" name="galeria[]" multiple accept="image/jpeg,image/png,image/webp" data-multi-info="#gal-info" aria-label="Fotos adicionales">
        </div>
      </div>
    </div>
  </div>
  <div class="sticky-actions">
    <a class="btn-outline" href="<?= url('admin/paquetes.php') ?>">Cancelar</a>
    <button class="btn" type="submit"><?= $id ? 'Guardar cambios' : 'Crear paquete' ?></button>
  </div>
</form>
<?php require __DIR__ . '/_footer.php'; ?>
