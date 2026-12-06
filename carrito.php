<?php
require __DIR__ . '/includes/app.php';

/* ---------- Acciones (POST) ---------- */
if (es_post()) {
    csrf_verificar();
    $accion = post('accion', 20);
    $id = (int)($_POST['paquete_id'] ?? 0);
    $carrito = carrito();
    $mensaje = '';
    $ok = true;

    switch ($accion) {
        case 'agregar':
            $p = q('SELECT p.id, p.nombre FROM paquetes p JOIN categorias c ON c.id = p.categoria_id AND c.activo = 1
                    WHERE p.id = ? AND p.visible = 1', [$id])->fetch();
            if (!$p) {
                $ok = false;
                $mensaje = 'Este paquete ya no está disponible.';
                break;
            }
            $cant = max(1, min(CANTIDAD_MAX, (int)($_POST['cantidad'] ?? 1)));
            $nuevo = min(CANTIDAD_MAX, ($carrito[$id] ?? 0) + $cant);
            $carrito[$id] = $nuevo;
            $mensaje = '“' . $p['nombre'] . '” se agregó al carrito.';
            if ($nuevo === CANTIDAD_MAX) {
                $mensaje .= ' Máximo ' . CANTIDAD_MAX . ' viajeros por paquete.';
            }
            break;
        case 'actualizar':
            $ajustados = 0;
            $invalidos = 0;
            foreach ((array)($_POST['cantidades'] ?? []) as $pid => $c) {
                $pid = (int)$pid;
                if (!isset($carrito[$pid])) {
                    continue;
                }
                if (!is_numeric($c) || (int)$c < 0) {
                    $invalidos++;          // negativa o no numérica: se ignora y se conserva la cantidad anterior
                } elseif ((int)$c === 0) {
                    unset($carrito[$pid]); // cero equivale a quitar el paquete, nunca a comprarlo
                } elseif ((int)$c > CANTIDAD_MAX) {
                    $carrito[$pid] = CANTIDAD_MAX;
                    $ajustados++;
                } else {
                    $carrito[$pid] = (int)$c;
                }
            }
            if ($invalidos) {
                $ok = false;
                $mensaje = 'La cantidad debe ser un número entre 1 y ' . CANTIDAD_MAX . '. No se cambió ese paquete.';
            } elseif ($ajustados) {
                $ok = false;
                $mensaje = 'El cupo máximo es de ' . CANTIDAD_MAX . ' viajeros por paquete. Ajustamos la cantidad a ' . CANTIDAD_MAX . '.';
            } else {
                $mensaje = 'Carrito actualizado.';
            }
            break;
        case 'quitar':
            unset($carrito[$id]);
            $mensaje = 'Paquete quitado del carrito.';
            break;
        case 'vaciar':
            $carrito = [];
            $mensaje = 'Vaciaste el carrito.';
            break;
        default:
            $ok = false;
            $mensaje = 'Acción no válida.';
    }
    $_SESSION['carrito'] = $carrito;

    if (es_ajax()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'mensaje' => $mensaje, 'cantidad' => carrito_cantidad(), 'carrito' => url('carrito.php')]);
        exit;
    }
    flash($ok ? 'ok' : 'error', $mensaje);
    redirigir('carrito.php');
}

/* ---------- Vista ---------- */
$items = carrito_items();
$t = totales($items);
$titulo = 'Tu carrito';
$pagina = 'carrito';
require __DIR__ . '/includes/header.php';
?>
<header class="page-head">
  <div class="in">
    <h1 data-split>Tu carrito</h1>
    <p><?= $items ? 'Revisa tus paquetes antes de continuar con la compra.' : 'Aún no agregaste paquetes.' ?></p>
  </div>
</header>

<div class="shell">
<?php if (!$items): ?>
  <div class="empty">
    <h2>Tu carrito está vacío</h2>
    <p>Explora el catálogo y elige tu próximo viaje. Puedes agregar paquetes sin iniciar sesión.</p>
    <a class="btn" href="<?= url('catalogo.php') ?>">Explorar paquetes</a>
  </div>
