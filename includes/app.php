<?php
/**
 * Arranque común: configuración, sesión segura, conexión PDO y utilidades.
 * Cada página pública o del panel empieza con: require __DIR__ . '/includes/app.php';
 */
declare(strict_types=1);

define('RAIZ', dirname(__DIR__));

if (!is_file(RAIZ . '/config.php')) {
    http_response_code(500);
    exit('Falta config.php. Copia config.example.php como config.php y ajusta los datos de conexión.');
}
require RAIZ . '/config.php';

date_default_timezone_set('America/Guayaquil');
mb_internal_encoding('UTF-8');

if (MODO_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

/* ---------- Sesión segura ---------- */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('BCFSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

/* ---------- Base de datos ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '-05:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            exit(MODO_DEBUG
                ? 'No se pudo conectar a la base de datos: ' . htmlspecialchars($e->getMessage())
                : 'Servicio no disponible por el momento.');
        }
    }
    return $pdo;
}

/** Ejecuta una consulta preparada y devuelve el statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Salida y URLs ---------- */
function e($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $ruta = ''): string
{
    return BASE_URL . '/' . ltrim($ruta, '/');
}

/** URL de un recurso estático con versión para evitar caché vieja. */
function asset(string $ruta): string
{
    $archivo = RAIZ . '/' . ltrim($ruta, '/');
    $v = is_file($archivo) ? filemtime($archivo) : 1;
    return url($ruta) . '?v=' . $v;
}

/** Ruta de imagen (assets/ o uploads/) a URL pública. */
function img_url(?string $ruta): string
{
    if (!$ruta) {
        return url('assets/img/site/sin-foto.svg');
    }
    return url($ruta);
}

/** Versión reducida (-sm) de una foto del catálogo si existe. */
function img_sm(?string $ruta): string
{
    if ($ruta) {
        $sm = preg_replace('/\.(jpe?g|png|webp)$/i', '-sm.$1', $ruta);
        if ($sm && is_file(RAIZ . '/' . $sm)) {
            return url($sm);
        }
    }
    return img_url($ruta);
}

function redirigir(string $ruta): never
{
    // Una ruta que ya empieza con BASE_URL/ es absoluta; el resto se arma con url().
    // Funciona igual con el sitio en una carpeta (/becefege) o en la raíz del dominio (BASE_URL vacío).
    $destino = str_starts_with($ruta, BASE_URL . '/') ? $ruta : url($ruta);
    header('Location: ' . $destino);
    exit;
}

/** Solo acepta rutas internas del sitio (evita redirecciones abiertas, también del tipo //otro-sitio). */
function volver_seguro(?string $volver, string $porDefecto = 'index.php'): string
{
    $volver = (string)$volver;
    if ($volver !== '' && str_starts_with($volver, BASE_URL . '/') && !preg_match('#//|\\\\|[\r\n]#', $volver)) {
        return $volver;
    }
    return url($porDefecto);
}

/* ---------- Formato ---------- */
function dinero($n, bool $decimales = true): string
{
    $n = (float)$n;
    if (!$decimales && floor($n) == $n) {
        return '$' . number_format($n, 0, ',', '.');
    }
    return '$' . number_format($n, 2, ',', '.');
}

function duracion(int $dias, int $noches): string
{
    return $dias . ($dias === 1 ? ' día' : ' días') . ' / ' . $noches . ($noches === 1 ? ' noche' : ' noches');
}

function fecha(?string $f, bool $hora = false): string
{
    if (!$f) {
        return '';
    }
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($f);
    $txt = date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
    return $hora ? $txt . ', ' . date('H:i', $t) : $txt;
}

/** Convierte un texto con una entrada por línea en arreglo limpio. */
function lineas(?string $texto): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$texto)), 'strlen'));
}

function slug(string $texto): string
{
    $t = mb_strtolower(trim($texto));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $t = preg_replace('/[^a-z0-9]+/', '-', $t);
    return trim((string)$t, '-') ?: 'item';
}

function wa_link(string $texto): string
{
    return 'https://wa.me/' . WHATSAPP . '?text=' . rawurlencode($texto);
}

function estado_compra(string $estado): string
{
    return ['pagada' => 'Pagada', 'pendiente' => 'Pendiente de verificación', 'anulada' => 'Anulada'][$estado] ?? $estado;
}

