<?php
/**
 * includes/modelo_inscripciones.php
 * ---------------------------------------------------------------------
 * Consultas SQL de la tabla `inscripciones` y reglas de negocio de las
 * inscripciones. Todo con prepared statements.
 *
 * ======================================================================
 * CÓMO SE CONTROLA EL AFORO Y LA INTEGRIDAD (resumen para explicarlo)
 * ======================================================================
 *
 * 1) NO EXISTE NINGÚN CONTADOR. Las plazas ocupadas se calculan siempre
 *    con COUNT(*) sobre `inscripciones`. Si un contador se guardase en la
 *    tabla `conciertos`, cualquier fallo a medio camino lo dejaría mal.
 *    Con COUNT(*) la disponibilidad es, por definición, siempre correcta:
 *    al inscribirse o cancelar solo se inserta o borra una fila, y la
 *    siguiente consulta ya refleja el cambio.
 *
 * 2) EL PROBLEMA DE LA CONCURRENCIA. Imagina un concierto con 1 plaza
 *    libre y dos usuarios que pulsan "Inscribirme" a la vez:
 *        A: cuenta -> 1 libre        B: cuenta -> 1 libre
 *        A: inserta                  B: inserta   => 1 plaza, 2 inscritos
 *    Cada uno comprobó "hay sitio" antes de que el otro insertara.
 *
 * 3) LA SOLUCIÓN: TRANSACCIÓN + SELECT ... FOR UPDATE.
 *    inscribir_usuario() abre una transacción y, como PRIMERA operación,
 *    bloquea la fila del concierto con FOR UPDATE. Solo una transacción
 *    puede tener esa fila bloqueada: las demás ESPERAN en esa línea.
 *    Cuando A hace COMMIT, el bloqueo se libera, B continúa y AHORA su
 *    COUNT(*) ya incluye la inscripción de A, así que B ve "aforo completo".
 *    Comprobar plazas e insertar es, de hecho, una sola operación
 *    indivisible. Es el mismo bloqueo que usan editar y eliminar
 *    concierto, por lo que tampoco se puede cambiar el aforo "en medio".
 *
 * 4) DUPLICADOS: doble protección.
 *      - Comprobación previa (mensaje claro al usuario), ya dentro del bloqueo.
 *      - Restricción UNIQUE (id_usuario, id_concierto) en la BD: la
 *        barrera definitiva. Si por cualquier motivo fallase la comprobación,
 *        MySQL rechaza el INSERT con el error 1062, que se captura aquí.
 *
 * 5) CANCELAR es una única sentencia DELETE. Una sola sentencia es atómica
 *    por sí misma (se hace entera o no se hace), así que no necesita
 *    transacción. Incluye en el WHERE el id del usuario y que el concierto
 *    no haya empezado, de modo que nadie puede cancelar la inscripción de
 *    otro ni "reescribir el historial" de un concierto pasado.
 *
 * 6) INTEGRIDAD REFERENCIAL: las FOREIGN KEY impiden inscribir a un usuario
 *    o concierto inexistente, y ON DELETE CASCADE elimina las inscripciones
 *    si se borra el usuario o el concierto (no quedan filas huérfanas).
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/modelo_conciertos.php';

/**
 * Indica si un usuario ya está inscrito en un concierto.
 *
 * @param int $id_usuario   id del usuario.
 * @param int $id_concierto id del concierto.
 * @return bool true si existe la inscripción.
 */
function usuario_esta_inscrito(int $id_usuario, int $id_concierto): bool
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT 1 FROM inscripciones WHERE id_usuario = ? AND id_concierto = ? LIMIT 1'
    );
    $sentencia->bind_param('ii', $id_usuario, $id_concierto);
    $sentencia->execute();
    $existe = $sentencia->get_result()->num_rows > 0;
    $sentencia->close();

    return $existe;
}

/**
 * Bloquea (FOR UPDATE) la fila de un concierto, sea de quien sea.
 * Debe llamarse DENTRO de una transacción y como primera consulta de ella.
 *
 * @param int $id_concierto id del concierto.
 * @return array|null id_concierto, titulo, fecha_hora, aforo; o null si no existe.
 */