<?php else: ?>
  <ol class="steps" aria-label="Pasos de la compra">
    <li aria-current="step">Resumen</li><li>Pasajero</li><li>Pago</li><li>Confirmación</li>
  </ol>
  <div class="split-2">
    <form method="post" action="<?= url('carrito.php') ?>" id="form-carrito" data-autosubmit data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="actualizar">
      <div class="items">
        <?php foreach ($items as $i): ?>
          <div class="item">
            <img src="<?= e(img_sm($i['imagen'])) ?>" alt="" loading="lazy">
            <div>
              <small><?= e($i['categoria']) ?> · <?= e(duracion((int)$i['dias'], (int)$i['noches'])) ?></small>
              <h3><a href="<?= url('paquete.php?p=' . rawurlencode($i['slug'])) ?>"><?= e($i['nombre']) ?></a></h3>
              <span class="muted"><?= dinero($i['precio']) ?> por persona</span>
            </div>
            <div class="right" data-err-host>
              <div class="qty">
                <button type="button" data-qty="-1" aria-label="Quitar un viajero de <?= e($i['nombre']) ?>">−</button>
                <input type="number" name="cantidades[<?= (int)$i['id'] ?>]" value="<?= (int)$i['cantidad'] ?>" min="1" max="<?= CANTIDAD_MAX ?>" required data-msg="Cupo: de 1 a <?= CANTIDAD_MAX ?> viajeros por paquete." data-msg-req="Escribe cuántos viajeros (1 a <?= CANTIDAD_MAX ?>)." aria-label="Viajeros para <?= e($i['nombre']) ?>">
                <button type="button" data-qty="1" aria-label="Agregar un viajero a <?= e($i['nombre']) ?>">+</button>
              </div>
              <span class="line-total"><?= dinero($i['total']) ?></span>
              <button class="remove" type="submit" form="quitar-<?= (int)$i['id'] ?>">Quitar</button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:22px">
        <a class="arrow-link" href="<?= url('catalogo.php') ?>"><span>←</span> Seguir explorando</a>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button class="btn-outline btn-sm" type="submit" form="vaciar">Vaciar carrito</button>
          <button class="btn-outline btn-sm" type="submit">Actualizar cantidades</button>
        </div>
      </div>
    </form>

    <aside class="summary" aria-label="Resumen">
      <h2>Resumen</h2>
      <div class="ln"><span>Subtotal</span><span><?= dinero($t['subtotal']) ?></span></div>
      <div class="ln"><span>IVA <?= (int)(IVA * 100) ?>%</span><span><?= dinero($t['iva']) ?></span></div>
      <div class="ln tot"><span>Total</span><span><?= dinero($t['total']) ?></span></div>
      <a class="btn btn-block" href="<?= url('checkout.php') ?>">Continuar con la compra</a>
      <p class="note"><?= usuario() ? 'Siguiente paso: datos del pasajero.' : 'Te pediremos iniciar sesión o crear una cuenta para pagar.' ?></p>
    </aside>
  </div>

  <?php foreach ($items as $i): ?>
    <form method="post" action="<?= url('carrito.php') ?>" id="quitar-<?= (int)$i['id'] ?>" hidden>
      <?= csrf_field() ?><input type="hidden" name="accion" value="quitar"><input type="hidden" name="paquete_id" value="<?= (int)$i['id'] ?>">
    </form>
  <?php endforeach; ?>
  <form method="post" action="<?= url('carrito.php') ?>" id="vaciar" hidden data-confirm="Se quitarán todos los paquetes del carrito." data-confirm-title="¿Vaciar el carrito?" data-confirm-btn="Vaciar">
    <?= csrf_field() ?><input type="hidden" name="accion" value="vaciar">
  </form>
<?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