function metodo_pago(array $c): string
{
    return match ($c['metodo_pago']) {
        'tarjeta'       => ($c['tarjeta_marca'] ?: 'Tarjeta') . ' terminada en ' . $c['tarjeta_ultimos4'],
        'transferencia' => 'Transferencia bancaria' . ($c['referencia_pago'] ? ' · Ref. ' . $c['referencia_pago'] : ''),
        'deposito'      => 'Depósito bancario' . ($c['referencia_pago'] ? ' · Ref. ' . $c['referencia_pago'] : ''),
        default         => $c['metodo_pago'],
    };
}

/* ---------- Cancelaciones ---------- */
const MOTIVOS_CANCELACION = ['Cambio de planes', 'Problemas de salud', 'Motivos laborales', 'Problemas con documentos o visa', 'Encontró otra tarifa', 'Otro motivo'];
const CANALES = ['web' => 'Sitio web', 'whatsapp' => 'WhatsApp', 'telefono' => 'Teléfono', 'correo' => 'Correo', 'presencial' => 'En oficina'];

/**
 * Política de reembolso según los días que faltan para el viaje:
 * 15 días o más: 100 %; de 7 a 14 días: 50 %; menos de 7 días: sin reembolso.
 */
function politica_reembolso(string $fechaViaje, float $total): array
{
    $hoy = new DateTimeImmutable('today');
    $viaje = new DateTimeImmutable($fechaViaje);
    $dias = (int)$hoy->diff($viaje)->format('%r%a');
    $pct = $dias >= 15 ? 100 : ($dias >= 7 ? 50 : 0);
    return ['dias' => $dias, 'porcentaje' => $pct, 'monto' => round($total * $pct / 100, 2)];
}

/** Solicitud de cancelación pendiente de una compra, si existe. */
function solicitud_pendiente(int $compraId): ?array
{
    return q("SELECT * FROM solicitudes_cancelacion WHERE compra_id = ? AND estado = 'pendiente' ORDER BY id DESC LIMIT 1", [$compraId])->fetch() ?: null;
}

/** Una compra se puede cancelar si no está anulada, el viaje no ha salido y no hay otra solicitud abierta. */
function compra_cancelable(array $c): bool
{
    return $c['estado'] !== 'anulada' && $c['fecha_viaje'] > date('Y-m-d') && !solicitud_pendiente((int)$c['id']);
}

/** Deja constancia en el historial de la compra. */
function registrar_evento(int $compraId, string $accion, string $detalle = '', ?int $usuarioId = null): void
{
    q('INSERT INTO compra_eventos (compra_id, usuario_id, accion, detalle) VALUES (?,?,?,?)', [$compraId, $usuarioId, $accion, mb_substr($detalle, 0, 500) ?: null]);
}

function evento_txt(string $accion): string
{
    return [
        'creada' => 'Compra creada', 'pago_confirmado' => 'Pago confirmado', 'anulada' => 'Compra anulada',
        'reactivada' => 'Vuelve a pendiente', 'solicitud' => 'Solicitud de cancelación', 'solicitud_rechazada' => 'Solicitud rechazada',
        'estado' => 'Cambio de estado', 'nota' => 'Nota interna',
    ][$accion] ?? ucfirst(str_replace('_', ' ', $accion));
}

/* ---------- Datos personales (registro, perfil y panel) ---------- */
/**
 * Valida los datos personales comunes. $d se normaliza por referencia.
 * $excluirId evita que el propio usuario choque consigo mismo al validar el correo.
 */
