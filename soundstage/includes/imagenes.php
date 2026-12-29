<?php
/**
 * includes/imagenes.php
 * ---------------------------------------------------------------------
 * Gestión SEGURA de las imágenes de los conciertos: validación, guardado,
 * localización y borrado.
 *
 * ======================================================================
 * CÓMO SE EVITA QUE UNA SUBIDA SEA PELIGROSA (resumen para explicarlo)
 * ======================================================================
 * Nunca se confía en lo que dice el navegador (nombre, extensión o tipo).
 * Cada archivo pasa por TODAS estas barreras:
 *
 *  1. Error de subida de PHP y comprobación is_uploaded_file(): el archivo
 *     viene realmente de un formulario, no de una ruta inventada.
 *  2. TAMAÑO máximo (2 MB).
 *  3. EXTENSIÓN del nombre original en lista blanca (jpg, jpeg, png, webp).
 *  4. TIPO MIME REAL, leído del CONTENIDO con finfo (no del campo "type"
 *     que envía el navegador, que es falsificable): solo image/jpeg,
 *     image/png e image/webp. La extensión debe ser coherente con el MIME.
 *  5. getimagesize(): confirma que es una imagen decodificable y fija un
 *     tamaño mínimo y máximo (evita "bombas de píxeles").
 *  6. RE-CODIFICACIÓN con GD: la imagen se decodifica y se vuelve a
 *     guardar. Así se descartan metadatos y cualquier código escondido
 *     dentro del archivo (un "poliglota" JPG+PHP deja de serlo).
 *  7. NOMBRE NUEVO generado por el servidor (c + 24 hex aleatorios) y
 *     extensión deducida del MIME verificado. El nombre original del
 *     usuario NO se usa jamás (evita nombres como "shell.php" o "../x").
 *  8. La carpeta uploads/conciertos/ lleva un .htaccess que deniega todo
 *     lo que no sea una imagen, y solo se guardan archivos .jpg/.png/.webp,
 *     que Apache sirve como imagen y nunca ejecuta como PHP.
 *
 * Solo se guarda el NOMBRE del archivo en la BD (columna conciertos.imagen);
 * la ruta completa se construye aquí, así que un valor manipulado en la BD
 * no puede apuntar fuera de la carpeta (nombre_imagen_valido()).
 */

require_once __DIR__ . '/funciones.php';

/** Tamaño máximo por imagen: 2 MB (coincide con upload_max_filesize=2M de PHP por defecto). */
const IMG_MAX_BYTES = 2 * 1024 * 1024;

/** MIME real permitido => extensión con la que se guarda. */
const IMG_TIPOS = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/** Extensiones permitidas en el nombre original => MIME al que deben corresponder. */
const IMG_EXTENSIONES = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
];

/** Dimensiones mínimas y máximas aceptadas (píxeles). */
const IMG_MIN_ANCHO = 320;
const IMG_MIN_ALTO = 180;
const IMG_MAX_PIXELES = 12000000;   // 12 megapíxeles: protege la memoria de PHP al decodificar
const IMG_ANCHO_GUARDADO = 1600;    // las imágenes más anchas se reducen a este ancho

/**
 * Ruta del sistema de archivos de la carpeta de imágenes (con barra final).
 *
 * @return string Ruta absoluta, p. ej. C:\laragon\www\...\uploads\conciertos/
 */
function ruta_directorio_imagenes(): string
{
    return dirname(__DIR__) . '/uploads/conciertos/';
}

/**
 * Se asegura de que la carpeta de imágenes existe, es escribible y contiene
 * su .htaccess de protección (lo crea si falta: así, aunque al copiar el
 * proyecto se pierda el archivo oculto, la carpeta queda protegida).
 *
 * @return bool true si la carpeta queda lista para guardar archivos.
 */
function asegurar_directorio_imagenes(): bool
{
    $dir = ruta_directorio_imagenes();

    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }

    $htaccess = $dir . '.htaccess';
    if (!is_file($htaccess)) {
        // Mismas reglas que el .htaccess que se entrega (ver uploads/conciertos/.htaccess):
        // solo imágenes, y nunca nombres que contengan una extensión de PHP.
        @file_put_contents($htaccess,
            "# Solo se sirven imagenes; cualquier otro archivo queda denegado.\n"
            . "Require all denied\n"
            . "<FilesMatch \"\\.(jpe?g|png|webp)\$\">\n    Require all granted\n</FilesMatch>\n"
            . "<FilesMatch \"(?i)\\.(php[0-9]*|phtml|phar|pht|phps)(\\.|\$)\">\n    Require all denied\n</FilesMatch>\n");
    }

    return is_writable($dir);
}

/**
 * Comprueba que un nombre de archivo de imagen es seguro (sin rutas ni
 * caracteres raros). Evita que un valor manipulado en la BD, como
 * "../../config/config.php", se use para leer o borrar otros archivos.
 *
 * @param string|null $nombre Nombre guardado en conciertos.imagen.
 * @return bool true si es un nombre aceptable.
 */
