<?php
/**
 * Copia este archivo como config.php y ajusta los valores.
 * config.php no se sube a GitHub (está en .gitignore).
 */

// Base de datos (MySQL / MariaDB de XAMPP)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'becefege');
define('DB_USER', 'root');
define('DB_PASS', '');

// Ruta pública del sitio, sin barra final (http://localhost/becefege)
define('BASE_URL', '/becefege');

// WhatsApp: número en formato internacional, sin "+" ni espacios
define('WHATSAPP', '593900000000');
define('WHATSAPP_VISIBLE', '0900 000 000');

// Datos de la empresa (ficticios)
define('EMPRESA_RAZON', 'Becefegé Travel S.A.');
define('EMPRESA_NOMBRE', 'Becefegé Travel');
define('EMPRESA_RUC', '0999999999001');
define('EMPRESA_DIRECCION', 'Av. 25 de Julio y Av. Pío Jaramillo Alvarado');
define('EMPRESA_CIUDAD', 'Guayaquil, Ecuador');
define('EMPRESA_EMAIL', 'correo@ejemplo.com');
define('EMPRESA_HORARIO', 'Lunes a sábado, 8:00 a 18:00');

// Impuesto
define('IVA', 0.15);

// Muestra errores detallados (pon false en producción)
define('MODO_DEBUG', true);
