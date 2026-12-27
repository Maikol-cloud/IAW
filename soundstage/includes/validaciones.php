<?php
/**
 * includes/validaciones.php
 * ---------------------------------------------------------------------
 * Validación de formularios en el servidor (backend).
 *
 * La validación HTML5 del navegador (required, type="email"...) mejora
 * la experiencia, pero se puede saltar fácilmente (herramientas de
 * desarrollador, curl...). Por eso TODO se vuelve a validar aquí.
 *
 * Convención: cada validador devuelve un array de errores
 *   ['campo' => 'mensaje específico'].
 * Si el array está vacío, los datos son válidos.
 */

/**
 * Lee un campo de $_POST de forma segura y siempre como string.
 *
 * Si alguien envía "nombre[]=x", PHP lo recibe como array y al tratarlo
 * como texto daría un aviso; aquí cualquier valor que no sea texto se
 * convierte en cadena vacía.
 *
 * @param string $campo   Nombre del campo del formulario.
 * @param bool   $recortar true para quitar espacios al principio y al final.
 *                        Las contraseñas NO se recortan (los espacios
 *                        pueden ser parte de la contraseña).
 * @return string
 */
function dato_post(string $campo, bool $recortar = true): string
{
    $valor = $_POST[$campo] ?? '';

    if (!is_string($valor)) {
        return '';
    }

    return $recortar ? trim($valor) : $valor;
}

/**
 * Valida los datos del formulario de registro.
 * No consulta la BD: la comprobación de email duplicado se hace aparte.
 *
 * @param string $nombre        Nombre (ya recortado).
 * @param string $email         Email (ya recortado y en minúsculas).
 * @param string $password      Contraseña tal cual se escribió.
 * @param string $confirmacion  Repetición de la contraseña.
 * @return array<string,string> Errores por campo (vacío si todo es correcto).
 */
function validar_registro(string $nombre, string $email, string $password, string $confirmacion): array
{
    $errores = [];

    // Nombre: obligatorio, 2-100 caracteres, sin caracteres de control.
    if ($nombre === '') {
        $errores['nombre'] = 'El nombre es obligatorio.';
    } elseif (mb_strlen($nombre) < 2) {
        $errores['nombre'] = 'El nombre debe tener al menos 2 caracteres.';
    } elseif (mb_strlen($nombre) > 100) {
        $errores['nombre'] = 'El nombre no puede superar los 100 caracteres.';
    } elseif (preg_match('/[\x00-\x1F\x7F]/', $nombre)) {
        $errores['nombre'] = 'El nombre contiene caracteres no permitidos.';
    }

    // Email: obligatorio, formato válido y máximo 150 (tamaño de la columna).
    $error_email = validar_email($email);
    if ($error_email !== null) {
        $errores['email'] = $error_email;
    }

    // Contraseña: obligatoria, 8 a 72 bytes, con al menos una letra y un número.
    // El máximo es 72 BYTES porque bcrypt (el algoritmo de password_hash)
    // ignora lo que exceda de 72 bytes: permitir más daría una falsa seguridad.
    if ($password === '') {
        $errores['password'] = 'La contraseña es obligatoria.';
    } elseif (strlen($password) < 8) {
        $errores['password'] = 'La contraseña debe tener al menos 8 caracteres.';
    } elseif (strlen($password) > 72) {
        $errores['password'] = 'La contraseña no puede superar los 72 caracteres.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errores['password'] = 'La contraseña debe incluir al menos una letra y un número.';
    }

    // Confirmación: obligatoria y exactamente igual a la contraseña.
    if ($confirmacion === '') {
        $errores['password2'] = 'Debes repetir la contraseña.';
    } elseif ($password !== $confirmacion) {
        $errores['password2'] = 'Las contraseñas no coinciden.';
    }

    return $errores;
}

/**
 * Valida los datos del formulario de login (solo campos vacíos y formato).
 * Que el email exista y la contraseña sea correcta lo decide login.php.
 *
 * @param string $email    Email recortado y en minúsculas.
 * @param string $password Contraseña tal cual se escribió.
 * @return array<string,string> Errores por campo.
 */
function validar_login(string $email, string $password): array
{
    $errores = [];

    $error_email = validar_email($email);
    if ($error_email !== null) {
        $errores['email'] = $error_email;
    }

    if ($password === '') {
        $errores['password'] = 'La contraseña es obligatoria.';
    }

    return $errores;
}

