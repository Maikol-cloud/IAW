<?php
/**
 * includes/componentes_concierto.php
 * ---------------------------------------------------------------------
 * Fragmentos de HTML reutilizables para mostrar conciertos (tarjeta,
 * imagen, barra de aforo). Los usan el catálogo, el detalle, la portada,
 * los paneles y "Mis inscripciones". Así el diseño se define una sola vez.
 *
 * Todo dato que viene de la BD se escapa con e() antes de imprimirlo.
 */

require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/iconos.php';
require_once __DIR__ . '/imagenes.php';
require_once __DIR__ . '/componentes_valoracion.php';

/**
 * Indica si el usuario en sesión es el organizador propietario del concierto.
 *
 * ATENCIÓN: solo sirve para decidir qué BOTONES se muestran. La seguridad
 * real está en el modelo (WHERE id_organizador = ?) y en requerir_rol().
 *
 * @param array $concierto Debe incluir id_organizador.
 * @return bool
 */
function es_propietario_concierto(array $concierto): bool
{
    $usuario = usuario_actual();
    return $usuario !== null
        && $usuario['rol'] === 'organizador'
        && (int) $usuario['id_usuario'] === (int) $concierto['id_organizador'];
}

/**
 * Plazas libres de un concierto (nunca negativas).
 *
 * @param array $c Concierto con aforo e inscritos.
 * @return int
 */
function plazas_libres(array $c): int
{
    return max(0, (int) $c['aforo'] - (int) $c['inscritos']);
}

/**
 * Imprime la imagen del concierto.
 *
 * - Si el concierto tiene una imagen subida y el archivo existe, se muestra
 *   (la comprobación de ruta la hace url_imagen_concierto(): solo admite
 *   nombres seguros dentro de uploads/conciertos/).
 * - Si no la tiene (o el archivo falta), se muestra un degradado de color
 *   según el género con un icono musical, de modo que nunca aparece un
 *   hueco roto. La etiqueta del género se muestra siempre.
 *
 * El contenedor mantiene una proporción fija (16:9, ver conciertos.css) y la
 * imagen se recorta con object-fit para llenarlo sin deformarse.
 *
 * @param array $c Concierto con genero, titulo e imagen.
 * @return void
 */
function render_visual_concierto(array $c): void
{
    $imagen = url_imagen_concierto($c['imagen'] ?? null);

    echo '<div class="concierto-visual genero-' . e($c['genero']) . ($imagen ? ' con-imagen' : '') . '">';
    if ($imagen !== null) {
        echo '<img class="visual-img" src="' . e($imagen) . '" alt="Imagen de ' . e($c['titulo']) . '" loading="lazy">';
    } else {
        echo '<span class="visual-nota">' . icono('musica', 48) . '</span>';
    }
    echo '<span class="visual-genero">' . e(nombre_genero($c['genero'])) . '</span></div>';
}

/**
 * Imprime la barra de ocupación del aforo con el texto "X de Y plazas".
 * Cambia de color según la ocupación: normal, casi lleno (>= 80 %) y lleno.
 *
 * @param array $c Concierto con aforo e inscritos.
 * @return void
 */
function render_barra_aforo(array $c): void
{
    $aforo = max(1, (int) $c['aforo']);
    $porcentaje = (int) min(100, round(((int) $c['inscritos'] / $aforo) * 100));
    $clase = $porcentaje >= 100 ? 'barra-llena' : ($porcentaje >= 80 ? 'barra-casi' : '');

    echo '<div class="aforo">'
        . '<div class="barra ' . $clase . '"><span style="width: ' . $porcentaje . '%"></span></div>'
        . '<small>' . (int) $c['inscritos'] . ' de ' . (int) $c['aforo'] . ' plazas ocupadas</small>'
        . '</div>';
}

/**
 * Imprime la tarjeta de un concierto para el catálogo, la portada y los paneles.
 *
 * Muestra imagen, precio, título, banda, fecha, ciudad, media de valoraciones
 * y aforo. Etiquetas de estado: "Finalizado" y "Aforo completo". Si el usuario
 * es el propietario y el concierto no ha empezado, añade el botón "Editar".
 *
 * @param array $c Concierto con inscritos (y, si se tienen, media_valoracion y num_valoraciones).
 * @return void
 */
function render_tarjeta_concierto(array $c): void
{
    $finalizado = es_finalizado($c['fecha_hora']);
    $completo = plazas_libres($c) === 0;
    $detalle = url('/conciertos/detalle.php?id=' . (int) $c['id_concierto']);
    ?>
    <article class="tarjeta-concierto">
        <a href="<?= e($detalle) ?>" class="tarjeta-enlace" aria-label="Ver <?= e($c['titulo']) ?>">
            <?php render_visual_concierto($c); ?>
        </a>
        <span class="precio-chip"><?= e(formatear_precio($c['precio'])) ?></span>
        <div class="tarjeta-cuerpo">
            <div class="etiquetas">
                <?php if ($finalizado): ?><span class="etiqueta etiqueta-gris">Finalizado</span><?php endif; ?>
                <?php if ($completo && !$finalizado): ?><span class="etiqueta etiqueta-roja">Aforo completo</span><?php endif; ?>
            </div>
            <h3><a href="<?= e($detalle) ?>"><?= e($c['titulo']) ?></a></h3>
            <p class="banda"><?= e($c['artista']) ?></p>
            <ul class="datos">
                <li><?= icono('calendario', 16) ?><span><?= e(formatear_fecha($c['fecha_hora'])) ?></span></li>
                <li><?= icono('pin', 16) ?><span><?= e($c['ciudad']) ?></span></li>
            </ul>
            <div class="tarjeta-valoracion"><?php render_resumen_corto($c['media_valoracion'] ?? null, (int) ($c['num_valoraciones'] ?? 0)); ?></div>
            <?php render_barra_aforo($c); ?>
            <div class="tarjeta-acciones">
                <a class="btn btn-secundario btn-pequeno" href="<?= e($detalle) ?>"><?= icono('ojo', 16) ?> Ver detalle</a>
                <?php if (es_propietario_concierto($c) && !$finalizado): ?>
                    <a class="btn btn-primario btn-pequeno"
                       href="<?= e(url('/conciertos/editar.php?id=' . (int) $c['id_concierto'])) ?>"><?= icono('editar', 16) ?> Editar</a>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
}

/**
 * Imprime una fila compacta de concierto (miniatura + título + datos), para
 * las listas de los paneles. El HTML de $extra (botones, etiquetas...) lo
 * construye quien llama y se imprime tal cual, así que debe venir ya escapado.
 *
 * @param array  $c     Concierto (genero, titulo, imagen, artista, fecha_hora, ciudad, id_concierto).
 * @param string $extra HTML adicional a la derecha de la fila (ya escapado).
 * @return void
 */
function render_fila_concierto(array $c, string $extra = ''): void
{
    $detalle = url('/conciertos/detalle.php?id=' . (int) $c['id_concierto']);
    ?>
    <article class="fila-compacta">
        <a class="mini" href="<?= e($detalle) ?>" tabindex="-1" aria-hidden="true"><?php render_visual_concierto($c); ?></a>
        <div class="fila-compacta-info">
            <h3><a href="<?= e($detalle) ?>"><?= e($c['titulo']) ?></a></h3>
            <p class="texto-suave pequeno">
                <?= icono('calendario', 14) ?> <?= e(formatear_fecha($c['fecha_hora'])) ?>
                · <?= icono('pin', 14) ?> <?= e($c['ciudad']) ?>
            </p>
        </div>
        <div class="fila-compacta-extra"><?= $extra ?></div>
    </article>
    <?php
}
