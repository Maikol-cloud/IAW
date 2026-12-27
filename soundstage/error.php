<?php
/**
 * error.php
 * ---------------------------------------------------------------------
 * Página única de errores de la aplicación.
 *
 * Recibe ?codigo=XXX por GET. Solo se aceptan los códigos de la lista
 * blanca de abajo (cualquier otro valor se trata como error 404), de
 * modo que nadie puede inyectar texto propio en la página.
 *
 * Quién redirige aquí:
 *   - requerir_rol()            -> 403 (sin permiso)
 *   - verificar_csrf_o_error()  -> 'csrf' (formulario no válido o caducado)
 *   - exigir_metodo_post()      -> 405 (método no permitido)
 *   - manejar_excepcion()       -> 500 (fallo interno, p. ej. de MySQL)
 *   - páginas con recursos inexistentes -> 404
 */

require_once __DIR__ . '/config/auth.php';

// Catálogo de errores: [código HTTP real, título, mensaje para el usuario].
$catalogo = [
    '400'  => [400, 'Solicitud no válida',   'Los datos enviados no son correctos.'],
    '403'  => [403, 'Acceso denegado',       'No tienes permiso para acceder a esta página.'],
    '404'  => [404, 'Página no encontrada',  'El recurso que buscas no existe o ya no está disponible.'],
    '405'  => [405, 'Método no permitido',   'Esta acción no se puede realizar de esa forma.'],
    '500'  => [500, 'Error interno',         'Ha ocurrido un problema en el servidor. Inténtalo de nuevo más tarde.'],
    'csrf' => [403, 'Formulario caducado',   'El formulario no es válido o ha caducado. Vuelve atrás, recarga la página e inténtalo de nuevo.'],
];

$clave = (string) ($_GET['codigo'] ?? '404');
if (!isset($catalogo[$clave])) {
    $clave = '404';
}
[$http, $titulo, $mensaje] = $catalogo[$clave];

http_response_code($http);

// Detalle técnico: solo en desarrollo y solo una vez.
$detalle = null;
if (ENTORNO === 'desarrollo' && isset($_SESSION['error_detalle'])) {
    $detalle = $_SESSION['error_detalle'];
}
unset($_SESSION['error_detalle']);

$usuario_sesion = usuario_actual();

$titulo_pagina = $titulo;
require __DIR__ . '/includes/header.php';
?>

<section class="error-caja">
    <p class="error-codigo"><?= e($http) ?></p>
    <h1><?= e($titulo) ?></h1>
    <p><?= e($mensaje) ?></p>

    <?php if ($detalle !== null): ?>
        <p class="detalle-tecnico"><strong>Detalle (solo en desarrollo):</strong> <?= e($detalle) ?></p>
    <?php endif; ?>

    <p class="acciones">
        <a class="btn btn-oro" href="<?= e(url('/index.php')) ?>">Ir al inicio</a>
        <?php if ($usuario_sesion !== null): ?>
            <a class="btn btn-secundario" href="<?= e(url(ruta_panel($usuario_sesion['rol']))) ?>">Ir a mi panel</a>
        <?php else: ?>
            <a class="btn btn-secundario" href="<?= e(url('/login.php')) ?>">Iniciar sesión</a>
        <?php endif; ?>
    </p>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
