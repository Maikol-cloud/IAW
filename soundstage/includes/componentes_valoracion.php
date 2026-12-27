<?php
/**
 * includes/componentes_valoracion.php
 * ---------------------------------------------------------------------
 * Fragmentos de HTML reutilizables para mostrar valoraciones: estrellas,
 * resumen con la media, una valoración individual y el bloque "valorar".
 * Los usan las páginas de valoraciones, el detalle y las tarjetas de concierto.
 *
 * Todo texto escrito por usuarios (nombre, reseña, títulos) se escapa con e().
 */

require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/modelo_valoraciones.php';

/**
 * Formatea una media con una decimal y coma: 4.5 -> "4,5".
 *
 * @param float|null $media Media (o null si no hay valoraciones).
 * @return string Texto listo para mostrar ('' si es null).
 */
function formatear_media(?float $media): string
{
    return $media === null ? '' : number_format($media, 1, ',', '');
}

/**
 * Imprime una fila de 5 estrellas rellenas según el valor (admite decimales).
 *
 * TRUCO CSS: se escriben siempre 5 estrellas "★★★★★" con un degradado
 * dorado que llega hasta el porcentaje (valor / 5) y gris el resto, y se
 * recorta el degradado al texto. Así 4,3 pinta 4 estrellas y 3 décimas de
 * la quinta, sin imágenes. El valor viaja en una variable CSS (--valor);
 * al ser un número formateado por PHP no puede contener código.
 * role="img" y aria-label describen las estrellas a lectores de pantalla.
 *
 * @param float|null $valor Entre 0 y 5 (null se trata como 0).
 * @return void
 */
function render_estrellas(?float $valor): void
{
    $valor = max(0.0, min(5.0, (float) $valor));
    echo '<span class="estrellas" style="--valor: ' . number_format($valor, 2, '.', '') . '" role="img" '
        . 'aria-label="' . e(number_format($valor, 1, ',', '')) . ' de 5 estrellas">★★★★★</span>';
}

/**
 * Imprime la media en formato compacto: estrellas + "4,5 (3)" o "Sin valoraciones".
 * Se usa en las tarjetas del catálogo.
 *
 * @param float|string|null $media Media del concierto (null si no hay).
 * @param int               $total Número de valoraciones.
 * @return void
 */
function render_resumen_corto($media, int $total): void
{
    if ($total === 0 || $media === null) {
        echo '<span class="sin-valoraciones">Sin valoraciones</span>';
        return;
    }
    render_estrellas((float) $media);
    echo ' <span class="media-texto"><strong>' . e(formatear_media((float) $media)) . '</strong> (' . $total . ')</span>';
}

/**
 * Imprime UNA valoración como tarjeta.
 *
 * @param array $v                  Valoración (puntuacion, comentario, fechas, id_valoracion,
 *                                  id_concierto) más nombre (autor) o titulo (concierto).
 * @param bool  $es_propia          true si la ha escrito el usuario en sesión: añade Editar/Eliminar.
 * @param bool  $mostrar_concierto  true en "Mis valoraciones" (cabecera = concierto);
 *                                  false en la lista de un concierto (cabecera = autor).
 * @return void
 */