function bloquear_concierto(int $id_concierto): ?array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT id_concierto, titulo, fecha_hora, aforo
           FROM conciertos
          WHERE id_concierto = ?
            FOR UPDATE'
    );
    $sentencia->bind_param('i', $id_concierto);
    $sentencia->execute();
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Inscribe a un usuario en un concierto aplicando todas las reglas.
 *
 * Orden de comprobaciones (dentro de la transacción, con el concierto bloqueado):
 *   1. El concierto existe.
 *   2. No ha empezado (no se inscribe a conciertos pasados).
 *   3. El usuario no está ya inscrito (duplicado).
 *   4. Quedan plazas: inscritos actuales < aforo.
 *   5. INSERT. Si MySQL devuelve 1062 (duplicado), se trata como 'duplicada'.
 *
 * El id del usuario lo pasa el servidor desde la sesión; nunca el navegador.
 * Comprobar el ROL es responsabilidad de la página (requerir_rol).
 *
 * @param int $id_usuario   Consumidor autenticado.
 * @param int $id_concierto Concierto elegido.
 * @return array{estado:string,titulo:string} estado: 'ok', 'no_encontrado',
 *         'finalizado', 'duplicada' o 'aforo_completo'.
 */
function inscribir_usuario(int $id_usuario, int $id_concierto): array
{
    $conexion = obtener_conexion();
    $titulo = '';

    $conexion->begin_transaction();

    try {
        // Primera operación: bloqueo. Las demás peticiones sobre este
        // concierto esperan aquí hasta que esta transacción termine.
        $concierto = bloquear_concierto($id_concierto);

        if ($concierto === null) {
            $conexion->rollback();
            return ['estado' => 'no_encontrado', 'titulo' => ''];
        }
        $titulo = $concierto['titulo'];

        if (es_finalizado($concierto['fecha_hora'])) {
            $conexion->rollback();
            return ['estado' => 'finalizado', 'titulo' => $titulo];
        }

        if (usuario_esta_inscrito($id_usuario, $id_concierto)) {
            $conexion->rollback();
            return ['estado' => 'duplicada', 'titulo' => $titulo];
        }

        // Recuento FIABLE: se hace con el bloqueo ya adquirido, así que
        // incluye todas las inscripciones confirmadas por otras peticiones.
        $ocupadas = contar_inscritos($id_concierto);

        if ($ocupadas >= (int) $concierto['aforo']) {
            $conexion->rollback();
            return ['estado' => 'aforo_completo', 'titulo' => $titulo];
        }

        $sentencia = $conexion->prepare('INSERT INTO inscripciones (id_usuario, id_concierto) VALUES (?, ?)');
        $sentencia->bind_param('ii', $id_usuario, $id_concierto);
        $sentencia->execute();
        $sentencia->close();

        $conexion->commit();   // libera el bloqueo: la siguiente petición ya verá esta plaza ocupada
        return ['estado' => 'ok', 'titulo' => $titulo];
    } catch (Throwable $ex) {
        $conexion->rollback();

        // Red de seguridad: la restricción UNIQUE de la BD ha detectado un duplicado.
        if ($ex instanceof mysqli_sql_exception && $ex->getCode() === 1062) {
            return ['estado' => 'duplicada', 'titulo' => $titulo];
        }
        throw $ex; // cualquier otro fallo lo gestiona el manejador global (error.php)
    }
}

/**
 * Cancela la inscripción de un usuario en un concierto.
 *
 * Una sola sentencia DELETE (atómica) con tres condiciones en el WHERE:
 *   - i.id_usuario = ?     -> solo puede borrar la inscripción PROPIA.
 *   - i.id_concierto = ?   -> el concierto indicado.
 *   - c.fecha_hora > ahora -> solo si el concierto aún no ha empezado.
 * Si no se borra ninguna fila, se consulta el motivo para dar un mensaje claro.
 * La plaza queda libre automáticamente, porque las plazas se cuentan con COUNT(*).
 *
 * @param int $id_usuario   Consumidor autenticado (propietario de la inscripción).
 * @param int $id_concierto Concierto del que se quiere salir.
 * @return array{estado:string,titulo:string} estado: 'ok', 'no_encontrado',
 *         'finalizado' o 'no_inscrito'.
 */