/**
 * Valida un email: obligatorio, formato correcto y longitud máxima.
 * Reutilizada por registro y login para no duplicar código.
 *
 * @param string $email Email ya recortado.
 * @return string|null Mensaje de error, o null si es válido.
 */
function validar_email(string $email): ?string
{
    if ($email === '') {
        return 'El correo electrónico es obligatorio.';
    }
    if (strlen($email) > 150) {
        return 'El correo electrónico no puede superar los 150 caracteres.';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'El formato del correo electrónico no es válido (ejemplo: nombre@dominio.com).';
    }
    return null;
}

/**
 * Imprime el mensaje de error de un campo (si lo tiene) bajo su input.
 * El mensaje se escapa con e() por coherencia, aunque lo escribimos nosotros.
 *
 * @param array<string,string> $errores Errores devueltos por un validador.
 * @param string               $campo   Nombre del campo.
 * @return void
 */
function mostrar_error_campo(array $errores, string $campo): void
{
    if (isset($errores[$campo])) {
        echo '<span class="error-campo">' . e($errores[$campo]) . '</span>';
    }
}

// =====================================================================
// VALIDACIONES DEL MÓDULO DE CONCIERTOS
// =====================================================================

/**
 * Lee un identificador numérico positivo de $_GET o $_POST.
 *
 * @param array  $origen $_GET o $_POST.
 * @param string $campo  Nombre del parámetro.
 * @return int|null El id (>= 1) o null si falta o no es un entero válido.
 */
function leer_id(array $origen, string $campo = 'id'): ?int
{
    $valor = $origen[$campo] ?? null;
    if (!is_string($valor) && !is_int($valor)) {
        return null;
    }
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

/**
 * Lee del POST los campos del formulario de concierto (todo como texto).
 *
 * @return array<string,string> titulo, artista, descripcion, genero,
 *                              ciudad, fecha_hora, precio, aforo.
 */
function leer_datos_concierto(): array
{
    return [
        'titulo'      => dato_post('titulo'),
        'artista'     => dato_post('artista'),
        'descripcion' => dato_post('descripcion'),
        'genero'      => dato_post('genero'),
        'ciudad'      => dato_post('ciudad'),
        'fecha_hora'  => dato_post('fecha_hora'),
        'precio'      => dato_post('precio'),
        'aforo'       => dato_post('aforo'),
    ];
}

/**
 * Valida los datos de un concierto (crear y editar usan la misma función).
 *
 * Valida: campos obligatorios, longitudes, género dentro de la lista
 * permitida, fecha con formato correcto y FUTURA, precio >= 0 con hasta
 * 2 decimales y aforo entero entre 1 y 100.000.
 * (La regla "aforo >= inscritos actuales" depende de la BD y se
 * comprueba en actualizar_concierto().)
 *
 * @param array<string,string> $d Datos leídos con leer_datos_concierto().
 * @return array<string,string> Errores por campo (vacío si todo es correcto).
 */
function validar_concierto(array $d): array
{
    $errores = [];
    $control = '/[\x00-\x1F\x7F]/';

    // Textos obligatorios: título, artista y ciudad.
    // [nombre con artículo, terminación de "obligatorio/a", mínimo, máximo]
    $textos = [
        'titulo'  => ['El título', 'obligatorio', 3, 150],
        'artista' => ['La banda o artista', 'obligatoria', 2, 100],
        'ciudad'  => ['La ciudad', 'obligatoria', 2, 80],
    ];
    foreach ($textos as $campo => [$nombre, $obligatorio, $min, $max]) {
        $largo = mb_strlen($d[$campo]);
        if ($d[$campo] === '') {
            $errores[$campo] = $nombre . ' es ' . $obligatorio . '.';
        } elseif ($largo < $min) {
            $errores[$campo] = $nombre . ' debe tener al menos ' . $min . ' caracteres.';
        } elseif ($largo > $max) {
            $errores[$campo] = $nombre . ' no puede superar los ' . $max . ' caracteres.';
        } elseif (preg_match($control, $d[$campo])) {
            $errores[$campo] = $nombre . ' contiene caracteres no permitidos.';
        }
    }

    // Descripción: opcional, máximo 2000 (se permiten saltos de línea).
    if (mb_strlen($d['descripcion']) > 2000) {
        $errores['descripcion'] = 'La descripción no puede superar los 2000 caracteres.';
    } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $d['descripcion'])) {
        $errores['descripcion'] = 'La descripción contiene caracteres no permitidos.';
    }

    // Género: lista blanca (el catálogo GENEROS coincide con el ENUM de la BD).
    if ($d['genero'] === '') {
        $errores['genero'] = 'Selecciona un género.';
    } elseif (!isset(GENEROS[$d['genero']])) {
        $errores['genero'] = 'El género seleccionado no es válido.';
    }

    // Fecha y hora: formato exacto de <input type="datetime-local"> y futura.
    if ($d['fecha_hora'] === '') {
        $errores['fecha_hora'] = 'La fecha y la hora son obligatorias.';
    } else {
        $fecha = DateTime::createFromFormat('Y-m-d\TH:i', $d['fecha_hora']);
        if ($fecha === false || $fecha->format('Y-m-d\TH:i') !== $d['fecha_hora']) {
            $errores['fecha_hora'] = 'La fecha y la hora no tienen un formato válido.';
        } elseif ($fecha->getTimestamp() <= time()) {
            $errores['fecha_hora'] = 'La fecha y la hora deben ser posteriores al momento actual.';
        }
    }

    // Precio: obligatorio (0 = gratis), no negativo, máximo 2 decimales.
    if ($d['precio'] === '') {
        $errores['precio'] = 'El precio es obligatorio (escribe 0 si la entrada es gratuita).';
    } elseif (!preg_match('/^\d{1,4}([.,]\d{1,2})?$/', $d['precio'])) {
        $errores['precio'] = 'El precio debe ser un número no negativo, con hasta 2 decimales y máximo 9999,99 (ejemplo: 25,50).';
    }

    // Aforo: entero entre 1 y 100.000.
    if ($d['aforo'] === '') {
        $errores['aforo'] = 'El aforo es obligatorio.';
    } elseif (!preg_match('/^\d+$/', $d['aforo']) || (int) $d['aforo'] < 1) {
        $errores['aforo'] = 'El aforo debe ser un número entero mayor que 0.';
    } elseif ((int) $d['aforo'] > 100000) {
        $errores['aforo'] = 'El aforo no puede superar las 100.000 personas.';
    }

    return $errores;
}

