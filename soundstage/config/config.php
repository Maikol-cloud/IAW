<?php
/**
 * config/config.php
 * ---------------------------------------------------------------------
 * Configuración global de SOUNDSTAGE.
 *
 * Aquí se centralizan TODAS las constantes que pueden cambiar entre un
 * entorno y otro (datos de la base de datos, ruta base, zona horaria...).
 * Si el proyecto se traslada a otro servidor, solo hay que tocar este
 * archivo. Ningún otro archivo debe tener datos de configuración "a mano".
 *
 * Este archivo no imprime nada ni abre conexiones: solo define valores.
 */

// ---------------------------------------------------------------------
// Datos de la aplicación
// ---------------------------------------------------------------------
define('APP_NOMBRE', 'SOUNDSTAGE');

// ---------------------------------------------------------------------
// Entorno de ejecución
// 'desarrollo' -> muestra los errores en pantalla (útil mientras se programa)
// 'produccion' -> oculta los errores al usuario y los guarda en el log
// ---------------------------------------------------------------------
define('ENTORNO', 'desarrollo');

if (ENTORNO === 'desarrollo') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    // En producción nunca se muestran detalles técnicos al visitante:
    // podrían revelar rutas del servidor o la estructura de la base de datos.
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
}

// ---------------------------------------------------------------------
// Datos de conexión a MySQL (valores por defecto de Laragon)
// Laragon crea el usuario "root" sin contraseña. Esto es aceptable en un
// entorno local académico, pero NUNCA debe usarse en un servidor real.
// ---------------------------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_USUARIO', 'root');
define('DB_PASSWORD', '');
define('DB_NOMBRE', 'soundstage');
define('DB_PUERTO', 3306);
define('DB_CHARSET', 'utf8mb4');

// ---------------------------------------------------------------------
// Ruta base de la aplicación (BASE_URL)
//
// Es la parte de la URL que va ANTES de /index.php. Depende de dónde esté la
// carpeta del proyecto respecto a la raíz web de Apache:
//
//   htdocs\soundstage\        (XAMPP)   -> http://localhost/soundstage/   -> BASE_URL = '/soundstage'
//   www\mi nombre\soundstage\ (Laragon) -> http://localhost/mi%20nombre/soundstage/
//   www\soundstage\ con host virtual    -> http://soundstage.test/        -> BASE_URL = ''
//
// Se DETECTA AUTOMÁTICAMENTE comparando la ruta del proyecto con
// DOCUMENT_ROOT, así que no hace falta editar nada al mover el proyecto.
// Si por alguna configuración especial (alias de Apache, enlaces simbólicos)
// la detección no acertase, escribe aquí la ruta a mano, p. ej. '/soundstage'
// (sin barra final) en lugar de null.
// ---------------------------------------------------------------------
const BASE_URL_MANUAL = null;

/**
 * Calcula la ruta base (BASE_URL) comparando la carpeta del proyecto con la
 * raíz web del servidor.
 *
 * - Normaliza las barras (en Windows son "\") y no distingue mayúsculas
 *   (C:\XAMPP\htdocs es la misma ruta que c:\xampp\htdocs).
 * - Codifica cada tramo para URL: un espacio en "mi nombre" pasa a "mi%20nombre".
 * - Devuelve '' (sin prefijo) si el proyecto está en la raíz web o fuera de
 *   ella (alias), o si no hay DOCUMENT_ROOT (ejecución por consola).
 *
 * Los parámetros solo existen para poder probar la función con rutas de
 * ejemplo; en el uso normal se llama sin argumentos.
 *
 * @param string|null $raiz_web       Raíz web (por defecto DOCUMENT_ROOT).
 * @param string|null $raiz_proyecto  Carpeta del proyecto (por defecto la carpeta padre de config/).
 * @return string Ruta base sin barra final, p. ej. '/soundstage' o ''.
 */
function detectar_base_url(?string $raiz_web = null, ?string $raiz_proyecto = null): string
{
    // realpath() resuelve enlaces simbólicos y devuelve false si la ruta no existe.
    $raiz_web      ??= (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $raiz_proyecto ??= (string) realpath(dirname(__DIR__));

    if ($raiz_web === '' || $raiz_proyecto === '') {
        return '';
    }

    $web      = rtrim(str_replace('\\', '/', $raiz_web), '/');
    $proyecto = rtrim(str_replace('\\', '/', $raiz_proyecto), '/');

    // El proyecto debe estar DENTRO de la raíz web (se exige la barra para no confundir
    // "/var/www" con "/var/www2").
    if (!str_starts_with(strtolower($proyecto . '/'), strtolower($web . '/'))) {
        return '';
    }

    $relativa = substr($proyecto, strlen($web));       // p. ej. "/mi nombre/soundstage"
    if ($relativa === '' || $relativa === false) {
        return '';
    }

    return implode('/', array_map('rawurlencode', explode('/', $relativa)));
}

define('BASE_URL', BASE_URL_MANUAL ?? detectar_base_url());

// ---------------------------------------------------------------------
// Zona horaria
// Se fija en PHP para que las comparaciones "próximo/finalizado" usen
// siempre la hora de Madrid. La fecha actual se generará en PHP y se
// enviará a MySQL como parámetro (en lugar de usar NOW() en las consultas)
// para que PHP y MySQL nunca discrepen por diferencias de zona horaria.
// ---------------------------------------------------------------------
date_default_timezone_set('Europe/Madrid');
