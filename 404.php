<?php
require __DIR__ . '/includes/app.php';
http_response_code(404);
$titulo = 'Página no encontrada';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head"><div class="in"><h1 data-split>Esta ruta no existe.</h1><p>Pero tenemos 31 destinos que sí.</p></div></header>
<div class="shell narrow"><div class="empty"><h2>Sigue explorando</h2><p>La página que buscas no está disponible o cambió de dirección.</p><a class="btn" href="<?= url('catalogo.php') ?>">Ver paquetes</a></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
