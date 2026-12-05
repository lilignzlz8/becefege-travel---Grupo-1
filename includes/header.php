<?php
/** Cabecera pública. Variables opcionales: $titulo, $descripcion, $pagina, $navSolida, $claseBody */
$u = usuario();
$titulo = isset($titulo) ? $titulo . ' · ' . EMPRESA_NOMBRE : EMPRESA_NOMBRE . ' · Agencia de viajes en Guayaquil';
$descripcion ??= 'Paquetes turísticos por Ecuador, el Caribe, Sudamérica y el mundo. Compra en línea y recibe tu comprobante al instante.';
$pagina ??= '';
$navSolida ??= false;
$activo = fn(string $p) => $pagina === $p ? ' aria-current="page"' : '';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($descripcion) ?>">
<meta name="theme-color" content="#000000">
<link rel="icon" href="<?= asset('assets/img/site/favicon.svg') ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@300;400;500;600&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
<script>document.documentElement.classList.add('js')</script>
</head>
<body class="<?= e($claseBody ?? '') ?>">
<a class="skip" href="#contenido">Saltar al contenido</a>
<nav class="nav<?= $navSolida ? ' solid fixed-solid' : '' ?>" id="nav" aria-label="Principal">
  <a class="logo" href="<?= url() ?>" aria-label="<?= e(EMPRESA_NOMBRE) ?>, inicio">Becefegé<span> Travel</span></a>
  <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menú">
    <span></span><span></span>
  </button>
  <div class="links" id="menu">
    <a href="<?= url('catalogo.php') ?>"<?= $activo('catalogo') ?>>Paquetes</a>
    <a href="<?= url('index.php#porque') ?>">Por qué nosotros</a>
    <a href="<?= url('contacto.php') ?>"<?= $activo('contacto') ?>>Contacto</a>
    <?php if ($u): ?>
      <?php if (es_staff($u)): ?>
        <a href="<?= url('admin/') ?>">Panel</a>
      <?php else: ?>
        <a href="<?= url('perfil.php') ?>"<?= in_array($pagina, ['cuenta', 'mis-compras'], true) ? ' aria-current="page"' : '' ?>>Mi cuenta</a>
      <?php endif; ?>
      <form action="<?= url('logout.php') ?>" method="post" class="inline-form">
        <?= csrf_field() ?>
        <button type="submit" class="linklike">Salir</button>
      </form>
    <?php else: ?>
      <a href="<?= url('login.php') ?>"<?= $activo('login') ?>>Ingresar</a>
    <?php endif; ?>
    <a class="navbtn" id="cartbtn" href="<?= url('carrito.php') ?>"<?= $activo('carrito') ?>>Carrito (<span data-cart-count><?= carrito_cantidad() ?></span>)</a>
  </div>
</nav>
<?php $avisos = flashes(); if ($avisos): ?>
<div class="toasts" role="status" aria-live="polite">
  <?php foreach ($avisos as $m): ?>
    <div class="toast toast-<?= e($m['tipo']) ?>"><?= e($m['mensaje']) ?><button type="button" class="toast-x" aria-label="Cerrar aviso">✕</button></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<main id="contenido">
