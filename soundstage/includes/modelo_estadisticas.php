<?php
/**
 * includes/modelo_estadisticas.php
 * ---------------------------------------------------------------------
 * Consultas de SOLO LECTURA para los paneles (dashboards) y la portada.
 * No modifican datos. Todo con prepared statements.
 *
 * PRINCIPIO: ninguna cifra se guarda en la base de datos. Totales,
 * ocupación, ingresos y medias se calculan al momento con COUNT, SUM y AVG
 * a partir de las tablas reales, de modo que siempre son coherentes con los
 * datos (no hay contadores que puedan quedar desincronizados).
 *
 * Definiciones usadas:
 *  - Próximo: fecha_hora posterior al momento actual (hora de PHP).
 *  - Ocupación: inscritos / aforo x 100.
 *  - Ingresos estimados: suma del precio de cada inscripción. Son
 *    "estimados" porque la aplicación no gestiona pagos.
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/modelo_conciertos.php';
require_once __DIR__ . '/modelo_valoraciones.php';

/**
 * Ejecuta una consulta preparada que devuelve UNA fila y la entrega como array.
 * Ayudante interno para no repetir el mismo bloque en cada estadística.
 *
 * @param string $sql     Consulta con marcadores "?".
 * @param string $tipos   Tipos de bind_param.
 * @param array  $valores Valores a vincular.
 * @return array Fila de resultados (array vacío si no hay).
 */
function consultar_fila(string $sql, string $tipos, array $valores): array
{
    $sentencia = obtener_conexion()->prepare($sql);
    ejecutar_sentencia($sentencia, $tipos, $valores);
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();
    return $fila ?: [];
}

/**
 * Ejecuta una consulta preparada y devuelve todas las filas.
 *
 * @param string $sql     Consulta con marcadores "?".
 * @param string $tipos   Tipos de bind_param.
 * @param array  $valores Valores a vincular.
 * @return array[] Lista de filas.
 */
function consultar_filas(string $sql, string $tipos, array $valores): array
{
    $sentencia = obtener_conexion()->prepare($sql);
    ejecutar_sentencia($sentencia, $tipos, $valores);
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();
    return $filas;
}

// =====================================================================
// PORTADA PÚBLICA
// =====================================================================

/**
 * Cifras generales para la portada: conciertos próximos, ciudades con
 * conciertos próximos y plazas reservadas en total.
 *
 * @return array{proximos:int,ciudades:int,reservas:int}
 */
function obtener_estadisticas_publicas(): array
{
    $f = consultar_fila(
        'SELECT COUNT(*) AS proximos, COUNT(DISTINCT ciudad) AS ciudades
           FROM conciertos WHERE fecha_hora > ?',
        's', [ahora()]
    );
    $r = consultar_fila('SELECT COUNT(*) AS reservas FROM inscripciones', '', []);

    return [
        'proximos' => (int) ($f['proximos'] ?? 0),
        'ciudades' => (int) ($f['ciudades'] ?? 0),
        'reservas' => (int) ($r['reservas'] ?? 0),
    ];
}

// =====================================================================
// PANEL DEL ORGANIZADOR
// =====================================================================

/**
 * Estadísticas globales de un organizador (solo de SUS conciertos).
 * El filtro por id_organizador va en cada consulta: nunca se mezclan
 * datos de otros organizadores.
 *
 * @param int $id_organizador Organizador autenticado.
 * @return array{
 *   total_conciertos:int, proximos:int, total_inscripciones:int,
 *   ingresos_estimados:float, aforo_proximos:int, inscritos_proximos:int,
 *   ocupacion_proximos:int, num_valoraciones:int, media_valoraciones:float|null
 * }
 */
