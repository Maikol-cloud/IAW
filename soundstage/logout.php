<?php
/**
 * logout.php
 * ---------------------------------------------------------------------
 * Cierra la sesión. Solo acepta POST con token CSRF (lo envía el botón
 * "Salir" del header). Si alguien abre la URL directamente (GET), no se
 * hace nada y se le envía a la portada.
 *
 * Tras destruir la sesión se inicia una nueva y vacía, únicamente para
 * poder mostrar el aviso "Has cerrado sesión" en la página siguiente.
 */

require_once __DIR__ . '/config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('/index.php');
}

verificar_csrf_o_error();

cerrar_sesion();          // destruye datos, cookie y archivo de sesión
iniciar_sesion_segura();  // sesión nueva y vacía (id distinto) para el aviso
flash('info', 'Has cerrado sesión correctamente.');

redirigir('/index.php');
