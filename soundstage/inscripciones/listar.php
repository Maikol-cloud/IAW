<?php
/**
 * inscripciones/listar.php
 * ---------------------------------------------------------------------
 * Una sola página con DOS vistas, según el rol del usuario:
 *
 *  - CONSUMIDOR: "Mis inscripciones". Sus propias inscripciones,
 *    separadas en próximas (se pueden cancelar) y pasadas (historial).
 *    No recibe ningún id de usuario: la consulta usa el de la sesión,
 *    así que es imposible ver las inscripciones de otra persona.
 *
 *  - ORGANIZADOR: ?concierto=ID -> inscritos de UNO de sus conciertos,
 *    con plazas ocupadas y disponibles. Si el concierto no es suyo (o no
 *    existe) la respuesta es un 404, igual en ambos casos, para no revelar
 *    información de eventos ajenos.
 *
 * Los visitantes sin sesión son enviados al login.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_inscripciones.php';
require_once __DIR__ . '/../includes/componentes_concierto.php';

requerir_login();

/** Inscritos mostrados por página en la vista del organizador. */
const INSCRITOS_POR_PAGINA = 25;

$usuario = usuario_actual();
$es_organizador = $usuario['rol'] === 'organizador';

if ($es_organizador) {
    // ---------------- VISTA ORGANIZADOR ----------------
    $id_concierto = leer_id($_GET, 'concierto');

    if ($id_concierto === null) {
        flash('info', 'Elige uno de tus conciertos y pulsa «Ver inscritos» para consultar sus inscripciones.');
        redirigir('/conciertos/listar.php?mios=1');
    }

    // Comprobación de propiedad: solo devuelve el concierto si es de este organizador.
    $concierto = obtener_concierto($id_concierto, $usuario['id_usuario']);
    if ($concierto === null) {
        ir_a_error(404);
    }

    $pagina = leer_id($_GET, 'pagina') ?? 1;
    $lista = listar_inscritos_concierto($id_concierto, $usuario['id_usuario'], $pagina, INSCRITOS_POR_PAGINA);

    $ocupadas = (int) $concierto['inscritos'];
    $libres = plazas_libres($concierto);

    // Estadísticas del concierto, calculadas al momento (nada se guarda en la BD):
    //  - ocupación: inscritos / aforo, en porcentaje;
    //  - ingresos estimados: precio x inscritos (la aplicación no gestiona pagos);
    //  - media: la calcula AVG() en obtener_concierto().
    $ocupacion = (int) round($ocupadas / max(1, (int) $concierto['aforo']) * 100);
    $ingresos = $ocupadas * (float) $concierto['precio'];
    $titulo_pagina = 'Inscritos · ' . $concierto['titulo'];
} else {
    // ---------------- VISTA CONSUMIDOR ----------------
    $inscripciones = listar_inscripciones_usuario($usuario['id_usuario']);

    // Se separan en próximas (orden ascendente) y pasadas (las más recientes primero).
    $proximas = [];
    $pasadas = [];
    foreach ($inscripciones as $fila) {
        if (es_finalizado($fila['fecha_hora'])) {
            $pasadas[] = $fila;
        } else {
            $proximas[] = $fila;
        }
    }
    $pasadas = array_reverse($pasadas);

    $titulo_pagina = 'Mis inscripciones';
}

/**
 * Imprime una fila de la lista "Mis inscripciones".
 *
 * @param array $c         Concierto + inscritos + fecha_inscripcion.
 * @param bool  $cancelable true si se muestra el botón de cancelar (concierto futuro).
 * @return void
 */
function render_fila_inscripcion(array $c, bool $cancelable): void
{
    $detalle = url('/conciertos/detalle.php?id=' . (int) $c['id_concierto']);
    $libres = plazas_libres($c);
    $aviso = '¿Cancelar tu inscripción en «' . $c['titulo'] . '»? La plaza quedará libre.';
    ?>
    <article class="fila-insc">
        <div class="fila-visual"><?php render_visual_concierto($c); ?></div>
        <div class="fila-info">
            <h3><a href="<?= e($detalle) ?>"><?= e($c['titulo']) ?></a></h3>
            <p class="banda"><?= e($c['artista']) ?></p>
            <p class="datos-linea">
                <?= icono('calendario', 15) ?> <?= e(formatear_fecha($c['fecha_hora'])) ?>
                <span class="sep">·</span> <?= icono('pin', 15) ?> <?= e($c['ciudad']) ?>
                <span class="sep">·</span> <?= icono('entrada', 15) ?> <?= e(formatear_precio($c['precio'])) ?>
            </p>
            <p class="texto-suave pequeno">
                Inscrito el <?= e(formatear_fecha($c['fecha_inscripcion'])) ?> ·
                <?= (int) $c['inscritos'] ?> de <?= (int) $c['aforo'] ?> plazas ocupadas
                <?= $cancelable ? '(' . $libres . ' disponible' . ($libres === 1 ? '' : 's') . ')' : '' ?>
            </p>
        </div>
        <div class="fila-acciones">
            <a class="btn btn-secundario btn-pequeno" href="<?= e($detalle) ?>">Ver detalle</a>
            <?php if ($cancelable): ?>
                <form method="post" action="<?= e(url('/inscripciones/cancelar.php')) ?>"
                      onsubmit="return confirm(<?= e(json_encode($aviso, JSON_UNESCAPED_UNICODE)) ?>);">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="id" value="<?= (int) $c['id_concierto'] ?>">
                    <input type="hidden" name="volver" value="listar">
                    <button type="submit" class="btn btn-peligro btn-pequeno">Cancelar</button>
                </form>
            <?php else: ?>
                <span class="etiqueta etiqueta-gris">Finalizado</span>
            <?php endif; ?>
        </div>
    </article>
    <?php
}

