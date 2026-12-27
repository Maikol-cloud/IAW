<?php
/**
 * valoraciones/listar.php
 * ---------------------------------------------------------------------
 * READ: una sola página con dos vistas.
 *
 *  1) /valoraciones/listar.php?concierto=ID  -> PÚBLICA.
 *     Valoraciones de un concierto con su media, el reparto por estrellas
 *     y las reseñas paginadas. La ven visitantes, consumidores y
 *     organizadores (solo lectura). Si el usuario en sesión es autor de
 *     alguna, ve sus botones Editar/Eliminar solo en las suyas.
 *
 *  2) /valoraciones/listar.php (sin parámetro) -> "Mis valoraciones".
 *     Solo consumidores. Muestra los conciertos pendientes de valorar y las
 *     valoraciones propias. No acepta ningún id de usuario: usa el de la
 *     sesión, así que no se pueden ver las valoraciones privadas de otros.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_valoraciones.php';
require_once __DIR__ . '/../includes/componentes_valoracion.php';
require_once __DIR__ . '/../includes/paginacion.php';

/** Reseñas por página en la vista de un concierto. */
const VALORACIONES_POR_PAGINA = 10;

$vista_concierto = isset($_GET['concierto']);

if ($vista_concierto) {
    // ---------------- VISTA PÚBLICA DE UN CONCIERTO ----------------
    $id_concierto = leer_id($_GET, 'concierto');
    $concierto = $id_concierto === null ? null : obtener_concierto($id_concierto);
    if ($concierto === null) {
        ir_a_error(404);
    }

    $resumen = obtener_resumen_valoraciones($id_concierto);
    $lista = listar_valoraciones_concierto($id_concierto, leer_id($_GET, 'pagina') ?? 1, VALORACIONES_POR_PAGINA);
    $id_sesion = tiene_rol('consumidor') ? usuario_actual()['id_usuario'] : null;

    $titulo_pagina = 'Valoraciones · ' . $concierto['titulo'];
} else {
    // ---------------- MIS VALORACIONES (consumidor) ----------------
    requerir_login();
    if (!tiene_rol('consumidor')) {
        flash('info', 'Para ver las valoraciones de uno de tus conciertos, ábrelo y pulsa «Ver todas las valoraciones».');
        redirigir('/conciertos/listar.php?mios=1');
    }

    $id_usuario = usuario_actual()['id_usuario'];
    $pendientes = listar_pendientes_valorar($id_usuario);
    $mias = listar_valoraciones_usuario($id_usuario);

    $titulo_pagina = 'Mis valoraciones';
}

require __DIR__ . '/../includes/header.php';
?>

<?php if ($vista_concierto): ?>

    <p><a href="<?= e(url('/conciertos/detalle.php?id=' . $id_concierto)) ?>">« Volver al concierto</a></p>

    <h1>Valoraciones de «<?= e($concierto['titulo']) ?>»</h1>
    <p class="subtitulo"><?= e($concierto['artista']) ?> · <?= e(formatear_fecha($concierto['fecha_hora'])) ?> · <?= e($concierto['ciudad']) ?></p>

    <section class="resumen-valoraciones">
        <div class="media-grande">
            <?php if ($resumen['total'] > 0): ?>
                <strong><?= e(formatear_media($resumen['media'])) ?></strong>
                <?php render_estrellas($resumen['media']); ?>
                <span class="texto-suave"><?= $resumen['total'] ?> valoración<?= $resumen['total'] === 1 ? '' : 'es' ?></span>
            <?php else: ?>
                <span class="sin-valoraciones">Todavía no hay valoraciones</span>
            <?php endif; ?>
        </div>

        <?php if ($resumen['total'] > 0): ?>
            <div class="distribucion">
                <?php foreach ([5, 4, 3, 2, 1] as $n): ?>
                    <?php $cantidad = $resumen['distribucion'][$n]; ?>
                    <div class="dist-fila">
                        <span class="dist-etiqueta"><?= $n ?> ★</span>
                        <div class="barra"><span style="width: <?= (int) round($cantidad / $resumen['total'] * 100) ?>%"></span></div>
                        <span class="dist-numero"><?= $cantidad ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php render_accion_valorar($id_concierto); ?>

    <?php if (empty($lista['filas'])): ?>
        <div class="vacio"><p>Aún nadie ha dejado su opinión sobre este concierto.</p></div>
    <?php else: ?>
        <div class="lista-valoraciones">
            <?php foreach ($lista['filas'] as $v): ?>
                <?php render_valoracion($v, $id_sesion !== null && (int) $v['id_usuario'] === $id_sesion); ?>
            <?php endforeach; ?>
        </div>

        <?php render_paginacion($lista['pagina'], $lista['total_paginas'],
            fn(int $p): string => url('/valoraciones/listar.php?concierto=' . $id_concierto . '&pagina=' . $p)); ?>
    <?php endif; ?>

<?php else: ?>

    <h1>Mis valoraciones</h1>
    <p class="subtitulo">Tu opinión sobre los conciertos a los que has asistido.</p>

    <h2 class="titulo-seccion">Pendientes de valorar (<?= count($pendientes) ?>)</h2>
    <?php if (empty($pendientes)): ?>
        <p class="texto-suave">No tienes conciertos pendientes de valorar.</p>
    <?php else: ?>
        <div class="lista-pendientes">
            <?php foreach ($pendientes as $c): ?>
                <article class="pendiente">
                    <div>
                        <h3><a href="<?= e(url('/conciertos/detalle.php?id=' . (int) $c['id_concierto'])) ?>"><?= e($c['titulo']) ?></a></h3>
                        <p class="texto-suave pequeno"><?= e($c['artista']) ?> · <?= e(formatear_fecha($c['fecha_hora'])) ?> · <?= e($c['ciudad']) ?></p>
                    </div>
                    <a class="btn btn-oro btn-pequeno" href="<?= e(url('/valoraciones/crear.php?concierto=' . (int) $c['id_concierto'])) ?>">★ Valorar</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 class="titulo-seccion">Valoraciones que he escrito (<?= count($mias) ?>)</h2>
    <?php if (empty($mias)): ?>
        <div class="vacio">
            <p>Todavía no has valorado ningún concierto.</p>
            <a class="btn btn-secundario" href="<?= e(url('/inscripciones/listar.php')) ?>">Ver mis inscripciones</a>
        </div>
    <?php else: ?>
        <div class="lista-valoraciones">
            <?php foreach ($mias as $v): ?>
                <?php render_valoracion($v, true, true); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
