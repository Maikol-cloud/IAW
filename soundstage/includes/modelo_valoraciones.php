<?php
/**
 * includes/modelo_valoraciones.php
 * ---------------------------------------------------------------------
 * Consultas SQL y reglas de negocio de la tabla `valoraciones`.
 * Todo con prepared statements.
 *
 * REGLAS DE NEGOCIO (resumen)
 * ---------------------------
 *  1. Solo se valora un concierto FINALIZADO (fecha_hora <= ahora).
 *  2. Solo valora quien ESTUVO INSCRITO en ese concierto.
 *  3. Una sola valoración por usuario y concierto (duplicados).
 *  4. Puntuación entera de 1 a 5. Reseña OPCIONAL.
 *  5. Solo el AUTOR modifica o elimina su valoración.
 *  6. La media NO se guarda: se calcula con AVG(). Así nunca se desincroniza.
 *
 * ¿POR QUÉ NO HACE FALTA UNA TRANSACCIÓN AL CREAR?
 * Es un único INSERT sobre una tabla. Las condiciones 1 y 2 no pueden
 * cambiar una vez el concierto ha empezado (no se puede cancelar una
 * inscripción ni editar un concierto finalizado), así que no hay carrera
 * posible. La única que existe, dos envíos simultáneos del mismo usuario,
 * la resuelve la restricción UNIQUE (id_usuario, id_concierto) de la BD:
 * el segundo INSERT falla con el error 1062 y se captura aquí.
 *
 * Nota sobre la reseña opcional: la columna `comentario` es NOT NULL
 * (esquema aprobado), así que una valoración sin reseña guarda una cadena
 * vacía ''. La interfaz muestra "Sin reseña escrita".
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/modelo_conciertos.php';
require_once __DIR__ . '/modelo_inscripciones.php';

/**
 * Columnas de una valoración (se reutilizan en varias consultas).
 * El alias "v" debe ser el de la tabla valoraciones.
 */
const COLUMNAS_VALORACION = 'v.id_valoracion, v.id_usuario, v.id_concierto, v.puntuacion,
    v.comentario, v.fecha_creacion, v.fecha_modificacion';

/**
 * Comprueba si un usuario puede valorar un concierto y, si no, por qué.
 *
 * Se usa dos veces: al abrir el formulario (para no enseñar un formulario
 * que va a fallar) y dentro de crear_valoracion() (la comprobación que de
 * verdad protege, porque la página podría haberse abierto hace rato).
 *
 * @param int $id_usuario   Consumidor autenticado.
 * @param int $id_concierto Concierto que se quiere valorar.
 * @return string 'ok', 'no_encontrado', 'no_finalizado', 'no_inscrito' o 'duplicada'.
 */
function comprobar_puede_valorar(int $id_usuario, int $id_concierto): string
{
    $sentencia = obtener_conexion()->prepare('SELECT fecha_hora FROM conciertos WHERE id_concierto = ?');
    $sentencia->bind_param('i', $id_concierto);
    $sentencia->execute();
    $concierto = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    if ($concierto === null) {
        return 'no_encontrado';
    }
    if (!es_finalizado($concierto['fecha_hora'])) {
        return 'no_finalizado';          // regla 1
    }
    if (!usuario_esta_inscrito($id_usuario, $id_concierto)) {
        return 'no_inscrito';            // regla 2
    }
    if (obtener_valoracion_de_usuario($id_usuario, $id_concierto) !== null) {
        return 'duplicada';              // regla 3
    }
    return 'ok';
}

/**
 * Crea una valoración aplicando todas las reglas.
 *
 * El id del usuario lo pasa el servidor desde la sesión, nunca el navegador.
 * Los datos (puntuación 1-5 y reseña) deben haber pasado validar_valoracion().
 * Si por cualquier motivo llegase una puntuación fuera de rango, el CHECK
 * de la BD (chk_valoraciones_puntuacion) la rechazaría: doble red de seguridad.
 *
 * @param int    $id_usuario   Consumidor autenticado.
 * @param int    $id_concierto Concierto valorado.
 * @param int    $puntuacion   Estrellas, de 1 a 5.
 * @param string $comentario   Reseña ('' si no se escribe).
 * @return array{estado:string} 'ok' o el motivo de rechazo de comprobar_puede_valorar().
 */
function crear_valoracion(int $id_usuario, int $id_concierto, int $puntuacion, string $comentario): array
{
    $estado = comprobar_puede_valorar($id_usuario, $id_concierto);
    if ($estado !== 'ok') {
        return ['estado' => $estado];
    }

    try {
        $sentencia = obtener_conexion()->prepare(
            'INSERT INTO valoraciones (id_usuario, id_concierto, puntuacion, comentario)
             VALUES (?, ?, ?, ?)'
        );
        $sentencia->bind_param('iiis', $id_usuario, $id_concierto, $puntuacion, $comentario);
        $sentencia->execute();
        $sentencia->close();
    } catch (mysqli_sql_exception $ex) {
        // 1062 = clave duplicada: otra petición idéntica se adelantó (UNIQUE).
        if ($ex->getCode() === 1062) {
            return ['estado' => 'duplicada'];
        }
        throw $ex;
    }

    return ['estado' => 'ok'];
}

