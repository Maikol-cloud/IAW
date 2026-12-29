<?php
/**
 * config/auth.php
 * ---------------------------------------------------------------------
 * Núcleo de autenticación y seguridad de SOUNDSTAGE.
 *
 * Todas las páginas lo cargan con require_once ANTES de escribir
 * cualquier HTML. Al cargarse hace tres cosas:
 *   1. Inicia la sesión de forma segura.
 *   2. Registra el manejador global de errores (lleva a error.php).
 *   3. Deja disponibles las funciones de:
 *        - sesión y usuario actual,
 *        - control de acceso por login y por rol,
 *        - protección CSRF,
 *        - mensajes flash (avisos de un solo uso).
 *
 * No hace consultas SQL: los datos del usuario los trae
 * includes/modelo_usuarios.php. Aquí solo se guarda en sesión lo mínimo
 * (id, nombre, email, rol). NUNCA se guarda el hash de la contraseña.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../includes/funciones.php';

/** Nombre propio de la cookie de sesión (evita chocar con otras apps de localhost). */
const SESION_NOMBRE = 'SOUNDSTAGE_SESION';

/** Roles válidos y su nombre visible. Las claves coinciden con el ENUM de usuarios.rol. */
const ROLES = [
    'organizador' => 'Organizador',
    'consumidor'  => 'Consumidor',
];

// =====================================================================
// 0. CABECERAS DE SEGURIDAD HTTP
// =====================================================================

/**
 * Envía cabeceras HTTP que endurecen la aplicación frente a ataques habituales.
 * Se llama una vez al cargar este archivo (antes de cualquier salida HTML).
 *
 *  - X-Frame-Options: SAMEORIGIN  -> otra web no puede incrustar nuestras páginas
 *    en un <iframe> (evita el "clickjacking": engañar al usuario para que pulse
 *    botones ocultos como "Inscribirme" o "Eliminar").
 *  - X-Content-Type-Options: nosniff -> el navegador respeta el tipo de contenido
 *    declarado y no "adivina" que un archivo subido es un script.
 *  - Referrer-Policy: same-origin -> las URL de la aplicación no se envían a
 *    otros sitios cuando se sigue un enlace externo.
 *
 * (No se define Content-Security-Policy porque la interfaz usa pequeños
 * atributos en línea, como los confirm() de los botones de borrar, y una política
 * estricta los bloquearía.)
 *
 * @return void
 */
function enviar_cabeceras_seguridad(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

// =====================================================================
// 1. SESIÓN
// =====================================================================

/**
 * Inicia la sesión PHP con una configuración segura (si no estaba iniciada).
 *
 * - use_strict_mode: PHP rechaza identificadores de sesión que él no haya
 *   creado, lo que dificulta los ataques de "fijación de sesión".
 * - use_only_cookies: el id nunca viaja en la URL (podría filtrarse).
 * - httponly: JavaScript no puede leer la cookie (mitiga robo por XSS).
 * - samesite=Lax: el navegador no envía la cookie en peticiones POST
 *   originadas en otros sitios (refuerzo contra CSRF).
 * - secure: solo se activa si la página se sirve por HTTPS.
 *
 * Es idempotente: llamarla varias veces no causa errores.
 *
 * @return void
 */
function iniciar_sesion_segura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(SESION_NOMBRE);

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,        // la cookie desaparece al cerrar el navegador
        'path'     => '/',
        'httponly' => true,
        'secure'   => $https,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Devuelve los datos del usuario autenticado, o null si es un visitante.
 *
 * @return array{id_usuario:int,nombre:string,email:string,rol:string}|null
 */
function usuario_actual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/**
 * Indica si hay un usuario con sesión iniciada.
 *
 * @return bool
 */
function esta_autenticado(): bool
{
    return usuario_actual() !== null;
}

/**
 * Indica si el usuario autenticado tiene el rol indicado.
 *
 * @param string $rol 'organizador' o 'consumidor'.
 * @return bool
 */
function tiene_rol(string $rol): bool
{
    $usuario = usuario_actual();
    return $usuario !== null && $usuario['rol'] === $rol;
}

/**
 * Devuelve el nombre visible de un rol ('organizador' -> 'Organizador').
 *
 * @param string $rol Valor guardado en usuarios.rol.
 * @return string
 */
function nombre_rol(string $rol): string
{
    return ROLES[$rol] ?? $rol;
}

/**
 * Devuelve la ruta del panel (dashboard) que corresponde a un rol.
 * Es el único sitio donde se decide "a dónde va cada rol".
 *
 * @param string $rol 'organizador' o 'consumidor'.
 * @return string Ruta interna del panel.
 */
function ruta_panel(string $rol): string
{
    return $rol === 'organizador' ? '/panel_organizador.php' : '/panel_consumidor.php';
}

/**
 * Guarda en sesión al usuario que acaba de autenticarse correctamente.
 *
 * session_regenerate_id(true) cambia el identificador de sesión y borra
 * el antiguo. Es OBLIGATORIO hacerlo en el login: si un atacante hubiera
 * conseguido fijar el id de sesión de la víctima antes de que entrara,
 * ese id dejaría de ser válido en el momento del login.
 *
 * También se descarta el token CSRF anterior: al cambiar el nivel de
 * privilegio (de visitante a usuario) se genera uno nuevo.
 *
 * @param array $fila Fila de la tabla usuarios (id_usuario, nombre, email, rol).
 * @return void
 */
function iniciar_sesion_usuario(array $fila): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);

    $_SESSION['usuario'] = [
        'id_usuario' => (int) $fila['id_usuario'],
        'nombre'     => $fila['nombre'],
        'email'      => $fila['email'],
        'rol'        => $fila['rol'],
    ];
}