function validar_persona(array &$d, ?int $excluirId = null): array
{
    $errores = [];
    foreach (['nombre' => 'Escribe el nombre.', 'apellido' => 'Escribe el apellido.'] as $c => $m) {
        if (mb_strlen($d[$c] ?? '') < 2 || !preg_match('/^[\p{L} \'-]+$/u', $d[$c])) {
            $errores[$c] = $m;
        }
    }
    if (array_key_exists('cedula', $d)) {
        $d['cedula'] = preg_replace('/\D/', '', (string)$d['cedula']);
        if (!preg_match('/^\d{10}$/', $d['cedula'])) {
            $errores['cedula'] = 'La cédula debe tener 10 dígitos.';
        }
    }
    if (array_key_exists('telefono', $d)) {
        $d['telefono'] = preg_replace('/[^\d+]/', '', (string)$d['telefono']);
        if (!preg_match('/^\+?\d{9,15}$/', $d['telefono'])) {
            $errores['telefono'] = 'Escribe un teléfono de 9 a 15 dígitos.';
        }
    }
    if (array_key_exists('email', $d)) {
        $d['email'] = mb_strtolower((string)$d['email']);
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $errores['email'] = 'Escribe un correo válido.';
        } elseif (q('SELECT 1 FROM usuarios WHERE email = ? AND id <> ?', [$d['email'], $excluirId ?? 0])->fetchColumn()) {
            $errores['email'] = 'Ese correo ya pertenece a otra cuenta.';
        }
    }
    if (array_key_exists('fecha_nacimiento', $d) && $d['fecha_nacimiento'] !== '') {
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$d['fecha_nacimiento']);
        if (!$f || $f > new DateTimeImmutable('-16 years') || $f < new DateTimeImmutable('-110 years')) {
            $errores['fecha_nacimiento'] = 'Escribe una fecha válida (mayor de 16 años).';
        }
    }
    return $errores;
}

function clave_valida(string $clave): bool
{
    return strlen($clave) >= 8 && preg_match('/[A-Za-z]/', $clave) && preg_match('/\d/', $clave);
}

/* ---------- Asistencia ---------- */
const DIAS_SEMANA = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
const ESTADOS_ASISTENCIA = ['presente' => 'Presente', 'tarde' => 'Atraso', 'ausente' => 'Falta', 'permiso' => 'Permiso', 'vacaciones' => 'Vacaciones', 'libre' => 'Día libre'];
const TOLERANCIA_MIN = 10;

function hora(?string $t): string
{
    return $t ? substr($t, 0, 5) : '';
}

/* ---------- Mensajes flash ---------- */
function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function es_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
}

/** Verifica el token en toda petición POST. Corta la ejecución si no coincide. */
function csrf_verificar(): void
{
    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        if (es_ajax()) {
            header('Content-Type: application/json');
            exit(json_encode(['ok' => false, 'mensaje' => 'La sesión expiró. Recarga la página.']));
        }
        exit('La sesión expiró o el formulario no es válido. <a href="javascript:history.back()">Volver</a> y recarga la página.');
    }
}

function es_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** Valor de texto del POST, recortado. */
function post(string $clave, int $max = 1000): string
{
    $v = $_POST[$clave] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/* ---------- Usuarios y roles ---------- */
const ROLES_STAFF = ['administrador', 'vendedor', 'soporte'];

const PERMISOS = [
    'dashboard'       => ['administrador', 'vendedor', 'soporte'],
    'clientes'        => ['administrador', 'vendedor', 'soporte'],
    'compras'         => ['administrador', 'vendedor', 'soporte'],
    'compras_editar'  => ['administrador', 'vendedor'],
    'paquetes'        => ['administrador', 'vendedor'],
    'categorias'      => ['administrador', 'vendedor'],
    'tipos'           => ['administrador'],
    'empleados'       => ['administrador'],
    'mensajes'        => ['administrador', 'soporte'],
    'ventas_dia'      => ['administrador', 'vendedor'],
    'cancelaciones'   => ['administrador', 'vendedor', 'soporte'],
    'areas'           => ['administrador'],
    'asistencia'      => ['administrador'],
    'turnos'          => ['administrador'],
    'perfil'          => ['administrador', 'vendedor', 'soporte'],
];

function usuario(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT * FROM usuarios WHERE id = ? AND activo = 1', [$_SESSION['uid']])->fetch() ?: null;
            if (!$u) {
                unset($_SESSION['uid']);
            }
        }
    }
    return $u;
}

function es_staff(?array $u = null): bool
{
    $u ??= usuario();
    return $u !== null && in_array($u['rol'], ROLES_STAFF, true);
}

function puede(string $permiso): bool
{
    $u = usuario();
    return $u !== null && in_array($u['rol'], PERMISOS[$permiso] ?? [], true);
}

function iniciar_sesion(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    unset($_SESSION['intentos'], $_SESSION['bloqueo']);
    q('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?', [$u['id']]);
}

function requiere_login(): array
{
    $u = usuario();
    if (!$u) {
        flash('info', 'Inicia sesión para continuar.');
        redirigir('login.php?volver=' . rawurlencode($_SERVER['REQUEST_URI'] ?? url()));
    }
    return $u;
}

