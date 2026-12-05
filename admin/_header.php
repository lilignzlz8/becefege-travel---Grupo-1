<?php
/** Cabecera del panel. Variables: $titulo, $seccion. Cada página llama antes a requiere_permiso(). */
$yo = usuario();
$seccion ??= '';
$menu = [
    ''         => ['dashboard' => ['Resumen', 'admin/']],
    'Ventas'   => [
        'ventas_dia'    => ['Ventas del día', 'admin/ventas-dia.php'],
        'compras'       => ['Compras', 'admin/compras.php'],
        'cancelaciones' => ['Anulaciones', 'admin/cancelaciones.php'],
        'clientes'      => ['Clientes', 'admin/clientes.php'],
    ],
    'Catálogo' => [
        'paquetes'   => ['Paquetes', 'admin/paquetes.php'],
        'categorias' => ['Categorías', 'admin/categorias.php'],
        'tipos'      => ['Tipos de servicio', 'admin/tipos.php'],
    ],
    'Equipo'   => [
        'empleados'  => ['Empleados', 'admin/empleados.php'],
        'areas'      => ['Áreas', 'admin/areas.php'],
        'turnos'     => ['Turnos y horarios', 'admin/horarios.php'],
        'asistencia' => ['Asistencia', 'admin/asistencia.php'],
    ],
    'Atención' => ['mensajes' => ['Mensajes', 'admin/mensajes.php']],
    'Cuenta'   => ['perfil' => ['Mi perfil', 'admin/perfil.php']],
];
$contador = [
    'mensajes'      => puede('mensajes') ? (int)q('SELECT COUNT(*) FROM mensajes_contacto WHERE leido = 0')->fetchColumn() : 0,
    'cancelaciones' => puede('cancelaciones') ? (int)q("SELECT (SELECT COUNT(*) FROM solicitudes_cancelacion WHERE estado = 'pendiente') + (SELECT COUNT(*) FROM compras WHERE estado = 'pendiente')")->fetchColumn() : 0,
];
$sinLeer = $contador['mensajes'];
$rolTxt = ['administrador' => 'Administrador', 'vendedor' => 'Vendedor', 'soporte' => 'Soporte'][$yo['rol']] ?? $yo['rol'];
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($titulo ?? 'Panel') . ' · Panel · ' . EMPRESA_NOMBRE) ?></title>
<link rel="icon" href="<?= asset('assets/img/site/favicon.svg') ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@300;400;500;600&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/admin.css') ?>">
<script>document.documentElement.classList.add('js')</script>
</head>
<body class="adm">
<a class="skip" href="#contenido">Saltar al contenido</a>
<aside class="side" id="side">
  <a class="logo" href="<?= url('admin/') ?>">Becefegé<span>Panel</span></a>
  <nav aria-label="Panel">
    <?php foreach ($menu as $grupo => $items):
        $items = array_filter($items, fn($k) => puede($k), ARRAY_FILTER_USE_KEY);
        if (!$items) continue; ?>
      <?php if ($grupo !== ''): ?><span class="side-sec"><?= e($grupo) ?></span><?php endif; ?>
      <?php foreach ($items as $k => [$txt, $ruta]): $n = $contador[$k] ?? 0; ?>
        <a href="<?= url($ruta) ?>"<?= $seccion === $k ? ' aria-current="page"' : '' ?>><?= e($txt) ?><?php if ($n): ?><span class="count" aria-label="<?= $n ?> <?= $k === 'mensajes' ? 'sin leer' : 'pendientes' ?>"><?= $n ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <a href="<?= url() ?>" target="_blank" rel="noopener">Ver sitio ↗</a>
    <a class="me" href="<?= url('admin/perfil.php') ?>"><b><?= e($yo['nombre'] . ' ' . $yo['apellido']) ?></b><span><?= e($yo['cargo'] ?: $rolTxt) ?></span></a>
    <form action="<?= url('logout.php') ?>" method="post"><?= csrf_field() ?><button class="linklike" type="submit">Cerrar sesión</button></form>
  </div>
</aside>
<div class="adm-main">
  <header class="adm-top">
    <button class="side-toggle" type="button" aria-controls="side" aria-expanded="false">Menú</button>
    <h1><?= e($titulo ?? 'Panel') ?></h1>
    <?php if (!empty($accionTop)): ?><div class="top-actions"><?= $accionTop ?></div><?php endif; ?>
  </header>
  <?php $avisos = flashes(); if ($avisos): ?>
  <div class="toasts" role="status" aria-live="polite">
    <?php foreach ($avisos as $m): ?>
      <div class="toast toast-<?= e($m['tipo']) ?>"><?= e($m['mensaje']) ?><button type="button" class="toast-x" aria-label="Cerrar aviso">✕</button></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <main id="contenido" class="adm-content">
