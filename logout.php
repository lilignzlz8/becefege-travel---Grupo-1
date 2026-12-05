<?php
require __DIR__ . '/includes/app.php';

if (!es_post()) {
    redirigir('index.php');
}
csrf_verificar();

$_SESSION = [];
session_regenerate_id(true);
flash('ok', 'Cerraste sesión. ¡Hasta pronto!');
redirigir('index.php');
