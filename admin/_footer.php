  </main>
  <footer class="adm-foot">Proyecto académico · Datos y pagos ficticios · <?= e(EMPRESA_RAZON) ?></footer>
</div>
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
<script src="<?= asset('assets/js/admin.js') ?>" defer></script>
</body>
</html>
