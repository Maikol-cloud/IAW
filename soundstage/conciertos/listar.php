<?php
/**
 * conciertos/listar.php
 * ---------------------------------------------------------------------
 * Listado de conciertos con búsqueda, FILTROS COMBINADOS, ordenación y
 * paginación.
 *
 * Dos modos, con la MISMA página (no se duplica código):
 *   - Catálogo público:  /conciertos/listar.php
 *       Accesible sin sesión (visitantes, consumidores y organizadores).
 *   - Mis conciertos:    /conciertos/listar.php?mios=1
 *       Solo organizadores; solo ven los suyos (el filtro por organizador
 *       lo pone el servidor con el id de la sesión, no el navegador).
 *
 * Los filtros se combinan entre sí (se aplican TODOS a la vez, con AND):
 *   texto (nombre o banda) · ciudad · género · precio máximo · rango de
 *   fechas · solo con plazas libres · próximos/finalizados · orden.
 *
 * El formulario usa GET (y no POST) a propósito: una búsqueda no modifica
 * datos, y con GET la URL se puede copiar, guardar o recargar, y funcionan
 * los enlaces de paginación. Los formularios que SÍ modifican datos
 * (crear, editar, eliminar) usan POST con CSRF.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_conciertos.php';
require_once __DIR__ . '/../includes/componentes_concierto.php';
require_once __DIR__ . '/../includes/paginacion.php';

/** Resultados por página (3 columnas x 3 filas en escritorio). */
const POR_PAGINA = 9;

$solo_mios = ($_GET['mios'] ?? '') === '1';

// "Mis conciertos" exige ser organizador (si no: login o error 403).
if ($solo_mios) {
    requerir_rol('organizador');
}

// Filtros: el catálogo muestra por defecto los próximos; "mis conciertos", todos.
$estado_defecto = $solo_mios ? 'todos' : 'proximos';
[$filtros, $errores_filtros] = normalizar_filtros_concierto($_GET, $estado_defecto);

$id_organizador = $solo_mios ? usuario_actual()['id_usuario'] : null;
$resultado = buscar_conciertos($filtros, $filtros['pagina'], POR_PAGINA, $id_organizador);
$ciudades = obtener_ciudades();

// Los filtros "avanzados" se muestran desplegados solo si alguno está activo.
$avanzados_activos = $filtros['genero'] !== '' || $filtros['precio_max'] !== '' || $filtros['con_plazas'] !== ''
    || $filtros['desde'] !== '' || $filtros['hasta'] !== '' || $filtros['estado'] !== $estado_defecto
    || $filtros['dir'] !== 'asc';

/**
 * Construye la URL del listado conservando los filtros actuales.
 * Se usa en los enlaces de paginación para no perder la búsqueda.
 *
 * @param array $filtros   Filtros normalizados.
 * @param bool  $solo_mios true si estamos en "mis conciertos".
 * @param int   $pagina    Página de destino.
 * @return string URL del listado.
 */
function url_listado(array $filtros, bool $solo_mios, int $pagina): string
{
    $parametros = [];
    foreach (['q', 'ciudad', 'genero', 'precio_max', 'con_plazas', 'desde', 'hasta', 'estado', 'orden', 'dir'] as $clave) {
        if ($filtros[$clave] !== '') {
            $parametros[$clave] = $filtros[$clave];
        }
    }
    if ($solo_mios) {
        $parametros['mios'] = '1';
    }
    if ($pagina > 1) {
        $parametros['pagina'] = $pagina;
    }
    return url('/conciertos/listar.php') . ($parametros ? '?' . http_build_query($parametros) : '');
}

$titulo_pagina = $solo_mios ? 'Mis conciertos' : 'Conciertos';
require __DIR__ . '/../includes/header.php';
?>

<div class="encabezado-pagina">
    <div>
        <h1><?= $solo_mios ? 'Mis conciertos' : 'Catálogo de conciertos' ?></h1>
        <p class="subtitulo"><?= (int) $resultado['total'] ?> resultado<?= $resultado['total'] === 1 ? '' : 's' ?></p>
    </div>
    <?php if (tiene_rol('organizador')): ?>
        <a class="btn btn-primario" href="<?= e(url('/conciertos/crear.php')) ?>"><?= icono('mas', 18) ?> Crear concierto</a>
    <?php endif; ?>
</div>

<?php foreach ($errores_filtros as $mensaje): ?>
    <div class="aviso aviso-error" role="alert"><?= e($mensaje) ?></div>
<?php endforeach; ?>

