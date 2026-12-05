<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/consultas.php';

$cats = categorias_publicas();
$rangosPrecio = [
    ''          => 'Cualquiera',
    '0-200'     => 'Hasta $200',
    '200-500'   => '$200 a $500',
    '500-1000'  => '$500 a $1.000',
    '1000-2000' => '$1.000 a $2.000',
    '2000-'     => 'Más de $2.000',
];
$rangosDur = [
    ''    => 'Cualquiera',
    '1-3' => '2 a 3 días',
    '4-5' => '4 a 5 días',
    '6-'  => '6 días o más',
];
$ordenes = [
    ''           => 'Recomendados',
    'precio-asc' => 'Precio: menor a mayor',
    'precio-desc'=> 'Precio: mayor a menor',
    'duracion'   => 'Duración',
    'nombre'     => 'Nombre (A a Z)',
];

$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$f = [
    'q'      => mb_substr(trim($g('q')), 0, 80),
    'cat'    => $g('cat'),
    'precio' => array_key_exists($g('precio'), $rangosPrecio) ? $g('precio') : '',
    'dur'    => array_key_exists($g('dur'), $rangosDur) ? $g('dur') : '',
    'orden'  => array_key_exists($g('orden'), $ordenes) ? $g('orden') : '',
];

$sql = sql_paquetes_publicos();
$params = [];
$catActual = null;
foreach ($cats as $c) {
    if ($c['slug'] === $f['cat']) {
        $catActual = $c;
    }
}
if ($catActual) {
    $sql .= ' AND c.id = ?';
    $params[] = $catActual['id'];
} else {
    $f['cat'] = '';
}
if ($f['q'] !== '') {
    $sql .= ' AND (p.nombre LIKE ? OR p.destino LIKE ? OR p.resumen LIKE ? OR c.nombre LIKE ?)';
    $like = '%' . addcslashes($f['q'], '%_\\') . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($f['precio'] !== '') {
    [$min, $max] = explode('-', $f['precio']);
    $sql .= ' AND p.precio >= ?';
    $params[] = (float)$min;
    if ($max !== '') {
        $sql .= ' AND p.precio <= ?';
        $params[] = (float)$max;
    }
}
if ($f['dur'] !== '') {
    [$min, $max] = explode('-', $f['dur']);
    $sql .= ' AND p.dias >= ?';
    $params[] = (int)$min;
    if ($max !== '') {
        $sql .= ' AND p.dias <= ?';
        $params[] = (int)$max;
    }
}
$sql .= match ($f['orden']) {
    'precio-asc'  => ' ORDER BY p.precio ASC',
    'precio-desc' => ' ORDER BY p.precio DESC',
    'duracion'    => ' ORDER BY p.dias ASC, p.precio ASC',
    'nombre'      => ' ORDER BY p.nombre ASC',
    default       => ' ORDER BY c.orden, p.destacado DESC, p.precio ASC',
};
$paquetes = q($sql, $params)->fetchAll();

/** Construye la URL del catálogo cambiando un filtro. */
$urlCon = function (array $cambios) use ($f): string {
    $qs = array_filter(array_merge($f, $cambios), fn($v) => $v !== '' && $v !== null);
    return url('catalogo.php' . ($qs ? '?' . http_build_query($qs) : ''));
};
$hayFiltros = $f['q'] !== '' || $f['cat'] !== '' || $f['precio'] !== '' || $f['dur'] !== '';

$titulo = $catActual ? $catActual['nombre'] : 'Catálogo de paquetes';
$pagina = 'catalogo';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <ol class="crumbs"><li><a href="<?= url() ?>">Inicio</a></li><li>Paquetes</li><?php if ($catActual): ?><li><?= e($catActual['nombre']) ?></li><?php endif; ?></ol>
    <h1 data-split><?= e($catActual['nombre'] ?? 'Elige tu próximo destino') ?></h1>
    <p><?= e($catActual['descripcion'] ?? 'Paquetes por Ecuador, el Caribe, Sudamérica y el mundo. Precios por persona en dólares.') ?></p>
  </div>
</header>

<div class="filters">
  <form method="get" action="<?= url('catalogo.php') ?>" role="search" aria-label="Filtrar paquetes" data-autosubmit>
    <?php if ($f['cat'] !== ''): ?><input type="hidden" name="cat" value="<?= e($f['cat']) ?>"><?php endif; ?>
    <div class="field search">
      <label for="q">Buscar</label>
      <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="#000" stroke-width="1.6"/><path d="M20 20l-4-4" stroke="#000" stroke-width="1.6"/></svg>
      <input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Destino o paquete, por ejemplo Cusco">
    </div>
    <div class="field">
      <label for="precio">Precio</label>
      <select id="precio" name="precio">
        <?php foreach ($rangosPrecio as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['precio'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="dur">Duración</label>
      <select id="dur" name="dur">
        <?php foreach ($rangosDur as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['dur'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="orden">Ordenar</label>
      <select id="orden" name="orden">
        <?php foreach ($ordenes as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['orden'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="actions"><button class="btn btn-block" type="submit">Filtrar</button></div>
  </form>
</div>

<section class="sec catalog">
  <nav class="pills" aria-label="Categorías">
    <a class="pill" href="<?= e($urlCon(['cat' => ''])) ?>"<?= $f['cat'] === '' ? ' aria-current="true"' : '' ?>>Todos</a>
    <?php foreach ($cats as $c): ?>
      <a class="pill" href="<?= e($urlCon(['cat' => $c['slug']])) ?>"<?= $f['cat'] === $c['slug'] ? ' aria-current="true"' : '' ?>><?= e($c['nombre']) ?><small><?= (int)$c['total'] ?></small></a>
    <?php endforeach; ?>
  </nav>

  <div class="results-bar">
    <p aria-live="polite"><?= count($paquetes) ?> <?= count($paquetes) === 1 ? 'paquete encontrado' : 'paquetes encontrados' ?></p>
    <?php if ($hayFiltros): ?>
      <div class="chips">
        <?php if ($f['q'] !== ''): ?><a class="chip" href="<?= e($urlCon(['q' => ''])) ?>">“<?= e($f['q']) ?>” <span aria-label="quitar filtro">✕</span></a><?php endif; ?>
        <?php if ($f['precio'] !== ''): ?><a class="chip" href="<?= e($urlCon(['precio' => ''])) ?>"><?= e($rangosPrecio[$f['precio']]) ?> <span aria-label="quitar filtro">✕</span></a><?php endif; ?>
        <?php if ($f['dur'] !== ''): ?><a class="chip" href="<?= e($urlCon(['dur' => ''])) ?>"><?= e($rangosDur[$f['dur']]) ?> <span aria-label="quitar filtro">✕</span></a><?php endif; ?>
        <a class="chip" href="<?= url('catalogo.php') ?>">Limpiar todo</a>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($paquetes): ?>
    <div class="grid">
      <?php foreach ($paquetes as $p) { require __DIR__ . '/includes/tarjeta.php'; } ?>
    </div>
  <?php else: ?>
    <div class="empty">
      <h2>Sin resultados</h2>
      <p>No encontramos paquetes con esos filtros. Prueba con otro destino o amplía el rango de precio.</p>
      <a class="btn" href="<?= url('catalogo.php') ?>">Ver todos los paquetes</a>
    </div>
  <?php endif; ?>
</section>

<section class="cta">
  <h2>¿No encuentras lo que buscas?</h2>
  <div class="row"><a class="ghost d" href="<?= e(wa_link('Hola Becefegé Travel, busco un viaje a medida. ¿Me pueden ayudar?')) ?>" target="_blank" rel="noopener">Pedir un viaje a medida</a></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
