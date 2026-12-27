<?php
/**
 * includes/footer.php
 * ---------------------------------------------------------------------
 * Pie común: cierra <main>, <body> y <html> abiertos por header.php.
 * Los enlaces cambian según haya o no sesión iniciada.
 */
$usuario_pie = usuario_actual();
?>
</main>
<footer class="pie">
    <div class="pie-interior">
        <div class="pie-marca">
            <span class="marca"><span class="marca-logo"><?= icono('musica', 18) ?></span><?= e(APP_NOMBRE) ?></span>
            <p>Descubre conciertos, reserva tu plaza y comparte tu opinión. Todo en un mismo sitio.</p>
        </div>
        <nav class="pie-enlaces" aria-label="Enlaces del pie">
            <a href="<?= e(url('/index.php')) ?>">Inicio</a>
            <a href="<?= e(url('/conciertos/listar.php')) ?>">Catálogo de conciertos</a>
            <?php if ($usuario_pie === null): ?>
                <a href="<?= e(url('/login.php')) ?>">Entrar</a>
                <a href="<?= e(url('/registro.php')) ?>">Crear cuenta</a>
            <?php else: ?>
                <a href="<?= e(url(ruta_panel($usuario_pie['rol']))) ?>">Mi panel</a>
            <?php endif; ?>
        </nav>
    </div>
    <p class="pie-copy">&copy; <?= e(date('Y')) ?> <?= e(APP_NOMBRE) ?> · Proyecto académico de gestión de conciertos</p>
</footer>
</body>
</html>
