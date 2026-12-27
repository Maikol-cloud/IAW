<?php
/**
 * conciertos/detalle.php
 * ---------------------------------------------------------------------
 * Ficha completa de un concierto: descripción, precio, fecha, lugar,
 * capacidad y estado del aforo. PÚBLICA (no exige sesión).
 *
 * Según quién la vea, muestra un bloque distinto:
 *   - Consumidor: botón Inscribirme / Cancelar inscripción, o el motivo
 *     por el que no puede inscribirse (concierto pasado, aforo completo).
 *   - Visitante: invitación a iniciar sesión o registrarse.
 *   - Organizador PROPIETARIO: panel de gestión (Editar, Eliminar y Ver
 *     inscritos). Que el botón se vea no es la seguridad: cada página de
 *     destino comprueba la propiedad por su cuenta en el servidor.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_conciertos.php';
require_once __DIR__ . '/../includes/modelo_inscripciones.php';
require_once __DIR__ . '/../includes/modelo_valoraciones.php';
require_once __DIR__ . '/../includes/componentes_concierto.php';
require_once __DIR__ . '/../includes/componentes_valoracion.php';

$id = leer_id($_GET);
$concierto = $id === null ? null : obtener_concierto($id);

if ($concierto === null) {
    ir_a_error(404);
}

$finalizado = es_finalizado($concierto['fecha_hora']);
$libres = plazas_libres($concierto);
$propietario = es_propietario_concierto($concierto);

// Estado de inscripción del usuario (solo tiene sentido para consumidores).
$sesion = usuario_actual();
$es_consumidor = tiene_rol('consumidor');
$inscrito = $es_consumidor && usuario_esta_inscrito($sesion['id_usuario'], (int) $concierto['id_concierto']);
// Valoraciones: media, reparto y las 3 más recientes (la lista completa está en valoraciones/listar.php).
$resumen = obtener_resumen_valoraciones((int) $concierto['id_concierto']);
$ultimas = listar_valoraciones_concierto((int) $concierto['id_concierto'], 1, 3)['filas'];
$aviso_cancelar = '¿Cancelar tu inscripción en «' . $concierto['titulo'] . '»? La plaza quedará libre.';

// Texto del aviso de confirmación al eliminar (se muestra con confirm() de JS).
$aviso_borrado = 'Vas a eliminar «' . $concierto['titulo'] . '».';
if ((int) $concierto['inscritos'] > 0 || (int) $concierto['num_valoraciones'] > 0) {
    $aviso_borrado .= ' También se borrarán ' . (int) $concierto['inscritos'] . ' inscripciones y '
        . (int) $concierto['num_valoraciones'] . ' valoraciones. Esta acción no se puede deshacer.';
} else {
    $aviso_borrado .= ' Esta acción no se puede deshacer.';
}

$titulo_pagina = $concierto['titulo'];
require __DIR__ . '/../includes/header.php';
?>

<p><a href="<?= e(url('/conciertos/listar.php')) ?>">« Volver al catálogo</a></p>

<article class="detalle">
    <?php render_visual_concierto($concierto); ?>

    <div class="detalle-contenido">
        <div class="etiquetas">
            <?php if ($finalizado): ?><span class="etiqueta etiqueta-gris">Finalizado</span><?php endif; ?>
            <?php if ($libres === 0 && !$finalizado): ?><span class="etiqueta etiqueta-roja">Aforo completo</span><?php endif; ?>
        </div>

        <h1><?= e($concierto['titulo']) ?></h1>
        <p class="banda banda-grande"><?= e($concierto['artista']) ?></p>

        <dl class="ficha">
            <dt>Fecha y hora</dt><dd><?= e(formatear_fecha($concierto['fecha_hora'])) ?></dd>
            <dt>Ubicación</dt><dd><?= e($concierto['ciudad']) ?></dd>
            <dt>Género</dt><dd><?= e(nombre_genero($concierto['genero'])) ?></dd>
            <dt>Precio</dt><dd class="precio"><?= e(formatear_precio($concierto['precio'])) ?></dd>
            <dt>Capacidad</dt><dd><?= (int) $concierto['aforo'] ?> personas</dd>
            <dt>Valoración</dt>
            <dd><?php render_resumen_corto($resumen['media'], $resumen['total']); ?></dd>
            <dt>Organizador</dt><dd><?= e($concierto['nombre_organizador']) ?></dd>
        </dl>

        <h2>Aforo</h2>
        <?php render_barra_aforo($concierto); ?>
        <p class="texto-suave">
            <?php if ($finalizado): ?>
                Este concierto ya ha tenido lugar.
            <?php elseif ($libres === 0): ?>
                No quedan plazas disponibles.
            <?php else: ?>
                Quedan <strong><?= $libres ?></strong> plaza<?= $libres === 1 ? '' : 's' ?> disponible<?= $libres === 1 ? '' : 's' ?>.
            <?php endif; ?>
        </p>

        <?php if ($es_consumidor || !esta_autenticado()): ?>
            <section class="caja-inscripcion">
                <h2>Inscripción</h2>

                <?php if ($es_consumidor): ?>
                    <?php if ($finalizado): ?>
                        <p class="texto-suave">
                            <?= $inscrito ? 'Estuviste inscrito en este concierto.' : 'Este concierto ya ha tenido lugar y no admite inscripciones.' ?>
                        </p>

                    <?php elseif ($inscrito): ?>
                        <p><span class="etiqueta etiqueta-verde">Inscrito</span> Tienes una plaza reservada en este concierto.</p>
                        <form method="post" action="<?= e(url('/inscripciones/cancelar.php')) ?>"
                              onsubmit="return confirm(<?= e(json_encode($aviso_cancelar, JSON_UNESCAPED_UNICODE)) ?>);">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="id" value="<?= (int) $concierto['id_concierto'] ?>">
                            <input type="hidden" name="volver" value="detalle">
                            <button type="submit" class="btn btn-peligro">Cancelar mi inscripción</button>
                        </form>

                    <?php elseif ($libres === 0): ?>
                        <p class="texto-suave">El aforo está completo: ya no quedan plazas. Si alguien cancela, volverá a aparecer disponible.</p>

                    <?php else: ?>
                        <form method="post" action="<?= e(url('/inscripciones/crear.php')) ?>">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="id" value="<?= (int) $concierto['id_concierto'] ?>">
                            <button type="submit" class="btn btn-oro">Inscribirme</button>
                        </form>
                    <?php endif; ?>

                <?php elseif ($finalizado): ?>
                    <p class="texto-suave">Este concierto ya ha tenido lugar y no admite inscripciones.</p>
                <?php else: ?>
                    <p class="texto-suave">Para inscribirte necesitas una cuenta de consumidor.</p>
                    <div class="formulario-botones">
                        <a class="btn btn-oro" href="<?= e(url('/login.php')) ?>">Iniciar sesión</a>
                        <a class="btn btn-secundario" href="<?= e(url('/registro.php')) ?>">Crear cuenta</a>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <h2>Descripción</h2>
        <?php if ($concierto['descripcion'] !== null && $concierto['descripcion'] !== ''): ?>
            <p class="descripcion"><?= nl2br(e($concierto['descripcion'])) ?></p>
        <?php else: ?>
            <p class="texto-suave">El organizador no ha añadido una descripción.</p>
        <?php endif; ?>

        <h2>Valoraciones</h2>
        <?php render_accion_valorar((int) $concierto['id_concierto']); ?>
        <?php if ($resumen['total'] === 0): ?>
            <p class="texto-suave">Todavía no hay valoraciones de este concierto.</p>
        <?php else: ?>
            <div class="resumen-valoraciones resumen-compacto">
                <div class="media-grande">
                    <strong><?= e(formatear_media($resumen['media'])) ?></strong>
                    <?php render_estrellas($resumen['media']); ?>
                    <span class="texto-suave"><?= $resumen['total'] ?> valoración<?= $resumen['total'] === 1 ? '' : 'es' ?></span>
                </div>
            </div>
            <div class="lista-valoraciones">
                <?php foreach ($ultimas as $v): ?>
                    <?php render_valoracion($v, $es_consumidor && (int) $v['id_usuario'] === (int) $sesion['id_usuario']); ?>
                <?php endforeach; ?>
            </div>
            <p><a href="<?= e(url('/valoraciones/listar.php?concierto=' . (int) $concierto['id_concierto'])) ?>">Ver todas las valoraciones (<?= $resumen['total'] ?>) »</a></p>
        <?php endif; ?>

        <?php if ($propietario): ?>
            <section class="panel-gestion">
                <h2>Gestión del concierto</h2>
                <p class="texto-suave">Solo tú ves estas opciones, porque eres el organizador.</p>

                <div class="formulario-botones">
                    <a class="btn btn-secundario"
                       href="<?= e(url('/inscripciones/listar.php?concierto=' . (int) $concierto['id_concierto'])) ?>">Ver inscritos (<?= (int) $concierto['inscritos'] ?>)</a>
                    <?php if (!$finalizado): ?>
                        <a class="btn btn-oro" href="<?= e(url('/conciertos/editar.php?id=' . (int) $concierto['id_concierto'])) ?>">Editar concierto</a>
                    <?php else: ?>
                        <span class="texto-suave">Un concierto finalizado ya no se puede modificar.</span>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('/conciertos/eliminar.php')) ?>"
                          onsubmit="return confirm(<?= e(json_encode($aviso_borrado, JSON_UNESCAPED_UNICODE)) ?>);">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="id" value="<?= (int) $concierto['id_concierto'] ?>">
                        <button type="submit" class="btn btn-peligro">Eliminar concierto</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
</article>

<?php require __DIR__ . '/../includes/footer.php'; ?>
