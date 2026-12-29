<?php
/**
 * includes/funciones.php
 * ---------------------------------------------------------------------
 * Funciones comunes de SOUNDSTAGE, usadas por todas las páginas.
 *
 * No contienen SQL (eso vive en los modelo_*.php) ni gestionan sesión
 * (eso vive en sesion.php, Fase 2). Son utilidades puras: reciben datos
 * y devuelven datos, lo que las hace fáciles de probar y de explicar.
 */

require_once __DIR__ . '/../config/config.php';

// ---------------------------------------------------------------------
// Catálogos fijos
// Deben coincidir EXACTAMENTE con el ENUM de conciertos.genero en la BD.
// Clave = valor guardado en la BD. Valor = texto que ve el usuario.
// Se usan para rellenar los <select> y para validar en el servidor que
// el género recibido es uno de los permitidos (lista blanca).
// ---------------------------------------------------------------------
const GENEROS = [
    'rock'        => 'Rock',
    'pop'         => 'Pop',
    'indie'       => 'Indie',
    'electronica' => 'Electrónica',
    'hiphop'      => 'Hip hop',
    'jazz'        => 'Jazz',
    'clasica'     => 'Clásica',
    'reggaeton'   => 'Reggaeton',
    'metal'       => 'Metal',
    'otros'       => 'Otros',
];

/**
 * Escapa un texto para mostrarlo con seguridad dentro de HTML.
 *
 * Previene ataques XSS: si un usuario guarda "<script>..." como título,
 * se mostrará como texto literal y el navegador no lo ejecutará.
 * Debe aplicarse a TODO dato que venga de la BD o del usuario antes
 * de imprimirlo. ENT_QUOTES escapa también comillas simples y dobles,
 * necesario si el valor se usa dentro de un atributo (value="...").
 *
 * @param mixed $texto Valor a escapar (null se trata como cadena vacía).
 * @return string Texto seguro para imprimir en HTML.
 */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/**
 * Construye la URL de una página interna anteponiendo BASE_URL.
 *
 * Centraliza la ruta base para que, si el proyecto cambia de carpeta,
 * solo haya que modificar BASE_URL en config.php.
 * Ejemplo: url('/login.php') -> "/login.php" (con BASE_URL vacía).
 *
 * @param string $ruta Ruta interna que empieza por "/".
 * @return string URL lista para usar en href, action o Location.
 */
function url(string $ruta): string
{
    return BASE_URL . $ruta;
}

/**
 * Redirige a otra página interna y detiene la ejecución.
 *
 * El exit es imprescindible: header() solo "pide" la redirección, pero
 * PHP seguiría ejecutando el resto del script (con riesgo de modificar
 * datos o mostrar información privada) si no se corta aquí.
 *
 * @param string $ruta Ruta interna que empieza por "/".
 * @return void  No devuelve el control: termina el script con exit.
 */
function redirigir(string $ruta): void
{
    header('Location: ' . url($ruta));
    exit;
}

/**
 * Devuelve la fecha y hora actual en el formato que usa MySQL.
 *
 * Se genera en PHP y se envía como parámetro a las consultas, en lugar
 * de usar NOW() de MySQL, para que "próximo" y "finalizado" se calculen
 * siempre con la misma hora (la de Madrid, fijada en config.php).
 *
 * @return string Fecha actual, formato 'Y-m-d H:i:s'.
 */
function ahora(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Indica si un concierto ya ha comenzado (está finalizado).
 *
 * El estado no se guarda en la BD: se deduce de la fecha, así nunca
 * puede quedar desincronizado. Un concierto se considera finalizado
 * cuando su fecha_hora es igual o anterior al momento actual.
 *
 * @param string $fecha_hora Fecha del concierto, formato 'Y-m-d H:i:s'.
 * @return bool true si ya ha comenzado, false si es futuro.
 */
function es_finalizado(string $fecha_hora): bool
{
    return strtotime($fecha_hora) <= time();
}

/**
 * Formatea una fecha de MySQL como "15 de marzo de 2027, 21:30".
 *
 * Se hace con arrays propios y no con IntlDateFormatter ni strftime():
 * la extensión intl no siempre está activa y strftime() está obsoleta
 * desde PHP 8.1. Así no hay dependencias externas.
 *
 * @param string|null $fecha Fecha en formato 'Y-m-d H:i:s' (o null).
 * @return string Fecha legible en español, o cadena vacía si es null.
 */
function formatear_fecha(?string $fecha): string
{
    if ($fecha === null || $fecha === '') {
        return '';
    }

    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
              'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    $marca = strtotime($fecha);

    return date('j', $marca) . ' de ' . $meses[(int) date('n', $marca)]
         . ' de ' . date('Y', $marca) . ', ' . date('H:i', $marca);
}

/**
 * Formatea un precio con coma decimal y símbolo del euro.
 *
 * Un precio 0 se muestra como "Gratis", que es más claro para el usuario.
 * Ejemplo: 30 -> "30,00 €".
 *
 * @param float|string $precio Importe en euros.
 * @return string Precio listo para mostrar.
 */
function formatear_precio($precio): string
{
    if ((float) $precio === 0.0) {
        return 'Gratis';
    }

    return number_format((float) $precio, 2, ',', '.') . ' €';
}

/**
 * Devuelve el nombre visible de un género a partir de su clave de BD.
 *
 * Si la clave no existiera en el catálogo se devuelve tal cual, para no
 * romper la pantalla con datos inesperados.
 *
 * @param string $clave Valor guardado en conciertos.genero (ej. 'hiphop').
 * @return string Nombre para mostrar (ej. 'Hip hop').
 */
function nombre_genero(string $clave): string
{
    return GENEROS[$clave] ?? $clave;
}