require __DIR__ . '/../includes/header.php';
?>

<?php if ($es_organizador): ?>

    <p><a href="<?= e(url('/conciertos/detalle.php?id=' . (int) $concierto['id_concierto'])) ?>">« Volver al concierto</a></p>

    <h1>Inscritos en «<?= e($concierto['titulo']) ?>»</h1>
    <p class="subtitulo">
        <?= e($concierto['artista']) ?> · <?= e(formatear_fecha($concierto['fecha_hora'])) ?> · <?= e($concierto['ciudad']) ?>
        <?php if (es_finalizado($concierto['fecha_hora'])): ?> · <span class="etiqueta etiqueta-gris">Finalizado</span><?php endif; ?>
    </p>

    <section class="estadisticas">
        <div class="estadistica"><strong><?= (int) $concierto['aforo'] ?></strong><span>Aforo total</span></div>
        <div class="estadistica"><strong><?= $ocupadas ?></strong><span>Plazas ocupadas</span></div>
        <div class="estadistica"><strong><?= $libres ?></strong><span>Plazas disponibles</span></div>
        <div class="estadistica"><strong><?= $ocupacion ?>%</strong><span>Ocupación</span></div>
        <div class="estadistica"><strong><?= e(number_format($ingresos, 2, ',', '.')) ?> €</strong><span>Ingresos estimados</span></div>
        <div class="estadistica">
            <?php if ((int) $concierto['num_valoraciones'] === 0): ?>
                <strong>–</strong><span>Sin valoraciones</span>
            <?php else: ?>
                <strong><?= e(formatear_media((float) $concierto['media_valoracion'])) ?></strong>
                <span>Valoración media (<?= (int) $concierto['num_valoraciones'] ?>)</span>
            <?php endif; ?>
        </div>
    </section>
    <?php render_barra_aforo($concierto); ?>

    <h2 class="titulo-seccion">Lista de inscritos (<?= (int) $lista['total'] ?>)</h2>

    <?php if (empty($lista['filas'])): ?>
        <div class="vacio"><p>Todavía no hay nadie inscrito en este concierto.</p></div>
    <?php else: ?>
        <div class="tabla-envoltorio">
            <table class="tabla">
                <thead>
                    <tr><th>#</th><th>Nombre</th><th>Correo electrónico</th><th>Fecha de inscripción</th></tr>
                </thead>
                <tbody>
                    <?php $numero = ($lista['pagina'] - 1) * INSCRITOS_POR_PAGINA; ?>
                    <?php foreach ($lista['filas'] as $fila): ?>
                        <tr>
                            <td><?= ++$numero ?></td>
                            <td><?= e($fila['nombre']) ?></td>
                            <td><?= e($fila['email']) ?></td>
                            <td><?= e(formatear_fecha($fila['fecha_inscripcion'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($lista['total_paginas'] > 1): ?>
            <?php
            $base = url('/inscripciones/listar.php?concierto=' . (int) $concierto['id_concierto']);
            $actual = $lista['pagina'];
            $ultima = $lista['total_paginas'];
            ?>
            <nav class="paginacion" aria-label="Paginación">
                <?php if ($actual > 1): ?><a href="<?= e($base . '&pagina=' . ($actual - 1)) ?>">« Anterior</a><?php endif; ?>
                <?php for ($p = 1; $p <= $ultima; $p++): ?>
                    <?php if ($p === $actual): ?>
                        <span class="pagina-actual" aria-current="page"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e($base . '&pagina=' . $p) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($actual < $ultima): ?><a href="<?= e($base . '&pagina=' . ($actual + 1)) ?>">Siguiente »</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

<?php else: ?>

    <h1>Mis inscripciones</h1>
    <p class="subtitulo">Los conciertos en los que tienes plaza y tu historial.</p>

    <?php if (empty($inscripciones)): ?>
        <div class="vacio">
            <p>Todavía no te has inscrito en ningún concierto.</p>
            <a class="btn btn-oro" href="<?= e(url('/conciertos/listar.php')) ?>">Ver el catálogo</a>
        </div>
    <?php else: ?>
        <h2 class="titulo-seccion">Próximos conciertos (<?= count($proximas) ?>)</h2>
        <?php if (empty($proximas)): ?>
            <p class="texto-suave">No tienes inscripciones en conciertos futuros.</p>
        <?php else: ?>
            <div class="lista-insc">
                <?php foreach ($proximas as $fila): ?><?php render_fila_inscripcion($fila, true); ?><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h2 class="titulo-seccion">Conciertos pasados (<?= count($pasadas) ?>)</h2>
        <?php if (empty($pasadas)): ?>
            <p class="texto-suave">Aún no tienes conciertos en tu historial.</p>
        <?php else: ?>
            <div class="lista-insc">
                <?php foreach ($pasadas as $fila): ?><?php render_fila_inscripcion($fila, false); ?><?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
