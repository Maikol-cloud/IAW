<?php
/**
 * index.php
 * ---------------------------------------------------------------------
 * Portada pública de SOUNDSTAGE. Accesible sin sesión.
 *
 * Muestra: presentación (hero) con cifras reales, los próximos conciertos,
 * accesos por género y una explicación de cómo funciona la aplicación.
 * Todas las cifras y conciertos salen de la base de datos (nada fijo).
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/modelo_conciertos.php';
require_once __DIR__ . '/includes/modelo_estadisticas.php';
require_once __DIR__ . '/includes/componentes_concierto.php';

$estadisticas = obtener_estadisticas_publicas();

// Los 6 conciertos próximos más cercanos (mismos filtros que el catálogo, página 1).
$destacados = buscar_conciertos(filtros_concierto_por_defecto(), 1, 6)['conciertos'];

// Para el collage del hero: hasta 3 conciertos que tengan imagen real.
$collage = array_slice(array_filter($destacados, fn(array $c): bool => url_imagen_concierto($c['imagen'] ?? null) !== null), 0, 3);

$usuario = usuario_actual();
$titulo_pagina = 'Descubre conciertos';
require __DIR__ . '/includes/header.php';
?>

<!-- ============ HERO ============ -->
<section class="hero">
    <div class="hero-texto">
        <span class="hero-etiqueta"><?= icono('musica', 16) ?> Música en directo</span>
        <h1>Encuentra tu próximo <span class="texto-degradado">concierto</span></h1>
        <p class="hero-subtitulo">
            Explora el catálogo, reserva tu plaza en segundos y comparte tu opinión
            después del evento. Todo en un mismo sitio.
        </p>
        <div class="hero-botones">
            <a class="btn btn-primario" href="<?= e(url('/conciertos/listar.php')) ?>"><?= icono('buscar', 18) ?> Explorar conciertos</a>
            <?php if ($usuario === null): ?>
                <a class="btn btn-secundario" href="<?= e(url('/registro.php')) ?>">Crear cuenta gratis</a>
            <?php else: ?>
                <a class="btn btn-secundario" href="<?= e(url(ruta_panel($usuario['rol']))) ?>"><?= icono('panel', 18) ?> Ir a mi panel</a>
            <?php endif; ?>
        </div>

        <ul class="hero-cifras">
            <li><strong><?= (int) $estadisticas['proximos'] ?></strong><span>conciertos próximos</span></li>
            <li><strong><?= (int) $estadisticas['ciudades'] ?></strong><span>ciudades</span></li>
            <li><strong><?= (int) $estadisticas['reservas'] ?></strong><span>plazas reservadas</span></li>
        </ul>
    </div>

    <?php if (!empty($collage)): ?>
        <!-- Collage decorativo con imágenes reales de conciertos próximos -->
        <div class="hero-collage" aria-hidden="true">
            <?php foreach ($collage as $i => $c): ?>
                <img class="collage-<?= $i + 1 ?>" src="<?= e(url_imagen_concierto($c['imagen'])) ?>" alt="">
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ============ PRÓXIMOS CONCIERTOS ============ -->
<section class="seccion">
    <div class="seccion-cabecera">
        <h2>Próximos conciertos</h2>
        <a href="<?= e(url('/conciertos/listar.php')) ?>">Ver el catálogo completo <?= icono('flecha', 16) ?></a>
    </div>

    <?php if (empty($destacados)): ?>
        <div class="vacio"><p>Todavía no hay conciertos próximos. ¡Vuelve pronto!</p></div>
    <?php else: ?>
        <div class="rejilla">
            <?php foreach ($destacados as $concierto): ?>
                <?php render_tarjeta_concierto($concierto); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ============ EXPLORAR POR GÉNERO ============ -->
<section class="seccion">
    <div class="seccion-cabecera"><h2>Explora por género</h2></div>
    <div class="chips-generos">
        <?php foreach (GENEROS as $clave => $nombre): ?>
            <a class="chip genero-chip-<?= e($clave) ?>" href="<?= e(url('/conciertos/listar.php?genero=' . $clave)) ?>"><?= e($nombre) ?></a>
        <?php endforeach; ?>
    </div>
</section>

<!-- ============ CÓMO FUNCIONA ============ -->
<section class="seccion">
    <div class="seccion-cabecera"><h2>Cómo funciona</h2></div>
    <div class="pasos">
        <article class="paso">
            <span class="paso-icono"><?= icono('buscar', 24) ?></span>
            <h3>1. Descubre</h3>
            <p>Filtra por ciudad, fecha, género y precio para encontrar el concierto perfecto.</p>
        </article>
        <article class="paso">
            <span class="paso-icono"><?= icono('entrada', 24) ?></span>
            <h3>2. Reserva tu plaza</h3>
            <p>Inscríbete con un clic. Si cambias de planes, puedes cancelar antes del concierto.</p>
        </article>
        <article class="paso">
            <span class="paso-icono"><?= icono('estrella', 24) ?></span>
            <h3>3. Valora</h3>
            <p>Después del evento, puntúa de 1 a 5 estrellas y cuenta cómo fue tu experiencia.</p>
        </article>
    </div>
</section>

<?php if ($usuario === null): ?>
<!-- ============ LLAMADA A LA ACCIÓN ============ -->
<section class="banda-cta">
    <div>
        <h2>¿Listo para vivir la música en directo?</h2>
        <p>Crea tu cuenta gratis y empieza a reservar plazas hoy mismo.</p>
    </div>
    <a class="btn btn-primario" href="<?= e(url('/registro.php')) ?>">Crear cuenta</a>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