/**
 * Convierte datos ya validados al formato que espera la base de datos.
 *
 *  - fecha_hora: 'Y-m-d\TH:i' (formulario) -> 'Y-m-d H:i:s' (MySQL).
 *  - precio: admite coma decimal -> '30.50' (siempre con punto, 2 decimales).
 *  - aforo: texto -> entero.
 *  - descripcion: cadena vacía -> NULL (la columna admite NULL).
 *
 * @param array<string,string> $d Datos que han superado validar_concierto().
 * @return array Datos listos para crear_concierto() / actualizar_concierto().
 */
function convertir_datos_concierto(array $d): array
{
    $fecha = DateTime::createFromFormat('Y-m-d\TH:i', $d['fecha_hora']);

    return [
        'titulo'      => $d['titulo'],
        'artista'     => $d['artista'],
        'descripcion' => $d['descripcion'] === '' ? null : $d['descripcion'],
        'genero'      => $d['genero'],
        'ciudad'      => $d['ciudad'],
        'fecha_hora'  => $fecha->format('Y-m-d H:i:s'),
        'precio'      => number_format((float) str_replace(',', '.', $d['precio']), 2, '.', ''),
        'aforo'       => (int) $d['aforo'],
    ];
}

/**
 * Normaliza y valida los filtros del listado (búsqueda, ubicación, fechas,
 * estado, orden y página) a partir de $_GET.
 *
 * Cualquier valor no válido se sustituye por su valor por defecto, de
 * modo que una URL manipulada nunca rompe el listado. La única excepción
 * es el rango de fechas incoherente, que además genera un mensaje.
 * Las claves de orden deben coincidir con ORDEN_CONCIERTOS del modelo.
 *
 * @param array  $get            Normalmente $_GET.
 * @param string $estado_defecto 'proximos' (catálogo) o 'todos' (mis conciertos).
 * @return array{0:array,1:string[]} [filtros normalizados, mensajes de error].
 */