/**
 * Devuelve la valoración que un usuario ha hecho de un concierto (si existe).
 *
 * @param int $id_usuario   Autor.
 * @param int $id_concierto Concierto.
 * @return array|null Fila de valoracion o null si no ha valorado.
 */
function obtener_valoracion_de_usuario(int $id_usuario, int $id_concierto): ?array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT ' . COLUMNAS_VALORACION . '
           FROM valoraciones v
          WHERE v.id_usuario = ? AND v.id_concierto = ?'
    );
    $sentencia->bind_param('ii', $id_usuario, $id_concierto);
    $sentencia->execute();
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Obtiene UNA valoración, solo si pertenece al usuario indicado.
 *
 * Es la comprobación de propiedad: el WHERE exige v.id_usuario = ?.
 * Una valoración inexistente y una ajena son indistinguibles (null).
 *
 * @param int $id_valoracion id de la valoración.
 * @param int $id_usuario    Usuario de la sesión.
 * @return array|null Valoración con datos del concierto, o null.
 */
function obtener_valoracion_propia(int $id_valoracion, int $id_usuario): ?array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT ' . COLUMNAS_VALORACION . ', c.titulo, c.artista, c.ciudad, c.fecha_hora, c.genero
           FROM valoraciones v
          INNER JOIN conciertos c ON c.id_concierto = v.id_concierto
          WHERE v.id_valoracion = ? AND v.id_usuario = ?'
    );
    $sentencia->bind_param('ii', $id_valoracion, $id_usuario);
    $sentencia->execute();
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Modifica la puntuación y la reseña de una valoración PROPIA.
 *
 * Solo cambian esos dos campos: el concierto y el autor son inmutables
 * (no se pueden "mover" valoraciones a otro concierto). El WHERE incluye
 * id_usuario, así que aunque se manipule el id de la URL, un usuario no
 * puede alterar la valoración de otro.
 *
 * Detalle técnico: si el usuario guarda sin cambiar nada, MySQL informa
 * de 0 filas afectadas. Por eso, ante 0 filas se comprueba que la
 * valoración exista y sea suya antes de dar un error.
 *
 * @param int    $id_valoracion Valoración a modificar.
 * @param int    $id_usuario    Usuario de la sesión (autor).
 * @param int    $puntuacion    Nuevas estrellas (1-5).
 * @param string $comentario    Nueva reseña ('' para quitarla).
 * @return string 'ok' o 'no_encontrado' (no existe o no es suya).
 */
function actualizar_valoracion(int $id_valoracion, int $id_usuario, int $puntuacion, string $comentario): string
{
    $sentencia = obtener_conexion()->prepare(
        'UPDATE valoraciones
            SET puntuacion = ?, comentario = ?
          WHERE id_valoracion = ? AND id_usuario = ?'
    );
    $sentencia->bind_param('isii', $puntuacion, $comentario, $id_valoracion, $id_usuario);
    $sentencia->execute();
    $afectadas = $sentencia->affected_rows;
    $sentencia->close();

    if ($afectadas > 0) {
        return 'ok';
    }
    // 0 filas: o no hubo cambios (sigue siendo "ok") o no existe / no es suya.
    return obtener_valoracion_propia($id_valoracion, $id_usuario) !== null ? 'ok' : 'no_encontrado';
}

/**
 * Elimina una valoración PROPIA.
 *
 * @param int $id_valoracion Valoración a eliminar.
 * @param int $id_usuario    Usuario de la sesión (autor).
 * @return array{estado:string,id_concierto:int} estado 'ok' o 'no_encontrado'
 *         (no existe o no es suya); id_concierto sirve para volver a su listado.
 */
function eliminar_valoracion(int $id_valoracion, int $id_usuario): array
{
    $existente = obtener_valoracion_propia($id_valoracion, $id_usuario);
    if ($existente === null) {
        return ['estado' => 'no_encontrado', 'id_concierto' => 0];
    }

    $sentencia = obtener_conexion()->prepare(
        'DELETE FROM valoraciones WHERE id_valoracion = ? AND id_usuario = ?'
    );
    $sentencia->bind_param('ii', $id_valoracion, $id_usuario);
    $sentencia->execute();
    $sentencia->close();

    return ['estado' => 'ok', 'id_concierto' => (int) $existente['id_concierto']];
}