<form method="get" action="<?= e(url('/conciertos/listar.php')) ?>" class="filtros">
    <?php if ($solo_mios): ?><input type="hidden" name="mios" value="1"><?php endif; ?>

    <!-- Fila principal: siempre visible -->
    <div class="filtros-principal">
        <div class="campo filtro-ancho">
            <label for="q">Buscar por nombre o banda</label>
            <input type="search" id="q" name="q" value="<?= e($filtros['q']) ?>" maxlength="100" placeholder="Ej.: Luna Marina">
        </div>

        <div class="campo">
            <label for="ciudad">Ubicación</label>
            <select id="ciudad" name="ciudad">
                <option value="">Todas las ciudades</option>
                <?php foreach ($ciudades as $ciudad): ?>
                    <option value="<?= e($ciudad) ?>" <?= $filtros['ciudad'] === $ciudad ? 'selected' : '' ?>><?= e($ciudad) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="campo">
            <label for="orden">Ordenar por</label>
            <select id="orden" name="orden">
                <option value="fecha"  <?= $filtros['orden'] === 'fecha' ? 'selected' : '' ?>>Fecha</option>
                <option value="nombre" <?= $filtros['orden'] === 'nombre' ? 'selected' : '' ?>>Nombre</option>
                <option value="banda"  <?= $filtros['orden'] === 'banda' ? 'selected' : '' ?>>Banda</option>
            </select>
        </div>

        <div class="filtros-botones">
            <button type="submit" class="btn btn-primario"><?= icono('buscar', 16) ?> Buscar</button>
            <a class="btn btn-secundario" href="<?= e(url('/conciertos/listar.php') . ($solo_mios ? '?mios=1' : '')) ?>">Limpiar</a>
        </div>
    </div>

    <!-- Más filtros: <details> es un desplegable nativo de HTML (sin JavaScript). -->
    <details class="filtros-avanzados" <?= $avanzados_activos ? 'open' : '' ?>>
        <summary><?= icono('filtro', 16) ?> Más filtros</summary>

        <div class="filtros-rejilla">
            <div class="campo">
                <label for="genero">Género</label>
                <select id="genero" name="genero">
                    <option value="">Todos</option>
                    <?php foreach (GENEROS as $clave => $nombre): ?>
                        <option value="<?= e($clave) ?>" <?= $filtros['genero'] === $clave ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label for="precio_max">Precio máximo (€)</label>
                <input type="number" id="precio_max" name="precio_max" value="<?= e($filtros['precio_max']) ?>"
                       min="0" max="9999.99" step="0.01" placeholder="Sin límite">
            </div>

            <div class="campo">
                <label for="desde">Desde</label>
                <input type="date" id="desde" name="desde" value="<?= e($filtros['desde']) ?>">
            </div>

            <div class="campo">
                <label for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" value="<?= e($filtros['hasta']) ?>">
            </div>

            <div class="campo">
                <label for="estado">Mostrar</label>
                <select id="estado" name="estado">
                    <option value="proximos"    <?= $filtros['estado'] === 'proximos' ? 'selected' : '' ?>>Próximos</option>
                    <option value="finalizados" <?= $filtros['estado'] === 'finalizados' ? 'selected' : '' ?>>Finalizados</option>
                    <option value="todos"       <?= $filtros['estado'] === 'todos' ? 'selected' : '' ?>>Todos</option>
                </select>
            </div>

            <div class="campo">
                <label for="dir">Sentido del orden</label>
                <select id="dir" name="dir">
                    <option value="asc"  <?= $filtros['dir'] === 'asc' ? 'selected' : '' ?>>Ascendente</option>
                    <option value="desc" <?= $filtros['dir'] === 'desc' ? 'selected' : '' ?>>Descendente</option>
                </select>
            </div>
        </div>

        <label class="casilla">
            <input type="checkbox" name="con_plazas" value="1" <?= $filtros['con_plazas'] === '1' ? 'checked' : '' ?>>
            <span>Mostrar solo conciertos con plazas disponibles</span>
        </label>
    </details>
</form>

<?php if (empty($resultado['conciertos'])): ?>
    <div class="vacio">
        <p>No se han encontrado conciertos con esos criterios.</p>
        <?php if ($solo_mios): ?>
            <a class="btn btn-primario" href="<?= e(url('/conciertos/crear.php')) ?>"><?= icono('mas', 16) ?> Crear mi primer concierto</a>
        <?php else: ?>
            <a class="btn btn-secundario" href="<?= e(url('/conciertos/listar.php')) ?>">Quitar filtros</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="rejilla">
        <?php foreach ($resultado['conciertos'] as $concierto): ?>
            <?php render_tarjeta_concierto($concierto); ?>
        <?php endforeach; ?>
    </div>

    <?php render_paginacion($resultado['pagina'], $resultado['total_paginas'],
        fn(int $p): string => url_listado($filtros, $solo_mios, $p)); ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
