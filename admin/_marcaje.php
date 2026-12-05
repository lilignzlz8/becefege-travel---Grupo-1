<?php
/** Tarjeta "Mi jornada de hoy". Requiere includes/rrhh.php y $yo. Variable opcional: $volverMarcaje */
$miHoy = null;
foreach (plantilla_del_dia(date('Y-m-d')) as $r) {
    if ((int)$r['id'] === (int)$yo['id']) {
        $miHoy = $r;
    }
}
$volverMarcaje ??= url('admin/');
if ($miHoy):
    $estMio = estado_turno($miHoy, date('Y-m-d'));
?>
<section class="clock" aria-labelledby="t-clock">
  <div class="clock-l">
    <span class="clock-k" id="t-clock">Mi jornada de hoy</span>
    <b class="clock-t" data-clock><?= date('H:i') ?></b>
    <small>
      <?= $miHoy['turno_id'] ? e($miHoy['turno']) . ' · ' . hora($miHoy['hora_inicio']) . ' a ' . hora($miHoy['hora_fin']) : 'Hoy no tienes turno programado' ?>
    </small>
  </div>
  <div class="clock-r">
    <dl>
      <div><dt>Entrada</dt><dd><?= $miHoy['a_entrada'] ? hora($miHoy['a_entrada']) : '·' ?></dd></div>
      <div><dt>Salida</dt><dd><?= $miHoy['a_salida'] ? hora($miHoy['a_salida']) : '·' ?></dd></div>
      <div><dt>Estado</dt><dd><?= e($miHoy['a_estado'] ? (ESTADOS_ASISTENCIA[$miHoy['a_estado']] ?? '') : estado_turno_txt($estMio)) ?></dd></div>
    </dl>
    <?php if (!$miHoy['a_estado']): ?>
      <form method="post" action="<?= url('admin/marcar.php') ?>"><?= csrf_field() ?><input type="hidden" name="accion" value="entrada"><input type="hidden" name="volver" value="<?= e($volverMarcaje) ?>"><button class="btn btn-light" type="submit">Marcar entrada</button></form>
    <?php elseif (in_array($miHoy['a_estado'], ['presente', 'tarde'], true) && !$miHoy['a_salida']): ?>
      <form method="post" action="<?= url('admin/marcar.php') ?>" data-confirm="Se registrará tu salida a la hora actual." data-confirm-title="¿Marcar salida?"><?= csrf_field() ?><input type="hidden" name="accion" value="salida"><input type="hidden" name="volver" value="<?= e($volverMarcaje) ?>"><button class="btn btn-light" type="submit">Marcar salida</button></form>
    <?php else: ?>
      <span class="clock-done">Jornada registrada</span>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
