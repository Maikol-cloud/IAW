<?php
/**
 * panel_organizador.php
 * ---------------------------------------------------------------------
 * Dashboard del ORGANIZADOR. Solo accesible con rol 'organizador'.
 *
 * Muestra estadísticas calculadas en el momento solo de SUS conciertos:
 * conciertos creados, próximos, inscripciones, ocupación, media de
 * valoraciones e ingresos estimados; la ocupación de cada próximo
 * evento; las últimas inscripciones y valoraciones; y accesos rápidos.
 *
 * Todas las consultas filtran por el id del organizador de la SESIÓN
 * (ver includes/modelo_estadisticas.php): nunca se mezclan datos ajenos.
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/modelo_estadisticas.php';
require_once __DIR__ . '/includes/componentes_concierto.php';

requerir_rol('organizador');

$sesion = usuario_actual();
$id = $sesion['id_usuario'];

$est = obtener_estadisticas_organizador($id);
$proximos = listar_proximos_organizador($id, 5);
$ultimas_inscripciones = listar_ultimas_inscripciones_organizador($id, 5);
$ultimas_valoraciones = listar_ultimas_valoraciones_organizador($id, 4);

$titulo_pagina = 'Panel de organizador';
require __DIR__ . '/includes/header.php';
?>

<div class="encabezado-pagina">
    <div>
        <h1>Hola, <?= e($sesion['nombre']) ?></h1>
        <p class="subtitulo">Este es el resumen de tus conciertos.</p>
    </div>
    <a class="btn btn-primario" href="<?= e(url('/conciertos/crear.php')) ?>"><?= icono('mas', 18) ?> Crear concierto</a>
</div>

<!-- ============ ESTADÍSTICAS ============ -->
<section class="estadisticas-panel" aria-label="Estadísticas">
    <article class="stat">
        <span class="stat-icono"><?= icono('calendario', 22) ?></span>
        <div><strong><?= $est['total_conciertos'] ?></strong><span>Conciertos creados</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('reloj', 22) ?></span>
        <div><strong><?= $est['proximos'] ?></strong><span>Próximos conciertos</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('usuarios', 22) ?></span>
        <div><strong><?= $est['total_inscripciones'] ?></strong><span>Inscripciones totales</span></div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('grafico', 22) ?></span>
        <div>
            <strong><?= $est['ocupacion_proximos'] ?>%</strong>
            <span>Ocupación de próximos (<?= $est['inscritos_proximos'] ?>/<?= $est['aforo_proximos'] ?> plazas)</span>
        </div>
    </article>
    <article class="stat">
        <span class="stat-icono stat-estrella"><?= icono('estrella', 22) ?></span>
        <div>
            <?php if ($est['media_valoraciones'] === null): ?>
                <strong>–</strong><span>Sin valoraciones todavía</span>
            <?php else: ?>
                <strong><?= e(formatear_media($est['media_valoraciones'])) ?></strong>
                <span>Media de valoraciones (<?= $est['num_valoraciones'] ?>)</span>
            <?php endif; ?>
        </div>
    </article>
    <article class="stat">
        <span class="stat-icono"><?= icono('dinero', 22) ?></span>
        <div><strong><?= e(number_format($est['ingresos_estimados'], 2, ',', '.')) ?> €</strong><span>Ingresos estimados*</span></div>
    </article>
</section>
<p class="nota-pie texto-suave pequeno">* Precio de cada entrada x inscripciones. Son estimados: la aplicación no gestiona pagos.</p>

<!-- ============ ACCESOS RÁPIDOS ============ -->
<section class="seccion">
    <div class="seccion-cabecera"><h2>Accesos rápidos</h2></div>
    <div class="accesos">
        <a class="acceso" href="<?= e(url('/conciertos/crear.php')) ?>"><?= icono('mas', 24) ?><strong>Crear concierto</strong><span>Publica un nuevo evento</span></a>
        <a class="acceso" href="<?= e(url('/conciertos/listar.php?mios=1')) ?>"><?= icono('calendario', 24) ?><strong>Mis conciertos</strong><span>Gestiona, edita y elimina</span></a>
        <a class="acceso" href="<?= e(url('/conciertos/listar.php?mios=1&estado=proximos')) ?>"><?= icono('reloj', 24) ?><strong>Próximos eventos</strong><span>Lo que viene ahora</span></a>
        <a class="acceso" href="<?= e(url('/conciertos/listar.php')) ?>"><?= icono('musica', 24) ?><strong>Catálogo público</strong><span>Así lo ve el público</span></a>
    </div>
</section>

<div class="paneles-dos">
    <!-- ============ OCUPACIÓN DE PRÓXIMOS EVENTOS ============ -->
    <section class="caja">
        <div class="seccion-cabecera"><h2>Ocupación de próximos eventos</h2></div>
        <?php if (empty($proximos)): ?>
            <p class="texto-suave">No tienes conciertos próximos. <a href="<?= e(url('/conciertos/crear.php')) ?>">Crea uno ahora</a>.</p>
        <?php else: ?>
            <div class="lista-ocupacion">
                <?php foreach ($proximos as $c): ?>
                    <?php
                    $porcentaje = (int) round(((int) $c['inscritos'] / max(1, (int) $c['aforo'])) * 100);
                    $extra = '<a class="btn btn-secundario btn-pequeno" href="'
                        . e(url('/inscripciones/listar.php?concierto=' . (int) $c['id_concierto'])) . '">' . icono('usuarios', 14) . ' Inscritos</a>';
                    ?>
                    <div class="ocupacion-item">
                        <?php render_fila_concierto($c, $extra); ?>
                        <div class="ocupacion-barra">
                            <?php render_barra_aforo($c); ?>
                            <strong><?= $porcentaje ?>%</strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ============ ÚLTIMAS INSCRIPCIONES ============ -->
    <section class="caja">
        <div class="seccion-cabecera"><h2>Últimas inscripciones</h2></div>
        <?php if (empty($ultimas_inscripciones)): ?>
            <p class="texto-suave">Aún no has recibido inscripciones.</p>
        <?php else: ?>
            <ul class="actividad">
                <?php foreach ($ultimas_inscripciones as $i): ?>
                    <li>
                        <span class="actividad-icono"><?= icono('entrada', 16) ?></span>
                        <div>
                            <strong><?= e($i['nombre']) ?></strong> se inscribió en
                            <a href="<?= e(url('/conciertos/detalle.php?id=' . (int) $i['id_concierto'])) ?>"><?= e($i['titulo']) ?></a>
                            <small class="texto-suave"><?= e(formatear_fecha($i['fecha_inscripcion'])) ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<!-- ============ ÚLTIMAS VALORACIONES ============ -->
<section class="caja caja-ancha">
    <div class="seccion-cabecera"><h2>Últimas valoraciones recibidas</h2></div>
    <?php if (empty($ultimas_valoraciones)): ?>
        <p class="texto-suave">Todavía no hay valoraciones de tus conciertos.</p>
    <?php else: ?>
        <ul class="actividad">
            <?php foreach ($ultimas_valoraciones as $v): ?>
                <li>
                    <span class="actividad-icono actividad-estrella"><?= icono('estrella', 16) ?></span>
                    <div>
                        <?php render_estrellas((float) $v['puntuacion']); ?>
                        <strong><?= e($v['nombre']) ?></strong> en
                        <a href="<?= e(url('/valoraciones/listar.php?concierto=' . (int) $v['id_concierto'])) ?>"><?= e($v['titulo']) ?></a>
                        <?php if ($v['comentario'] !== ''): ?>
                            <p class="actividad-texto"><?= e(mb_strimwidth($v['comentario'], 0, 160, '…')) ?></p>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