function cancelar_inscripcion(int $id_usuario, int $id_concierto): array
{
    $ahora = ahora();

    $sentencia = obtener_conexion()->prepare(
        'DELETE i
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          WHERE i.id_usuario = ? AND i.id_concierto = ? AND c.fecha_hora > ?'
    );
    $sentencia->bind_param('iis', $id_usuario, $id_concierto, $ahora);
    $sentencia->execute();
    $borradas = $sentencia->affected_rows;
    $sentencia->close();

    $concierto = obtener_concierto($id_concierto);
    $titulo = $concierto['titulo'] ?? '';

    if ($borradas === 1) {
        return ['estado' => 'ok', 'titulo' => $titulo];
    }
    if ($concierto === null) {
        return ['estado' => 'no_encontrado', 'titulo' => ''];
    }
    if (es_finalizado($concierto['fecha_hora'])) {
        return ['estado' => 'finalizado', 'titulo' => $titulo];
    }
    return ['estado' => 'no_inscrito', 'titulo' => $titulo];
}

/**
 * Devuelve las inscripciones de UN usuario (las suyas), con datos del
 * concierto y plazas ocupadas.
 *
 * PRIVACIDAD: la consulta filtra por i.id_usuario = el id recibido, y las
 * páginas solo pasan el id de la sesión. No hay forma de pedir las
 * inscripciones de otro usuario.
 *
 * @param int $id_usuario Usuario autenticado.
 * @return array[] Filas de concierto + fecha_inscripcion + inscritos,
 *                 ordenadas por fecha del concierto ascendente.
 */
function listar_inscripciones_usuario(int $id_usuario): array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT ' . COLUMNAS_CONCIERTO . ', ' . SQL_INSCRITOS . ' AS inscritos, i.fecha_inscripcion
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          WHERE i.id_usuario = ?
          ORDER BY c.fecha_hora ASC, c.id_concierto ASC'
    );
    $sentencia->bind_param('i', $id_usuario);
    $sentencia->execute();
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return $filas;
}

/**
 * Devuelve los inscritos de un concierto PARA SU ORGANIZADOR (paginado).
 *
 * PRIVACIDAD: el JOIN con conciertos exige c.id_organizador = ?, así que
 * aunque alguien llegase a llamar a esta función con el id de un concierto
 * ajeno, la consulta devolvería 0 filas. La propiedad se comprueba en el SQL.
 *
 * @param int $id_concierto   Concierto consultado.
 * @param int $id_organizador Organizador autenticado.
 * @param int $pagina         Página solicitada (empieza en 1).
 * @param int $por_pagina     Filas por página.
 * @return array{filas:array,total:int,pagina:int,total_paginas:int}
 *         Cada fila: id_usuario, nombre, email, fecha_inscripcion.
 */
function listar_inscritos_concierto(int $id_concierto, int $id_organizador, int $pagina, int $por_pagina): array
{
    $conexion = obtener_conexion();

    $sentencia = $conexion->prepare(
        'SELECT COUNT(*)
           FROM inscripciones i
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          WHERE i.id_concierto = ? AND c.id_organizador = ?'
    );
    $sentencia->bind_param('ii', $id_concierto, $id_organizador);
    $sentencia->execute();
    $total = (int) $sentencia->get_result()->fetch_row()[0];
    $sentencia->close();

    $total_paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina = min(max(1, $pagina), $total_paginas);
    $offset = ($pagina - 1) * $por_pagina;

    $sentencia = $conexion->prepare(
        'SELECT u.id_usuario, u.nombre, u.email, i.fecha_inscripcion
           FROM inscripciones i
          INNER JOIN usuarios u   ON u.id_usuario   = i.id_usuario
          INNER JOIN conciertos c ON c.id_concierto = i.id_concierto
          WHERE i.id_concierto = ? AND c.id_organizador = ?
          ORDER BY i.fecha_inscripcion ASC, i.id_inscripcion ASC
          LIMIT ? OFFSET ?'
    );
    $sentencia->bind_param('iiii', $id_concierto, $id_organizador, $por_pagina, $offset);
    $sentencia->execute();
    $filas = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'total_paginas' => $total_paginas];
}