function render_valoracion(array $v, bool $es_propia, bool $mostrar_concierto = false): void
{
    $aviso = '¿Eliminar tu valoración? Esta acción no se puede deshacer.';
    ?>
    <article class="valoracion <?= $es_propia ? 'valoracion-propia' : '' ?>">
        <header class="valoracion-cabecera">
            <div>
                <?php if ($mostrar_concierto): ?>
                    <h3><a href="<?= e(url('/conciertos/detalle.php?id=' . (int) $v['id_concierto'])) ?>"><?= e($v['titulo']) ?></a></h3>
                    <p class="texto-suave pequeno"><?= e($v['artista']) ?> · <?= e(formatear_fecha($v['fecha_hora'])) ?></p>
                <?php else: ?>
                    <h3><?= e($v['nombre']) ?> <?= $es_propia ? '<span class="etiqueta etiqueta-verde">Tu valoración</span>' : '' ?></h3>
                <?php endif; ?>
            </div>
            <div class="valoracion-nota">
                <?php render_estrellas((float) $v['puntuacion']); ?>
                <strong><?= (int) $v['puntuacion'] ?>/5</strong>
            </div>
        </header>

        <?php if ($v['comentario'] !== ''): ?>
            <p class="valoracion-texto"><?= nl2br(e($v['comentario'])) ?></p>
        <?php else: ?>
            <p class="texto-suave"><em>Sin reseña escrita.</em></p>
        <?php endif; ?>

        <footer class="valoracion-pie">
            <span class="texto-suave pequeno">
                <?= e(formatear_fecha($v['fecha_creacion'])) ?>
                <?= $v['fecha_modificacion'] !== null ? ' · editada el ' . e(formatear_fecha($v['fecha_modificacion'])) : '' ?>
            </span>

            <?php if ($es_propia): ?>
                <span class="valoracion-acciones">
                    <a class="btn btn-secundario btn-pequeno" href="<?= e(url('/valoraciones/editar.php?id=' . (int) $v['id_valoracion'])) ?>">Editar</a>
                    <form method="post" action="<?= e(url('/valoraciones/eliminar.php')) ?>"
                          onsubmit="return confirm(<?= e(json_encode($aviso, JSON_UNESCAPED_UNICODE)) ?>);">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="id" value="<?= (int) $v['id_valoracion'] ?>">
                        <input type="hidden" name="volver" value="<?= $mostrar_concierto ? 'mis' : 'concierto' ?>">
                        <button type="submit" class="btn btn-peligro btn-pequeno">Eliminar</button>
                    </form>
                </span>
            <?php endif; ?>
        </footer>
    </article>
    <?php
}

/**
 * Imprime el bloque "¿Quieres valorar este concierto?" para el consumidor
 * en sesión. No imprime nada a visitantes ni a organizadores.
 *
 * Según comprobar_puede_valorar() muestra: botón de valorar, enlace a
 * editar la valoración que ya hizo, o el motivo por el que no puede valorar.
 *
 * @param int $id_concierto Concierto que se está viendo.
 * @return void
 */
function render_accion_valorar(int $id_concierto): void
{
    if (!tiene_rol('consumidor')) {
        return;
    }

    $id_usuario = usuario_actual()['id_usuario'];
    $estado = comprobar_puede_valorar($id_usuario, $id_concierto);
    ?>
    <div class="caja-valorar">
        <?php if ($estado === 'ok'): ?>
            <p>Estuviste en este concierto. ¿Qué te pareció?</p>
            <a class="btn btn-oro" href="<?= e(url('/valoraciones/crear.php?concierto=' . $id_concierto)) ?>">★ Escribir mi valoración</a>

        <?php elseif ($estado === 'duplicada'): ?>
            <?php $mia = obtener_valoracion_de_usuario($id_usuario, $id_concierto); ?>
            <p>Tu valoración: <?php render_estrellas((float) $mia['puntuacion']); ?> <strong><?= (int) $mia['puntuacion'] ?>/5</strong></p>
            <a class="btn btn-secundario btn-pequeno" href="<?= e(url('/valoraciones/editar.php?id=' . (int) $mia['id_valoracion'])) ?>">Editar mi valoración</a>

        <?php elseif ($estado === 'no_inscrito'): ?>
            <p class="texto-suave">Solo pueden valorar este concierto las personas que estuvieron inscritas.</p>

        <?php elseif ($estado === 'no_finalizado'): ?>
            <p class="texto-suave">Podrás valorar este concierto cuando haya finalizado (si estás inscrito).</p>
        <?php endif; ?>
    </div>
    <?php
}