function obtener_estadisticas_organizador(int $id_organizador): array
{
    $ahora = ahora();

    // Conciertos creados y cuántos son próximos. SUM(condición) cuenta las filas que la cumplen.
    $conc = consultar_fila(
        'SELECT COUNT(*) AS total, COALESCE(SUM(fecha_hora > ?), 0) AS proximos
           FROM conciertos WHERE id_organizador = ?',
        'si', [$ahora, $id_organizador]
    );

    // Inscripciones recibidas en total e ingresos estimados (cada inscripción aporta el precio de su concierto).
    $ins = consultar_fila(
        'SELECT COUNT(i.id_inscripcion) AS total, COALESCE(SUM(c.precio), 0) AS ingresos
           FROM conciertos c
          INNER JOIN inscripciones i ON i.id_concierto = c.id_concierto
          WHERE c.id_organizador = ?',
        'i', [$id_organizador]
    );

    // Ocupación de los conciertos PRÓXIMOS: plazas ocupadas frente al aforo total.
    // Son dos consultas simples (aforo total e inscripciones) en lugar de una
    // subconsulta dentro de SUM(): es más fácil de entender y funciona igual en
    // cualquier versión de MySQL o MariaDB.
    $aforo_total = consultar_fila(
        'SELECT COALESCE(SUM(aforo), 0) AS aforo FROM conciertos WHERE id_organizador = ? AND fecha_hora > ?',
        'is', [$id_organizador, $ahora]
    );
    $inscritos_total = consultar_fila(
        'SELECT COUNT(i.id_inscripcion) AS inscritos
           FROM conciertos c
          INNER JOIN inscripciones i ON i.id_concierto = c.id_concierto
          WHERE c.id_organizador = ? AND c.fecha_hora > ?',
        'is', [$id_organizador, $ahora]
    );
    $ocu = ['aforo' => $aforo_total['aforo'] ?? 0, 'inscritos' => $inscritos_total['inscritos'] ?? 0];

    // Media de todas las valoraciones recibidas por sus conciertos.
    $val = consultar_fila(
        'SELECT COUNT(*) AS total, AVG(v.puntuacion) AS media
           FROM valoraciones v
          INNER JOIN conciertos c ON c.id_concierto = v.id_concierto
          WHERE c.id_organizador = ?',
        'i', [$id_organizador]
    );

    $aforo = (int) ($ocu['aforo'] ?? 0);
    $inscritos = (int) ($ocu['inscritos'] ?? 0);

    return [
        'total_conciertos'    => (int) ($conc['total'] ?? 0),
        'proximos'            => (int) ($conc['proximos'] ?? 0),
        'total_inscripciones' => (int) ($ins['total'] ?? 0),
        'ingresos_estimados'  => (float) ($ins['ingresos'] ?? 0),
        'aforo_proximos'      => $aforo,
        'inscritos_proximos'  => $inscritos,
        'ocupacion_proximos'  => $aforo > 0 ? (int) round($inscritos / $aforo * 100) : 0,
        'num_valoraciones'    => (int) ($val['total'] ?? 0),
        'media_valoraciones'  => isset($val['media']) && $val['media'] !== null ? (float) $val['media'] : null,
    ];
}

/**
 * Próximos conciertos de un organizador (los más cercanos primero),
 * con inscritos y media de valoraciones.
 *
 * @param int $id_organizador Organizador autenticado.
 * @param int $limite         Máximo de conciertos a devolver.
 * @return array[] Conciertos con el campo "inscritos".
 */
function listar_proximos_organizador(int $id_organizador, int $limite): array
{
    return consultar_filas(
        'SELECT ' . COLUMNAS_CONCIERTO . ', ' . SQL_INSCRITOS . ' AS inscritos
           FROM conciertos c
          WHERE c.id_organizador = ? AND c.fecha_hora > ?
          ORDER BY c.fecha_hora ASC, c.id_concierto ASC
          LIMIT ?',
        'isi', [$id_organizador, ahora(), $limite]
    );
}

/**
 * Últimas inscripciones recibidas en los conciertos de un organizador.
 *
 * @param int $id_organizador Organizador autenticado.
 * @param int $limite         Máximo de filas.
 * @return array[] nombre, id_concierto, titulo, fecha_inscripcion.
 */
