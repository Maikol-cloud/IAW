<?php
/**
 * registro.php
 * ---------------------------------------------------------------------
 * Alta pública de nuevos usuarios.
 *
 * Flujo (patrón Post/Redirect/Get):
 *   GET  -> muestra el formulario vacío.
 *   POST -> verifica CSRF -> valida formato -> comprueba email duplicado
 *           -> crea el usuario -> aviso de éxito -> redirige a login.php.
 *           Si algo falla, vuelve a mostrar el formulario con los errores
 *           y conserva nombre y email (nunca la contraseña).
 *
 * El rol NO se lee del formulario: todo registro público es 'consumidor'.
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/validaciones.php';
require_once __DIR__ . '/includes/modelo_usuarios.php';

// Quien ya tiene sesión no necesita registrarse.
redirigir_si_autenticado();

$errores = [];
$nombre  = '';
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf_o_error();

    // Se lee cada campo. El email se normaliza (minúsculas) para que
    // "Ana@X.com" y "ana@x.com" se consideren la misma cuenta.
    // Se ignora a propósito cualquier campo "rol" que llegue en el POST.
    $nombre       = dato_post('nombre');
    $email        = mb_strtolower(dato_post('email'));
    $password     = dato_post('password', false);
    $confirmacion = dato_post('password2', false);

    $errores = validar_registro($nombre, $email, $password, $confirmacion);

    // Solo se consulta la BD si el formato del email es correcto.
    if (!isset($errores['email']) && email_existe($email)) {
        $errores['email'] = 'Ya existe una cuenta con ese correo electrónico.';
    }

    if (empty($errores)) {
        $id = crear_usuario_consumidor($nombre, $email, $password);

        if ($id === null) {
            // Otro usuario registró ese email justo ahora (error 1062).
            $errores['email'] = 'Ya existe una cuenta con ese correo electrónico.';
        } else {
            flash('exito', 'Cuenta creada correctamente. Ya puedes iniciar sesión.');
            redirigir('/login.php');
        }
    }
}

$titulo_pagina = 'Crear cuenta';
require __DIR__ . '/includes/header.php';
?>

<?php
// Panel lateral decorativo (comparte diseño con registro/login).
$lateral_titulo = 'Únete a la escena';
$lateral_texto = 'Crea tu cuenta gratis y empieza a reservar plazas en los mejores conciertos.';
?>
<div class="auth-pagina">
<?php require __DIR__ . '/includes/lateral_auth.php'; ?>
<section class="formulario-caja">
    <h1>Crear cuenta</h1>
    <p class="subtitulo">Regístrate para inscribirte en conciertos y valorarlos.</p>

    <?php if (!empty($errores)): ?>
        <div class="aviso aviso-error" role="alert">Revisa los campos marcados: hay errores en el formulario.</div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/registro.php')) ?>">
        <?= campo_csrf() ?>

        <div class="campo">
            <label for="nombre">Nombre</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($nombre) ?>"
                   required minlength="2" maxlength="100" autocomplete="name">
            <?php mostrar_error_campo($errores, 'nombre'); ?>
        </div>

        <div class="campo">
            <label for="email">Correo electrónico</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>"
                   required maxlength="150" autocomplete="email">
            <?php mostrar_error_campo($errores, 'email'); ?>
        </div>

        <div class="campo">
            <label for="password">Contraseña</label>
            <input type="password" id="password" name="password"
                   required minlength="8" maxlength="72" autocomplete="new-password">
            <small>Mínimo 8 caracteres, con al menos una letra y un número.</small>
            <?php mostrar_error_campo($errores, 'password'); ?>
        </div>

        <div class="campo">
            <label for="password2">Repite la contraseña</label>
            <input type="password" id="password2" name="password2"
                   required minlength="8" maxlength="72" autocomplete="new-password">
            <?php mostrar_error_campo($errores, 'password2'); ?>
        </div>

        <button type="submit" class="btn btn-oro btn-bloque">Crear cuenta</button>
    </form>

    <p class="texto-centro">¿Ya tienes cuenta? <a href="<?= e(url('/login.php')) ?>">Inicia sesión</a></p>
</section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
