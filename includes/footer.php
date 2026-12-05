<?php /** Pie público. Variable opcional: $scripts (arreglo de rutas JS adicionales) */ ?>
</main>
<footer class="footer">
  <div class="in">
    <div class="footer-brand">
      <a class="logo" href="<?= url() ?>">Becefegé Travel</a>
      <p class="serif">Un viaje lo hace real.</p>
      <p class="muted">El nombre viene de las iniciales BCFGG pronunciadas en español.</p>
    </div>
    <div>
      <b><?= e(EMPRESA_RAZON) ?></b><br>
      RUC <?= e(EMPRESA_RUC) ?><br>
      <?= e(EMPRESA_DIRECCION) ?><br>
      <?= e(EMPRESA_CIUDAD) ?>
    </div>
    <div>
      <b>Atención</b><br>
      <a href="mailto:<?= e(EMPRESA_EMAIL) ?>"><?= e(EMPRESA_EMAIL) ?></a><br>
      <a href="<?= e(wa_link('Hola Becefegé Travel, quisiera información sobre sus paquetes.')) ?>" target="_blank" rel="noopener">WhatsApp <?= e(WHATSAPP_VISIBLE) ?></a><br>
      <?= e(EMPRESA_HORARIO) ?>
    </div>
    <div>
      <b>Explora</b><br>
      <a href="<?= url('catalogo.php') ?>">Catálogo de paquetes</a><br>
      <a href="<?= url('carrito.php') ?>">Carrito</a><br>
      <a href="<?= url('mis-compras.php') ?>">Mis compras</a><br>
      <a href="<?= url('contacto.php') ?>">Contacto</a>
    </div>
  </div>
  <div class="in footer-legal">
    <span>© <?= date('Y') ?> <?= e(EMPRESA_RAZON) ?>. Proyecto académico: empresa, datos y pagos ficticios.</span>
    <span>Precios en USD por persona. IVA <?= (int)(IVA * 100) ?>% incluido en el total al pagar.</span>
  </div>
</footer>
<a class="fab" href="<?= e(wa_link('Hola Becefegé Travel, quisiera información sobre sus paquetes.')) ?>" target="_blank" rel="noopener" aria-label="Escribir por WhatsApp">
  <svg viewBox="0 0 32 32" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M16 3a13 13 0 0 0-11.2 19.6L3 29l6.6-1.7A13 13 0 1 0 16 3Zm0 23.6c-2 0-3.9-.5-5.6-1.5l-.4-.2-3.9 1 1-3.8-.3-.4A10.6 10.6 0 1 1 16 26.6Zm5.8-7.9c-.3-.2-1.9-.9-2.2-1-.3-.1-.5-.2-.7.2l-1 1.2c-.2.2-.4.2-.7.1a8.7 8.7 0 0 1-4.3-3.8c-.3-.6.3-.5.9-1.7.1-.2 0-.4 0-.5l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.2.2 2.1 3.2 5.1 4.5 1.9.8 2.6.9 3.6.7.6-.1 1.9-.8 2.1-1.5.3-.7.3-1.4.2-1.5l-.6-.3Z"/></svg>
</a>
<dialog class="dlg" id="dlg-confirmar" aria-labelledby="dlg-titulo">
  <form method="dialog">
    <h3 id="dlg-titulo">¿Confirmas esta acción?</h3>
    <p id="dlg-texto"></p>
    <div class="dlg-acciones">
      <button class="btn btn-outline" value="no">Cancelar</button>
      <button class="btn" value="si" id="dlg-si">Confirmar</button>
    </div>
  </form>
</dialog>
<script src="<?= asset('assets/js/main.js') ?>" defer></script>
<?php foreach ($scripts ?? [] as $s): ?>
<script src="<?= str_starts_with($s, 'http') ? e($s) : asset($s) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