function listar_ultimas_inscripciones_organizador(int $id_organizador, int $limite): array
{
    return consultar_filas(
        'SELECT u.nombre, c.id_concierto, c.titulo, i.fecha_inscripcion
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          INNER JOIN usuarios u   ON u.id_usuario   = i.id_usuario
          WHERE c.id_organizador = ?
          ORDER BY i.fecha_inscripcion DESC, i.id_inscripcion DESC
          LIMIT ?',
        'ii', [$id_organizador, $limite]
    );
}

/**
 * Últimas valoraciones recibidas en los conciertos de un organizador.
 *
 * @param int $id_organizador Organizador autenticado.
 * @param int $limite         Máximo de filas.
 * @return array[] nombre, id_concierto, titulo, puntuacion, comentario, fecha_creacion.
 */
function listar_ultimas_valoraciones_organizador(int $id_organizador, int $limite): array
{
    return consultar_filas(
        'SELECT u.nombre, c.id_concierto, c.titulo, v.puntuacion, v.comentario, v.fecha_creacion
           FROM valoraciones v
          INNER JOIN conciertos c ON c.id_concierto = v.id_concierto
          INNER JOIN usuarios u   ON u.id_usuario   = v.id_usuario
          WHERE c.id_organizador = ?
          ORDER BY v.fecha_creacion DESC, v.id_valoracion DESC
          LIMIT ?',
        'ii', [$id_organizador, $limite]
    );
}

// =====================================================================
// PANEL DEL CONSUMIDOR
// =====================================================================

/**
 * Estadísticas de un consumidor: inscripciones próximas, conciertos del
 * historial (ya celebrados), valoraciones escritas y pendientes.
 *
 * @param int $id_usuario Consumidor autenticado.
 * @return array{proximas:int,historial:int,valoraciones:int,pendientes:int}
 */
function obtener_estadisticas_consumidor(int $id_usuario): array
{
    $ahora = ahora();

    $ins = consultar_fila(
        'SELECT COALESCE(SUM(c.fecha_hora > ?), 0) AS proximas, COALESCE(SUM(c.fecha_hora <= ?), 0) AS historial
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          WHERE i.id_usuario = ?',
        'ssi', [$ahora, $ahora, $id_usuario]
    );
    $val = consultar_fila('SELECT COUNT(*) AS total FROM valoraciones WHERE id_usuario = ?', 'i', [$id_usuario]);

    return [
        'proximas'     => (int) ($ins['proximas'] ?? 0),
        'historial'    => (int) ($ins['historial'] ?? 0),
        'valoraciones' => (int) ($val['total'] ?? 0),
        'pendientes'   => count(listar_pendientes_valorar($id_usuario)),
    ];
}

/**
 * Conciertos DISPONIBLES para un consumidor: próximos, con plazas libres y
 * en los que todavía NO está inscrito.
 *
 * - NOT EXISTS excluye los conciertos en los que ya tiene inscripción.
 * - "inscritos < aforo" excluye los que tienen el aforo completo.
 *
 * @param int $id_usuario Consumidor autenticado.
 * @param int $limite     Máximo de conciertos.
 * @return array[] Conciertos con inscritos, media y número de valoraciones.
 */
function listar_conciertos_disponibles(int $id_usuario, int $limite): array
{
    return consultar_filas(
        'SELECT ' . COLUMNAS_CONCIERTO . ', ' . SQL_INSCRITOS . ' AS inscritos,
                ' . SQL_MEDIA . ' AS media_valoracion, ' . SQL_NUM_VALORACIONES . ' AS num_valoraciones
           FROM conciertos c
          WHERE c.fecha_hora > ?
            AND ' . SQL_INSCRITOS . ' < c.aforo
            AND NOT EXISTS (SELECT 1 FROM inscripciones x
                             WHERE x.id_concierto = c.id_concierto AND x.id_usuario = ?)
          ORDER BY c.fecha_hora ASC, c.id_concierto ASC
          LIMIT ?',
        'sii', [ahora(), $id_usuario, $limite]
    );
}
