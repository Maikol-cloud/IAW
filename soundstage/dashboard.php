<?php
/**
 * dashboard.php
 * ---------------------------------------------------------------------
 * Punto de entrada tras el login. No muestra nada: envía a cada usuario
 * al panel de su rol (ver ruta_panel() en config/auth.php).
 */

require_once __DIR__ . '/config/auth.php';

requerir_login();
redirigir(ruta_panel(usuario_actual()['rol']));
