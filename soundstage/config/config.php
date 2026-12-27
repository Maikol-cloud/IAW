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
// Ruta base de la aplicación
// Con el host virtual de Laragon (http://soundstage.test) la aplicación
// vive en la raíz del dominio, así que la ruta base es una cadena vacía.
// Todos los enlaces se construirán como BASE_URL . '/pagina.php'
// (la función url() de includes/funciones.php lo hace por nosotros).
//
// Si se usara http://localhost/soundstage/, bastaría con cambiarlo a
// '/soundstage' y todos los enlaces seguirían funcionando.
// ---------------------------------------------------------------------
define('BASE_URL', '/Miguel%20Jared%20Giron%20Reyes/IAW/soundstage/');

// ---------------------------------------------------------------------
// Zona horaria
// Se fija en PHP para que las comparaciones "próximo/finalizado" usen
// siempre la hora de Madrid. La fecha actual se generará en PHP y se
// enviará a MySQL como parámetro (en lugar de usar NOW() en las consultas)
// para que PHP y MySQL nunca discrepen por diferencias de zona horaria.
// ---------------------------------------------------------------------
date_default_timezone_set('Europe/Madrid');
