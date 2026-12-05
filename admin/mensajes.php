<?php
require dirname(__DIR__) . '/includes/app.php';
requiere_permiso('mensajes');

if (es_post()) {
    csrf_verificar();
    $id = (int)($_POST['id'] ?? 0);
    switch (post('accion', 20)) {
        case 'leido':
            q('UPDATE mensajes_contacto SET leido = 1 - leido WHERE id = ?', [$id]);
            break;
        case 'todos':
            q('UPDATE mensajes_contacto SET leido = 1 WHERE leido = 0');
            flash('ok', 'Todos los mensajes quedaron como leídos.');
            break;
        case 'eliminar':
            q('DELETE FROM mensajes_contacto WHERE id = ?', [$id]);
            flash('ok', 'Mensaje eliminado.');
            break;
    }
    redirigir('admin/mensajes.php' . (isset($_POST['filtro']) && $_POST['filtro'] === 'nuevos' ? '?f=nuevos' : ''));
}

$soloNuevos = ($_GET['f'] ?? '') === 'nuevos';
$mensajes = q('SELECT * FROM mensajes_contacto' . ($soloNuevos ? ' WHERE leido = 0' : '') . ' ORDER BY leido, creado_en DESC')->fetchAll();
$sinLeer = (int)q('SELECT COUNT(*) FROM mensajes_contacto WHERE leido = 0')->fetchColumn();

$titulo = 'Mensajes de contacto';
$seccion = 'mensajes';
require __DIR__ . '/_header.php';
?>
<section class="panel">
  <div class="panel-h">
    <nav class="pills" style="margin:0;justify-content:flex-start" aria-label="Filtro">
      <a class="pill" href="<?= url('admin/mensajes.php') ?>"<?= !$soloNuevos ? ' aria-current="true"' : '' ?>>Todos</a>
      <a class="pill" href="<?= url('admin/mensajes.php?f=nuevos') ?>"<?= $soloNuevos ? ' aria-current="true"' : '' ?>>Sin leer <small><?= $sinLeer ?></small></a>
    </nav>
    <?php if ($sinLeer): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="todos"><button class="btn-outline btn-sm" type="submit">Marcar todo como leído</button></form>
    <?php endif; ?>
  </div>
  <?php if (!$mensajes): ?>
    <p class="muted">No hay mensajes <?= $soloNuevos ? 'sin leer' : 'todavía' ?>.</p>
  <?php endif; ?>
  <?php foreach ($mensajes as $m): ?>
    <article class="msg<?= $m['leido'] ? '' : ' unread' ?>">
      <div class="msg-h">
        <div><b><?= e($m['nombre']) ?></b> · <span class="muted"><?= e($m['asunto']) ?></span></div>
        <small><?= e(fecha($m['creado_en'], true)) ?></small>
      </div>
      <p><?= e($m['mensaje']) ?></p>
      <div class="row-actions">
        <a class="btn-outline btn-sm" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . $m['asunto'] . ' · Becefegé Travel') ?>">Responder por correo</a>
        <?php if ($m['telefono']): ?>
          <a class="btn-outline btn-sm" href="https://wa.me/<?= e(preg_replace('/^0/', '593', preg_replace('/\D/', '', $m['telefono']))) ?>" target="_blank" rel="noopener">WhatsApp <?= e($m['telefono']) ?></a>
        <?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="leido"><input type="hidden" name="id" value="<?= $m['id'] ?>"><?php if ($soloNuevos): ?><input type="hidden" name="filtro" value="nuevos"><?php endif; ?><button class="btn-outline btn-sm" type="submit"><?= $m['leido'] ? 'Marcar como no leído' : 'Marcar como leído' ?></button></form>
        <form method="post" data-confirm="Se eliminará el mensaje de <?= e($m['nombre']) ?>. No se puede deshacer." data-confirm-title="¿Eliminar mensaje?" data-confirm-btn="Eliminar"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn btn-sm" type="submit">Eliminar</button></form>
      </div>
      <small class="muted"><?= e($m['email']) ?></small>
    </article>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