function requiere_permiso(string $permiso): array
{
    $u = usuario();
    if (!$u) {
        redirigir('login.php?volver=' . rawurlencode($_SERVER['REQUEST_URI'] ?? url('admin/')));
    }
    if (!es_staff($u)) {
        flash('error', 'Esa sección es solo para el personal de la agencia.');
        redirigir('index.php');
    }
    if (!puede($permiso)) {
        http_response_code(403);
        $titulo = 'Acceso restringido';
        require RAIZ . '/admin/_header.php';
        echo '<div class="empty"><h2>Acceso restringido</h2><p>Tu rol (' . e($u['rol']) . ') no tiene permiso para esta sección.</p><a class="btn" href="' . url('admin/') . '">Ir al panel</a></div>';
        require RAIZ . '/admin/_footer.php';
        exit;
    }
    return $u;
}

/* ---------- Carrito (en sesión) ---------- */
const CANTIDAD_MAX = 10;

function carrito(): array
{
    return $_SESSION['carrito'] ?? [];
}

function carrito_cantidad(): int
{
    return array_sum(carrito());
}

/** Paquetes del carrito con datos actuales de la BD; elimina los que ya no están disponibles. */
function carrito_items(): array
{
    $c = carrito();
    if (!$c) {
        return [];
    }
    $ids = array_map('intval', array_keys($c));
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $filas = q("SELECT p.id, p.nombre, p.slug, p.precio, p.imagen, p.dias, p.noches, c.nombre AS categoria
                FROM paquetes p JOIN categorias c ON c.id = p.categoria_id
                WHERE p.id IN ($marcas) AND p.visible = 1", $ids)->fetchAll();
    $items = [];
    $vigentes = [];
    foreach ($filas as $f) {
        $cant = max(1, min(CANTIDAD_MAX, (int)$c[$f['id']]));
        $f['cantidad'] = $cant;
        $f['total'] = round((float)$f['precio'] * $cant, 2);
        $items[] = $f;
        $vigentes[$f['id']] = $cant;
    }
    $_SESSION['carrito'] = $vigentes;
    return $items;
}

function totales(array $items): array
{
    $sub = 0.0;
    foreach ($items as $i) {
        $sub += $i['total'];
    }
    $sub = round($sub, 2);
    $iva = round($sub * IVA, 2);
    return ['subtotal' => $sub, 'iva' => $iva, 'total' => round($sub + $iva, 2)];
}

/* ---------- Subida de imágenes ---------- */
/**
 * Valida y guarda una imagen JPG/PNG/WebP de máximo 2 MB en uploads/ con nombre aleatorio.
 * Devuelve la ruta relativa (uploads/archivo.ext) o null; $error recibe el motivo.
 */
function subir_imagen(array $archivo, ?string &$error = null): ?string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $error = $archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'La imagen supera el tamaño permitido (2 MB).'
            : 'No se pudo subir la imagen. Intenta de nuevo.';
        return null;
    }
    if ($archivo['size'] > 2 * 1024 * 1024) {
        $error = 'La imagen supera el tamaño permitido (2 MB).';
        return null;
    }
    $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($tipos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
        $error = 'Formato no permitido. Usa JPG, PNG o WebP.';
        return null;
    }
    $dir = RAIZ . '/uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $nombre = date('Ymd') . '-' . bin2hex(random_bytes(10)) . '.' . $tipos[$mime];
    if (!move_uploaded_file($archivo['tmp_name'], $dir . '/' . $nombre)) {
        $error = 'No se pudo guardar la imagen en el servidor.';
        return null;
    }
    return 'uploads/' . $nombre;
}

/** Borra un archivo subido (solo dentro de uploads/). */
function borrar_subida(?string $ruta): void
{
    if ($ruta && str_starts_with($ruta, 'uploads/') && !str_contains($ruta, '..')) {
        $f = RAIZ . '/' . $ruta;
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

/** Normaliza un arreglo de $_FILES con múltiples archivos. */
function archivos_multiples(string $campo): array
{
    $f = $_FILES[$campo] ?? null;
    if (!$f || !is_array($f['name'])) {
        return [];
    }
    $lista = [];
    foreach ($f['name'] as $i => $n) {
        $lista[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $lista;
}