function normalizar_filtros_concierto(array $get, string $estado_defecto): array
{
    $errores = [];
    $texto = static function (string $clave, int $max) use ($get): string {
        $v = isset($get[$clave]) && is_string($get[$clave]) ? trim($get[$clave]) : '';
        return mb_substr($v, 0, $max);
    };
    $fecha = static function (string $clave) use ($get): string {
        $v = isset($get[$clave]) && is_string($get[$clave]) ? trim($get[$clave]) : '';
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d !== false && $d->format('Y-m-d') === $v) ? $v : '';
    };

    $filtros = [
        'q'      => $texto('q', 100),
        'ciudad' => $texto('ciudad', 80),
        'desde'  => $fecha('desde'),
        'hasta'  => $fecha('hasta'),
        'genero' => '',
        'precio_max' => '',
        'con_plazas' => '',
        'estado' => $estado_defecto,
        'orden'  => 'fecha',
        'dir'    => 'asc',
        'pagina' => 1,
    ];

    // Filtros combinados adicionales (se suman a búsqueda, ciudad, fechas y estado).
    // Género: solo valores del catálogo GENEROS (lista blanca).
    if (isset($get['genero']) && is_string($get['genero']) && isset(GENEROS[$get['genero']])) {
        $filtros['genero'] = $get['genero'];
    }
    // Precio máximo: número >= 0 con hasta 2 decimales (se admite coma). Si es inválido se ignora y se avisa.
    if (isset($get['precio_max']) && is_string($get['precio_max']) && trim($get['precio_max']) !== '') {
        $precio = str_replace(',', '.', trim($get['precio_max']));
        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $precio)) {
            $filtros['precio_max'] = $precio;
        } else {
            $errores[] = 'El precio máximo no es válido (usa un número como 30 o 25,50). Se ha ignorado ese filtro.';
        }
    }
    // Solo conciertos con plazas libres (casilla marcada = '1').
    if (($get['con_plazas'] ?? '') === '1') {
        $filtros['con_plazas'] = '1';
    }

    if (isset($get['estado']) && in_array($get['estado'], ['proximos', 'finalizados', 'todos'], true)) {
        $filtros['estado'] = $get['estado'];
    }
    if (isset($get['orden']) && in_array($get['orden'], ['nombre', 'banda', 'fecha'], true)) {
        $filtros['orden'] = $get['orden'];
    }
    if (isset($get['dir']) && in_array($get['dir'], ['asc', 'desc'], true)) {
        $filtros['dir'] = $get['dir'];
    }
    $pagina = leer_id($get, 'pagina');
    $filtros['pagina'] = $pagina ?? 1;

    // Validación de fechas: "desde" no puede ser posterior a "hasta".
    if ($filtros['desde'] !== '' && $filtros['hasta'] !== '' && $filtros['desde'] > $filtros['hasta']) {
        $errores[] = 'La fecha "desde" no puede ser posterior a la fecha "hasta". Se ha ignorado el filtro de fechas.';
        $filtros['desde'] = '';
        $filtros['hasta'] = '';
    }

    return [$filtros, $errores];
}

// =====================================================================
// VALIDACIONES DEL MÓDULO DE VALORACIONES
// =====================================================================

/**
 * Lee del POST los campos del formulario de valoración (como texto).
 *
 * @return array{puntuacion:string,comentario:string}
 */
function leer_datos_valoracion(): array
{
    return [
        'puntuacion' => dato_post('puntuacion'),
        'comentario' => dato_post('comentario'),
    ];
}

/**
 * Valida una valoración: puntuación obligatoria de 1 a 5 y reseña opcional.
 *
 * La puntuación debe ser exactamente un dígito del 1 al 5. El frontend
 * (radios con "required") ya lo garantiza, pero se vuelve a comprobar
 * aquí porque el navegador se puede manipular.
 * La reseña puede dejarse en blanco; si se escribe, debe tener entre 10
 * y 1000 caracteres (para evitar reseñas vacías de contenido como "ok").
 *
 * @param array{puntuacion:string,comentario:string} $d Datos de leer_datos_valoracion().
 * @return array<string,string> Errores por campo (vacío si todo es correcto).
 */
function validar_valoracion(array $d): array
{
    $errores = [];

    if ($d['puntuacion'] === '') {
        $errores['puntuacion'] = 'Selecciona una puntuación de 1 a 5 estrellas.';
    } elseif (!preg_match('/^[1-5]$/', $d['puntuacion'])) {
        $errores['puntuacion'] = 'La puntuación debe ser un número entero entre 1 y 5.';
    }

    if ($d['comentario'] !== '') {
        $largo = mb_strlen($d['comentario']);
        if ($largo < 10) {
            $errores['comentario'] = 'Si escribes una reseña debe tener al menos 10 caracteres (o déjala en blanco). Ahora tiene ' . $largo . '.';
        } elseif ($largo > 1000) {
            $errores['comentario'] = 'La reseña no puede superar los 1000 caracteres (tiene ' . $largo . ').';
        } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $d['comentario'])) {
            $errores['comentario'] = 'La reseña contiene caracteres no permitidos.';
        }
    }

    return $errores;
}