/**
 * Destruye por completo la sesión actual (logout).
 *
 * Los tres pasos son necesarios:
 *  1. Vaciar $_SESSION (borra los datos en memoria).
 *  2. Borrar la cookie del navegador (con los mismos parámetros con
 *     los que se creó, si no el navegador no la elimina).
 *  3. session_destroy() (borra el archivo de sesión del servidor).
 *
 * @return void
 */
function cerrar_sesion(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }

    session_destroy();
}

// =====================================================================
// 2. CONTROL DE ACCESO
// =====================================================================

/**
 * Redirige a error.php con el código indicado y detiene el script.
 *
 * @param int|string $codigo 400, 403, 404, 405, 500 o 'csrf'.
 * @return void  No devuelve el control: termina el script con exit.
 */
function ir_a_error($codigo): void
{
    redirigir('/error.php?codigo=' . urlencode((string) $codigo));
}

/**
 * Protege una página privada: exige haber iniciado sesión.
 *
 * Se llama en la primera línea útil de cada página privada. Si el
 * visitante no tiene sesión, se le envía al login con un aviso.
 * Esta comprobación se hace en el SERVIDOR: ocultar un enlace en el
 * menú no protege nada si alguien escribe la URL a mano.
 *
 * @return void
 */
function requerir_login(): void
{
    if (!esta_autenticado()) {
        flash('error', 'Debes iniciar sesión para acceder a esa página.');
        redirigir('/login.php');
    }
}

/**
 * Protege una página para un rol concreto.
 *
 * Primero exige login; después, si el rol no coincide, responde con
 * el error 403 (prohibido). Ejemplo: un consumidor que escribe la URL
 * de concierto_crear.php acaba en error.php, no en el formulario.
 *
 * @param string $rol Rol requerido: 'organizador' o 'consumidor'.
 * @return void
 */
function requerir_rol(string $rol): void
{
    requerir_login();

    if (!tiene_rol($rol)) {
        ir_a_error(403);
    }
}

/**
 * Para login y registro: si ya hay sesión, no tiene sentido mostrarlos,
 * así que se envía al usuario a su panel.
 *
 * @return void
 */
function redirigir_si_autenticado(): void
{
    $usuario = usuario_actual();
    if ($usuario !== null) {
        redirigir(ruta_panel($usuario['rol']));
    }
}

/**
 * Exige que la petición sea POST; si no, error 405.
 * Se usa en las páginas que solo procesan datos (logout, eliminar...).
 *
 * @return void
 */
function exigir_metodo_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        ir_a_error(405);
    }
}

// =====================================================================
// 3. PROTECCIÓN CSRF
// =====================================================================