/**
 * Resumen de las valoraciones de un concierto: total, media y reparto por estrellas.
 *
 * La media se calcula SIEMPRE aquí con AVG() sobre las valoraciones
 * existentes; no hay ningún campo "media" que pueda quedar desactualizado.
 * SUM(condición) cuenta las filas que cumplen la condición (1 si cierta, 0 si no).
 *
 * @param int $id_concierto Concierto consultado.
 * @return array{total:int,media:float|null,distribucion:array<int,int>}
 *         media es null si no hay valoraciones; distribucion[5..1] = nº de valoraciones.
 */
function obtener_resumen_valoraciones(int $id_concierto): array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT COUNT(*) AS total, AVG(puntuacion) AS media,
                COALESCE(SUM(puntuacion = 5), 0) AS e5, COALESCE(SUM(puntuacion = 4), 0) AS e4,
                COALESCE(SUM(puntuacion = 3), 0) AS e3, COALESCE(SUM(puntuacion = 2), 0) AS e2,
                COALESCE(SUM(puntuacion = 1), 0) AS e1
           FROM valoraciones
          WHERE id_concierto = ?'
    );
    $sentencia->bind_param('i', $id_concierto);
    $sentencia->execute();
    $f = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return [
        'total' => (int) $f['total'],
        'media' => $f['media'] === null ? null : (float) $f['media'],
        'distribucion' => [5 => (int) $f['e5'], 4 => (int) $f['e4'], 3 => (int) $f['e3'],
                           2 => (int) $f['e2'], 1 => (int) $f['e1']],
    ];
}

/**
 * Lista las valoraciones de un concierto (de la más reciente a la más antigua), paginadas.
 *
 * Es información pública del concierto: se muestra el nombre del autor, no su email.
 *
 * @param int $id_concierto Concierto consultado.
 * @param int $pagina       Página solicitada (empieza en 1).
 * @param int $por_pagina   Valoraciones por página.
 * @return array{filas:array,total:int,pagina:int,total_paginas:int}
 */
function listar_valoraciones_concierto(int $id_concierto, int $pagina, int $por_pagina): array
{
    $conexion = obtener_conexion();

    $sentencia = $conexion->prepare('SELECT COUNT(*) FROM valoraciones WHERE id_concierto = ?');
    $sentencia->bind_param('i', $id_concierto);
    $sentencia->execute();
    $total = (int) $sentencia->get_result()->fetch_row()[0];
    $sentencia->close();

    $total_paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina = min(max(1, $pagina), $total_paginas);
    $offset = ($pagina - 1) * $por_pagina;

    $sentencia = $conexion->prepare(
        'SELECT ' . COLUMNAS_VALORACION . ', u.nombre
           FROM valoraciones v
          INNER JOIN usuarios u ON u.id_usuario = v.id_usuario
          WHERE v.id_concierto = ?
          ORDER BY v.fecha_creacion DESC, v.id_valoracion DESC
          LIMIT ? OFFSET ?'
    );
    $sentencia->bind_param('iii', $id_concierto, $por_pagina, $offset);
    $sentencia->execute();
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'total_paginas' => $total_paginas];
}

/**
 * Lista las valoraciones de UN usuario (las suyas) con los datos del concierto.
 * PRIVACIDAD: filtra por v.id_usuario y las páginas pasan solo el id de la sesión.
 *
 * @param int $id_usuario Usuario autenticado.
 * @return array[] Valoraciones, de la más reciente a la más antigua.
 */
function listar_valoraciones_usuario(int $id_usuario): array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT ' . COLUMNAS_VALORACION . ', c.titulo, c.artista, c.ciudad, c.fecha_hora, c.genero
           FROM valoraciones v
          INNER JOIN conciertos c ON c.id_concierto = v.id_concierto
          WHERE v.id_usuario = ?
          ORDER BY v.fecha_creacion DESC, v.id_valoracion DESC'
    );
    $sentencia->bind_param('i', $id_usuario);
    $sentencia->execute();
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return $filas;
}

/**
 * Lista los conciertos que el usuario puede valorar y aún no ha valorado:
 * finalizados, con inscripción suya y sin valoración (LEFT JOIN ... IS NULL).
 *
 * @param int $id_usuario Usuario autenticado.
 * @return array[] Conciertos pendientes de valorar, los más recientes primero.
 */
function listar_pendientes_valorar(int $id_usuario): array
{
    $ahora = ahora();

    $sentencia = obtener_conexion()->prepare(
        'SELECT ' . COLUMNAS_CONCIERTO . '
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
           LEFT JOIN valoraciones v ON v.id_concierto = i.id_concierto AND v.id_usuario = i.id_usuario
          WHERE i.id_usuario = ? AND c.fecha_hora <= ? AND v.id_valoracion IS NULL
          ORDER BY c.fecha_hora DESC'
    );
    $sentencia->bind_param('is', $id_usuario, $ahora);
    $sentencia->execute();
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return $filas;
}
