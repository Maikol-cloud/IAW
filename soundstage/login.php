<?php
/**
 * login.php
 * ---------------------------------------------------------------------
 * Inicio de sesión.
 *
 * Flujo:
 *   POST -> CSRF -> validar campos -> buscar usuario por email ->
 *           password_verify() -> iniciar_sesion_usuario() (regenera el id
 *           de sesión) -> redirige a dashboard.php, que envía a cada rol
 *           a su panel.
 *
 * SEGURIDAD: si el email no existe o la contraseña es incorrecta se da
 * SIEMPRE el mismo mensaje. Si dijéramos "ese email no existe", un
 * atacante podría descubrir qué correos están registrados (enumeración
 * de usuarios).
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/validaciones.php';
require_once __DIR__ . '/includes/modelo_usuarios.php';

redirigir_si_autenticado();

/**
 * Hash falso (de una contraseña que nadie usa). Si el email no existe,
 * se verifica la contraseña contra este hash para que la respuesta
 * tarde lo mismo que con un usuario real. Sin esto, un atacante podría
 * distinguir "email inexistente" (respuesta rápida) de "email existente"
 * (respuesta lenta, porque bcrypt tarda) midiendo tiempos.
 */
const HASH_FALSO = '$2y$10$36oNZ6JZEYQOXW54JOGHOuNUsbXeeNDVKHPfcN1pMW/k58UFKpWie';

$errores = [];
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf_o_error();

    $email    = mb_strtolower(dato_post('email'));
    $password = dato_post('password', false);

    $errores = validar_login($email, $password);

    if (empty($errores)) {
        $fila = buscar_usuario_por_email($email);

        // Si no hay usuario se compara con el hash falso (siempre falla).
        $hash_a_comprobar = $fila['password_hash'] ?? HASH_FALSO;
        $correcta = password_verify($password, $hash_a_comprobar);

        if ($fila !== null && $correcta) {
            iniciar_sesion_usuario($fila);
            flash('exito', 'Bienvenido/a, ' . $fila['nombre'] . '.');
            redirigir('/dashboard.php');
        }

        $errores['general'] = 'Correo electrónico o contraseña incorrectos.';
    }
}

$titulo_pagina = 'Iniciar sesión';
require __DIR__ . '/includes/header.php';
?>

<?php
// Panel lateral decorativo (comparte diseño con registro/login).
$lateral_titulo = 'Bienvenido de nuevo';
$lateral_texto = 'Entra en tu cuenta para gestionar tus inscripciones, valoraciones o conciertos.';
?>
<div class="auth-pagina">
<?php require __DIR__ . '/includes/lateral_auth.php'; ?>
<section class="formulario-caja">
    <h1>Iniciar sesión</h1>
    <p class="subtitulo">Accede a tu cuenta de <?= e(APP_NOMBRE) ?>.</p>

    <?php if (isset($errores['general'])): ?>
        <div class="aviso aviso-error" role="alert"><?= e($errores['general']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login.php')) ?>">
        <?= campo_csrf() ?>

        <div class="campo">
            <label for="email">Correo electrónico</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>"
                   required maxlength="150" autocomplete="email">
            <?php mostrar_error_campo($errores, 'email'); ?>
        </div>

        <div class="campo">
            <label for="password">Contraseña</label>
            <input type="password" id="password" name="password"
                   required maxlength="72" autocomplete="current-password">
            <?php mostrar_error_campo($errores, 'password'); ?>
        </div>

        <button type="submit" class="btn btn-oro btn-bloque">Entrar</button>
    </form>

    <p class="texto-centro">¿No tienes cuenta? <a href="<?= e(url('/registro.php')) ?>">Regístrate</a></p>
</section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
