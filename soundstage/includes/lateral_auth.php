<?php
/**
 * includes/lateral_auth.php
 * ---------------------------------------------------------------------
 * Panel lateral decorativo de las páginas de acceso (login y registro).
 *
 * Variables que debe definir la página que lo incluye:
 *   string $lateral_titulo  Título del panel.
 *   string $lateral_texto   Frase de presentación.
 */
?>
<aside class="auth-lateral">
    <span class="marca"><span class="marca-logo"><?= icono('musica', 18) ?></span><?= e(APP_NOMBRE) ?></span>
    <h2><?= e($lateral_titulo) ?></h2>
    <p><?= e($lateral_texto) ?></p>
    <ul class="auth-lista">
        <li><span class="icono-caja"><?= icono('buscar', 18) ?></span><span>Descubre conciertos por ciudad, fecha, género y precio.</span></li>
        <li><span class="icono-caja"><?= icono('entrada', 18) ?></span><span>Reserva tu plaza con un clic y cancela cuando quieras.</span></li>
        <li><span class="icono-caja"><?= icono('estrella', 18) ?></span><span>Valora los conciertos a los que asististe.</span></li>
    </ul>
</aside>