/**
 * Devuelve el token CSRF de la sesión, creándolo si no existe.
 *
 * CSRF: una web maliciosa hace que el navegador de la víctima envíe un
 * formulario a SOUNDSTAGE aprovechando que ya tiene sesión abierta. Para
 * evitarlo, cada formulario lleva un token secreto aleatorio que solo
 * conoce nuestra sesión; la web atacante no puede adivinarlo.
 * random_bytes() es criptográficamente seguro (rand() no lo es).
 *
 * @return string Token de 64 caracteres hexadecimales.
 */
function token_csrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Devuelve el <input> oculto con el token, para pegarlo en cada <form> POST.
 *
 * @return string HTML del campo oculto.
 */
function campo_csrf(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(token_csrf()) . '">';
}

/**
 * Comprueba si el token recibido coincide con el de la sesión.
 *
 * Se usa hash_equals() y no "===": compara en tiempo constante, de modo
 * que un atacante no puede deducir el token midiendo cuánto tarda.
 *
 * @param mixed $token Valor recibido en $_POST['csrf_token'].
 * @return bool true si es válido.
 */
function verificar_csrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Verifica el token del POST actual; si no es válido, corta con error.
 * Se llama al principio del procesamiento de CUALQUIER formulario POST.
 *
 * @return void
 */
function verificar_csrf_o_error(): void
{
    if (!verificar_csrf($_POST['csrf_token'] ?? null)) {
        ir_a_error('csrf');
    }
}

// =====================================================================
// 4. MENSAJES FLASH
// =====================================================================

/**
 * Guarda un aviso que se mostrará UNA sola vez en la siguiente página.
 *
 * Se usa con el patrón Post/Redirect/Get: tras procesar un formulario se
 * guarda el aviso, se redirige, y la página destino lo muestra y lo borra.
 * Así, al pulsar F5 no se vuelve a enviar el formulario.
 *
 * @param string $tipo    'exito', 'error' o 'info' (clase CSS del aviso).
 * @param string $mensaje Texto del aviso (se escapará al mostrarlo).
 * @return void
 */
function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

/**
 * Imprime los avisos pendientes y los elimina de la sesión.
 * Lo llama header.php, por lo que se muestran en todas las páginas.
 *
 * @return void
 */
function mostrar_flashes(): void
{
    $avisos = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    foreach ($avisos as $aviso) {
        $tipo = in_array($aviso['tipo'], ['exito', 'error', 'info'], true) ? $aviso['tipo'] : 'info';
        echo '<div class="aviso aviso-' . $tipo . '" role="alert">' . e($aviso['mensaje']) . '</div>' . "\n";
    }
}

// =====================================================================
// 5. MANEJO GLOBAL DE ERRORES
// =====================================================================

/**
 * Captura cualquier excepción no controlada (fallo de MySQL, etc.)
 * y lleva al usuario a error.php en lugar de mostrarle un volcado técnico.
 *
 * - El error real siempre se registra en el log de PHP.
 * - En entorno 'desarrollo' el detalle se pasa a error.php por sesión para
 *   poder depurar; en 'produccion' nunca se muestra.
 * - Si el error ocurre en la propia error.php, o ya se envió HTML, se
 *   muestra un mensaje mínimo para evitar un bucle de redirecciones.
 *
 * @param Throwable $ex Excepción no capturada.
 * @return void
 */
function manejar_excepcion(Throwable $ex): void
{
    error_log('[SOUNDSTAGE] ' . get_class($ex) . ': ' . $ex->getMessage()
        . ' en ' . $ex->getFile() . ':' . $ex->getLine());

    $en_error_php = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'error.php';

    if ($en_error_php || headers_sent()) {
        http_response_code(500);
        echo 'Ha ocurrido un error inesperado. Inténtalo de nuevo más tarde.';
        exit;
    }

    if (ENTORNO === 'desarrollo') {
        $_SESSION['error_detalle'] = get_class($ex) . ': ' . $ex->getMessage()
            . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')';
    }

    ir_a_error(500);
}

// ---------------------------------------------------------------------
// Arranque: al incluir este archivo se inicia la sesión y se registra
// el manejador de errores.
// ---------------------------------------------------------------------
enviar_cabeceras_seguridad();
iniciar_sesion_segura();
set_exception_handler('manejar_excepcion');
