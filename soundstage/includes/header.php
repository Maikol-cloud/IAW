<?php
/**
 * includes/header.php
 * ---------------------------------------------------------------------
 * Cabecera común y DINÁMICA de todas las páginas.
 *
 * Abre el documento HTML (<html>, <head>, <body>, menú y <main>).
 * Lo cierra includes/footer.php.
 *
 * Uso en una página (siempre DESPUÉS de la lógica y de las
 * redirecciones, porque a partir de aquí ya se envía HTML):
 *
 *     $titulo_pagina = 'Iniciar sesión';   // opcional
 *     require __DIR__ . '/includes/header.php';
 *
 * El menú cambia según el estado y resalta la página actual:
 *   - Visitante:   Conciertos + Entrar + Crear cuenta.
 *   - Consumidor:  Conciertos, Mi panel, Mis inscripciones, Mis valoraciones.
 *   - Organizador: Conciertos, Mi panel, Mis conciertos, Crear concierto.
 *   Los usuarios con sesión ven además su nombre, email y rol, y el botón Salir.
 *
 * En pantallas pequeñas el menú se pliega con una casilla CSS (sin JavaScript).
 *
 * Nota: define las variables $usuario y $titulo_completo en el ámbito de la página.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/iconos.php';

$usuario = usuario_actual();
$titulo_completo = isset($titulo_pagina) ? $titulo_pagina . ' · ' . APP_NOMBRE : APP_NOMBRE;

// ---------------------------------------------------------------------
// Detección de la página actual para resaltar su enlace en el menú.
// SCRIPT_NAME es la ruta del archivo PHP en ejecución (incluye la subcarpeta
// del proyecto, p. ej. /mi-nombre/soundstage/conciertos/listar.php), por eso
// se comparan los FINALES de la ruta y no la ruta completa.
// ---------------------------------------------------------------------
$script_actual = $_SERVER['SCRIPT_NAME'] ?? '';
$en_mis_conciertos = ($_GET['mios'] ?? '') === '1';

/**
 * Indica si la página en ejecución es una de las indicadas.
 *
 * @param string ...$finales Finales de ruta, p. ej. '/conciertos/crear.php' o una carpeta '/inscripciones/'.
 * @return bool true si la ruta actual termina en alguno (o contiene la carpeta).
 */
function pagina_actual_es(string ...$finales): bool
{
    global $script_actual;
    foreach ($finales as $final) {
        if (str_ends_with($final, '/') ? str_contains($script_actual, $final) : str_ends_with($script_actual, $final)) {
            return true;
        }
    }
    return false;
}

/**
 * Imprime un enlace del menú con su icono; el activo lleva la clase "activo"
 * y aria-current="page" (para lectores de pantalla).
 *
 * @param string $ruta   Ruta interna (se pasa por url()).
 * @param string $texto  Texto visible del enlace.
 * @param string $icono  Nombre del icono (ver includes/iconos.php).
 * @param bool   $activo true si es la página actual.
 * @return void
 */
function enlace_menu(string $ruta, string $texto, string $icono, bool $activo): void
{
    echo '<a class="menu-enlace' . ($activo ? ' activo' : '') . '" href="' . e(url($ruta)) . '"'
        . ($activo ? ' aria-current="page"' : '') . '>' . icono($icono, 18) . '<span>' . e($texto) . '</span></a>' . "\n";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a0c1a">
    <title><?= e($titulo_completo) ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/conciertos.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/inscripciones.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/valoraciones.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/paneles.css')) ?>">
</head>
<body>
<header class="cabecera">
    <div class="cabecera-interior">
        <a class="marca" href="<?= e(url('/index.php')) ?>" aria-label="<?= e(APP_NOMBRE) ?> - Inicio">
            <span class="marca-logo"><?= icono('musica', 18) ?></span><?= e(APP_NOMBRE) ?>
        </a>

        <!-- Menú móvil sin JavaScript: la casilla (oculta) abre o cierra el panel. -->
        <input type="checkbox" id="menu-toggle" class="menu-check" aria-label="Mostrar u ocultar el menú">
        <label for="menu-toggle" class="menu-boton" title="Menú"><?= icono('menu', 22) ?></label>

        <div class="cabecera-panel" id="menu-principal">
            <nav class="menu" aria-label="Navegación principal">
                <?php
                enlace_menu('/conciertos/listar.php', 'Conciertos', 'musica',
                    pagina_actual_es('/conciertos/listar.php', '/conciertos/detalle.php') && !$en_mis_conciertos);

                if ($usuario === null) {
                    // Los enlaces de acceso van en el bloque de botones de abajo.
                } elseif ($usuario['rol'] === 'organizador') {
                    enlace_menu('/panel_organizador.php', 'Mi panel', 'panel', pagina_actual_es('/panel_organizador.php'));
                    enlace_menu('/conciertos/listar.php?mios=1', 'Mis conciertos', 'calendario',
                        (pagina_actual_es('/conciertos/listar.php') && $en_mis_conciertos) || pagina_actual_es('/conciertos/editar.php')
                        || pagina_actual_es('/inscripciones/'));
                    enlace_menu('/conciertos/crear.php', 'Crear concierto', 'mas', pagina_actual_es('/conciertos/crear.php'));
                } else {
                    enlace_menu('/panel_consumidor.php', 'Mi panel', 'panel', pagina_actual_es('/panel_consumidor.php'));
                    enlace_menu('/inscripciones/listar.php', 'Mis inscripciones', 'entrada', pagina_actual_es('/inscripciones/'));
                    enlace_menu('/valoraciones/listar.php', 'Mis valoraciones', 'estrella', pagina_actual_es('/valoraciones/'));
                }
                ?>
            </nav>

            <?php if ($usuario !== null): ?>
                <div class="usuario-caja">
                    <div class="usuario-datos">
                        <strong><?= e($usuario['nombre']) ?></strong>
                        <span><?= e($usuario['email']) ?></span>
                        <span class="insignia insignia-<?= e($usuario['rol']) ?>"><?= e(nombre_rol($usuario['rol'])) ?></span>
                    </div>
                    <!-- El logout es POST + CSRF: un enlace GET permitiría que
                         otra web cerrase la sesión del usuario sin que lo note. -->
                    <form method="post" action="<?= e(url('/logout.php')) ?>">
                        <?= campo_csrf() ?>
                        <button type="submit" class="btn btn-secundario btn-pequeno"><?= icono('salir', 16) ?> Salir</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="acceso-botones">
                    <a class="btn btn-secundario btn-pequeno" href="<?= e(url('/login.php')) ?>">Entrar</a>
                    <a class="btn btn-primario btn-pequeno" href="<?= e(url('/registro.php')) ?>">Crear cuenta</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="contenedor">
<?php mostrar_flashes(); ?>
