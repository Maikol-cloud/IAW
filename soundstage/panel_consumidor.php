<?php
/**
 * panel_consumidor.php
 * ---------------------------------------------------------------------
 * Dashboard del CONSUMIDOR. Solo accesible con rol 'consumidor'.
 *
 * Muestra: sus próximas inscripciones, su historial de conciertos, los
 * conciertos disponibles para inscribirse, las valoraciones pendientes y
 * accesos rápidos.
 *
 * PRIVACIDAD: todas las consultas usan el id del usuario de la SESIÓN;
 * este panel no recibe ningún parámetro que permita ver datos de otros.
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/modelo_inscripciones.php';
require_once __DIR__ . '/includes/modelo_valoraciones.php';
require_once __DIR__ . '/includes/modelo_estadisticas.php';
require_once __DIR__ . '/includes/componentes_concierto.php';

requerir_rol('consumidor');

$sesion = usuario_actual();
$id = $sesion['id_usuario'];

$est = obtener_estadisticas_consumidor($id);

// Inscripciones del usuario separadas en próximas (las más cercanas primero) y pasadas (las más recientes primero).
$proximas = [];
$historial = [];
foreach (listar_inscripciones_usuario($id) as $fila) {
    if (es_finalizado($fila['fecha_hora'])) {
        $historial[] = $fila;
    } else {
        $proximas[] = $fila;
    }
}
$historial = array_reverse($historial);

$pendientes = listar_pendientes_valorar($id);
$disponibles = listar_conciertos_disponibles($id, 3);

$titulo_pagina = 'Mi panel';
require __DIR__ . '/includes/header.php';
?>

<div class="encabezado-pagina">
    <div>
        <h1>Hola, <?= e($sesion['nombre']) ?></h1>
        <p class="subtitulo">Tu actividad en <?= e(APP_NOMBRE) ?>.</p>
    </div>
    <a class="btn btn-primario" href="<?= e(url('/conciertos/listar.php')) ?>"><?= icono('buscar', 18) ?> Explorar conciertos</a>
</div>

<!-- ============ ESTADÍSTICAS ============ -->
<section class="estadisticas-panel" aria-label="Estadísticas">
    <article class="stat">
        <span class="stat-icono"><?= icono('entrada', 22) ?></span>
        <div><strong><?= $est['proximas'] ?></strong><span>Próximas inscripciones</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('reloj', 22) ?></span>
        <div><strong><?= $est['historial'] ?></strong><span>Conciertos en tu historial</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono stat-estrella"><?= icono('estrella', 22) ?></span>
        <div><strong><?= $est['pendientes'] ?></strong><span>Valoraciones pendientes</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('check', 22) ?></span>
        <div><strong><?= $est['valoraciones'] ?></strong><span>Valoraciones escritas</span></div>
    </article>
</section>

<!-- ============ ACCESOS RÁPIDOS ============ -->
<section class="seccion">
    <div class="seccion-cabecera"><h2>Accesos rápidos</h2></div>
    <div class="accesos">
        <a class="acceso" href="<?= e(url('/conciertos/listar.php')) ?>"><?= icono('buscar', 24) ?><strong>Explorar conciertos</strong><span>Busca y filtra el catálogo</span></a>
        <a class="acceso" href="<?= e(url('/inscripciones/listar.php')) ?>"><?= icono('entrada', 24) ?><strong>Mis inscripciones</strong><span>Próximas e historial</span></a>
        <a class="acceso" href="<?= e(url('/valoraciones/listar.php')) ?>"><?= icono('estrella', 24) ?><strong>Mis valoraciones</strong><span>Pendientes y escritas</span></a>
        <a class="acceso" href="<?= e(url('/conciertos/listar.php?con_plazas=1')) ?>"><?= icono('filtro', 24) ?><strong>Con plazas libres</strong><span>Solo los que aún tienen sitio</span></a>
    </div>
</section>

<div class="paneles-dos">
    <!-- ============ PRÓXIMAS INSCRIPCIONES ============ -->
    <section class="caja">
        <div class="seccion-cabecera">
            <h2>Próximas inscripciones</h2>
            <a href="<?= e(url('/inscripciones/listar.php')) ?>">Ver todas</a>
        </div>
        <?php if (empty($proximas)): ?>
            <p class="texto-suave">No tienes inscripciones próximas. ¡Mira los conciertos disponibles!</p>
        <?php else: ?>
            <div class="lista-compacta">
                <?php foreach (array_slice($proximas, 0, 4) as $c): ?>
                    <?php render_fila_concierto($c, '<span class="etiqueta etiqueta-verde">Inscrito</span>'); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ============ VALORACIONES PENDIENTES ============ -->
    <section class="caja">
        <div class="seccion-cabecera">
            <h2>Valoraciones pendientes</h2>
            <a href="<?= e(url('/valoraciones/listar.php')) ?>">Ver todas</a>
        </div>
        <?php if (empty($pendientes)): ?>
            <p class="texto-suave">No tienes conciertos pendientes de valorar.</p>
        <?php else: ?>
            <div class="lista-compacta">
                <?php foreach (array_slice($pendientes, 0, 4) as $c): ?>
                    <?php render_fila_concierto($c, '<a class="btn btn-primario btn-pequeno" href="'
                        . e(url('/valoraciones/crear.php?concierto=' . (int) $c['id_concierto'])) . '">' . icono('estrella', 14) . ' Valorar</a>'); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- ============ CONCIERTOS DISPONIBLES ============ -->
<section class="seccion">
    <div class="seccion-cabecera">
        <h2>Conciertos disponibles para ti</h2>
        <a href="<?= e(url('/conciertos/listar.php')) ?>">Ver el catálogo <?= icono('flecha', 16) ?></a>
    </div>
    <?php if (empty($disponibles)): ?>
        <div class="vacio"><p>Ahora mismo no hay conciertos nuevos con plazas libres.</p></div>
    <?php else: ?>
        <div class="rejilla">
            <?php foreach ($disponibles as $c): ?><?php render_tarjeta_concierto($c); ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ============ HISTORIAL ============ -->
<section class="caja caja-ancha">
    <div class="seccion-cabecera">
        <h2>Historial de conciertos</h2>
        <a href="<?= e(url('/inscripciones/listar.php')) ?>">Ver todo</a>
    </div>
    <?php if (empty($historial)): ?>
        <p class="texto-suave">Aquí aparecerán los conciertos a los que hayas asistido.</p>
    <?php else: ?>
        <div class="lista-compacta">
            <?php foreach (array_slice($historial, 0, 4) as $c): ?>
                <?php render_fila_concierto($c, '<span class="etiqueta etiqueta-gris">Finalizado</span>'); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