function nombre_imagen_valido(?string $nombre): bool
{
    return $nombre !== null && preg_match('/^[a-z0-9_]{3,40}\.(jpg|png|webp)$/', $nombre) === 1;
}

/**
 * Devuelve la URL pública de la imagen de un concierto, o null si no tiene
 * imagen (o el archivo ya no existe). Cuando devuelve null, las tarjetas
 * muestran el degradado del género como alternativa, sin romper la página.
 *
 * @param string|null $nombre Valor de conciertos.imagen.
 * @return string|null URL lista para usar en <img src>.
 */
function url_imagen_concierto(?string $nombre): ?string
{
    if (!nombre_imagen_valido($nombre) || !is_file(ruta_directorio_imagenes() . $nombre)) {
        return null;
    }
    return url('/uploads/conciertos/' . $nombre);
}

/**
 * Detecta el caso en que el POST era mayor que post_max_size: PHP descarta
 * entonces TODO ($_POST y $_FILES vacíos) y el token CSRF "desaparece".
 * Sin esta comprobación el usuario vería un confuso "formulario caducado".
 *
 * @return bool true si la petición fue demasiado grande para el servidor.
 */
function post_supera_limite_servidor(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && empty($_POST) && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

/**
 * Valida y guarda la imagen subida por el campo "imagen" de un formulario.
 *
 * @param array|null $archivo Entrada de $_FILES['imagen'] (o null si no existe).
 * @return array{nombre:string|null,error:string|null}
 *         - Sin archivo seleccionado: nombre null y error null (la imagen es opcional).
 *         - Archivo válido: nombre = archivo guardado (ya re-codificado).
 *         - Archivo no válido: error = mensaje en español, nada se guarda.
 */
function procesar_imagen_subida(?array $archivo): array
{
    // Campo vacío: no se subió nada. No es un error, la imagen es opcional.
    if ($archivo === null || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['nombre' => null, 'error' => null];
    }

    // 1) Errores de PHP durante la subida.
    switch ($archivo['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['nombre' => null, 'error' => 'La imagen supera el tamaño máximo permitido (2 MB).'];
        case UPLOAD_ERR_PARTIAL:
            return ['nombre' => null, 'error' => 'La imagen se subió de forma incompleta. Inténtalo de nuevo.'];
        default:
            return ['nombre' => null, 'error' => 'No se ha podido subir la imagen. Inténtalo de nuevo.'];
    }

    $temporal = (string) $archivo['tmp_name'];
    if (!is_uploaded_file($temporal)) {
        return ['nombre' => null, 'error' => 'El archivo recibido no es válido.'];
    }

    // 2) Tamaño.
    $tamano = (int) $archivo['size'];
    if ($tamano <= 0) {
        return ['nombre' => null, 'error' => 'El archivo de imagen está vacío.'];
    }
    if ($tamano > IMG_MAX_BYTES) {
        return ['nombre' => null, 'error' => 'La imagen supera el tamaño máximo permitido (2 MB).'];
    }

    // 3) Extensión del nombre original (solo para comprobar coherencia; el nombre final lo genera el servidor).
    $nombre_original = (string) $archivo['name'];
    $extension = strtolower(pathinfo($nombre_original, PATHINFO_EXTENSION));
    if (str_contains($nombre_original, "\0") || !isset(IMG_EXTENSIONES[$extension])) {
        return ['nombre' => null, 'error' => 'Formato no permitido. Usa una imagen JPG, PNG o WebP.'];
    }

    // 4) MIME REAL, leído del contenido del archivo.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($temporal);
    if (!isset(IMG_TIPOS[$mime])) {
        return ['nombre' => null, 'error' => 'El archivo no es una imagen válida (solo JPG, PNG o WebP).'];
    }
    if (IMG_EXTENSIONES[$extension] !== $mime) {
        return ['nombre' => null, 'error' => 'La extensión del archivo no coincide con su contenido real.'];
    }

    // 5) Debe poder leerse como imagen y tener un tamaño razonable.
    $info = @getimagesize($temporal);
    if ($info === false || $info['mime'] !== $mime) {
        return ['nombre' => null, 'error' => 'La imagen está dañada o no se puede leer.'];
    }
    [$ancho, $alto] = $info;
    if ($ancho < IMG_MIN_ANCHO || $alto < IMG_MIN_ALTO) {
        return ['nombre' => null, 'error' => 'La imagen es demasiado pequeña (mínimo ' . IMG_MIN_ANCHO . '×' . IMG_MIN_ALTO . ' píxeles).'];
    }
    if ($ancho * $alto > IMG_MAX_PIXELES) {
        return ['nombre' => null, 'error' => 'La imagen tiene demasiados píxeles (máximo 12 megapíxeles). Reduce su resolución.'];
    }

    // JPEG truncado: GD no protesta (decodifica "lo que hay" y rellena el resto),
    // así que se comprueba aparte que el archivo esté completo.
    if ($mime === 'image/jpeg' && !jpeg_esta_completo($temporal)) {
        return ['nombre' => null, 'error' => 'La imagen JPEG está dañada o incompleta. Prueba con otro archivo.'];
    }

    // 7) Nombre nuevo, aleatorio, con extensión deducida del MIME verificado.
    if (!asegurar_directorio_imagenes()) {
        return ['nombre' => null, 'error' => 'No se puede guardar la imagen: la carpeta de subidas no es escribible.'];
    }
    $nombre = 'c' . bin2hex(random_bytes(12)) . '.' . IMG_TIPOS[$mime];
    $destino = ruta_directorio_imagenes() . $nombre;

    // 6) Re-codificación con GD (descarta metadatos y cualquier carga oculta).
    if (extension_loaded('gd') && recodificar_imagen($temporal, $mime, $destino, $ancho, $alto)) {
        @chmod($destino, 0644);
        return ['nombre' => $nombre, 'error' => null];
    }

    // Alternativa si GD no está disponible: se mueve el archivo ya validado.
    if (!extension_loaded('gd') && move_uploaded_file($temporal, $destino)) {
        @chmod($destino, 0644);
        return ['nombre' => $nombre, 'error' => null];
    }

    return ['nombre' => null, 'error' => 'No se ha podido procesar la imagen: puede estar dañada o incompleta. Prueba con otro archivo.'];
}

/**
 * Comprueba que un archivo JPEG está COMPLETO (no truncado).
 *
 * Un JPEG termina su último bloque de datos con el marcador de fin de
 * imagen FFD9 (EOI), que debe aparecer DESPUÉS del último marcador de inicio
 * de datos FFDA (SOS). Dentro de los datos comprimidos un byte FF siempre va
 * seguido de 00 (relleno) o de un marcador de reinicio, así que estas dos
 * secuencias no pueden aparecer "por casualidad" en la parte de imagen.
 * Una miniatura incrustada en los metadatos tiene su propio SOS/EOI, pero va
 * ANTES de los datos de la imagen principal, por eso se mira el último de cada
 * marcador. Los bytes que haya después del EOI (p. ej. código añadido por un
 * atacante) no influyen: se descartan al re-codificar.
 *
 * @param string $ruta Ruta del archivo JPEG (ya limitado a 2 MB).
 * @return bool true si el archivo está completo.
 */
function jpeg_esta_completo(string $ruta): bool
{
    $datos = @file_get_contents($ruta);
    if ($datos === false) {
        return false;
    }
    $sos = strrpos($datos, "\xFF\xDA");
    $eoi = strrpos($datos, "\xFF\xD9");

    return $sos !== false && $eoi !== false && $eoi > $sos;
}

/**
 * Decodifica una imagen con GD y la vuelve a guardar (re-codificación).
 * Si es más ancha de IMG_ANCHO_GUARDADO se reduce, manteniendo la proporción.
 * Los PNG y WebP conservan la transparencia.
 *
 * @param string $origen  Ruta del archivo temporal ya validado.
 * @param string $mime    MIME verificado (image/jpeg, image/png o image/webp).
 * @param string $destino Ruta donde se guarda el resultado.
 * @param int    $ancho   Ancho original en píxeles.
 * @param int    $alto    Alto original en píxeles.
 * @return bool true si se guardó correctamente.
 */
function recodificar_imagen(string $origen, string $mime, string $destino, int $ancho, int $alto): bool
{
    $imagen = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($origen),
        'image/png'  => @imagecreatefrompng($origen),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origen) : false,
        default      => false,
    };
    if ($imagen === false) {
        return false;   // GD no pudo decodificarla (PNG o WebP dañados fallan aquí)
    }

    if ($ancho > IMG_ANCHO_GUARDADO) {
        $reducida = imagescale($imagen, IMG_ANCHO_GUARDADO);   // mantiene la proporción
        if ($reducida !== false) {
            imagedestroy($imagen);
            $imagen = $reducida;
        }
    }

    if ($mime !== 'image/jpeg') {
        imagealphablending($imagen, false);   // conserva la transparencia al guardar
        imagesavealpha($imagen, true);
    }

    $guardada = match ($mime) {
        'image/jpeg' => imagejpeg($imagen, $destino, 85),
        'image/png'  => imagepng($imagen, $destino, 6),
        'image/webp' => function_exists('imagewebp') ? imagewebp($imagen, $destino, 82) : false,
        default      => false,
    };
    imagedestroy($imagen);

    return $guardada;
}

/**
 * Borra del disco una imagen SUBIDA por un organizador.
 *
 * Solo borra archivos con el formato de nombre que genera este módulo
 * (c + 24 hexadecimales + extensión). Las imágenes de ejemplo (demo_*.jpg)
 * y cualquier valor raro de la BD nunca se borran. Si el archivo no existe,
 * no hace nada.
 *
 * @param string|null $nombre Valor de conciertos.imagen.
 * @return void
 */
function eliminar_imagen_concierto(?string $nombre): void
{
    if ($nombre !== null && preg_match('/^c[a-f0-9]{24}\.(jpg|png|webp)$/', $nombre) === 1) {
        $ruta = ruta_directorio_imagenes() . $nombre;
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }
}
