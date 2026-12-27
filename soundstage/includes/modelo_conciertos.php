<?php
/**
 * includes/modelo_conciertos.php
 * ---------------------------------------------------------------------
 * Consultas SQL de la tabla `conciertos` (y recuentos relacionados).
 *
 * Todo el SQL del módulo de conciertos vive aquí; las páginas no
 * escriben SQL. Todas las consultas son prepared statements.
 *
 * Reglas de negocio que se aplican en este archivo (no solo en las páginas):
 *   - PROPIEDAD: actualizar y eliminar filtran siempre por id_organizador.
 *   - AFORO: un aforo nuevo nunca puede ser menor que los inscritos.
 *   - FINALIZADOS: un concierto que ya empezó no se puede modificar.
 *   - ELIMINAR: un concierto futuro con inscripciones no se puede borrar.
 *   Las operaciones de varios pasos usan TRANSACCIÓN + SELECT ... FOR UPDATE
 *   para que nadie pueda inscribirse "a mitad" de una modificación o
 *   eliminación (misma técnica que usará la inscripción).
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/funciones.php';

/**
 * Columnas por las que se puede ordenar el listado.
 * Clave = valor del parámetro ?orden= ; valor = columna SQL real.
 * Es una LISTA BLANCA: ORDER BY no admite parámetros "?", así que el
 * nombre de columna se concatena en el SQL, y solo puede salir de aquí.
 */
const ORDEN_CONCIERTOS = [
    'nombre' => 'c.titulo',
    'banda'  => 'c.artista',
    'fecha'  => 'c.fecha_hora',
];

/** Columnas básicas de un concierto (se reutilizan en varias consultas). */
const COLUMNAS_CONCIERTO = 'c.id_concierto, c.id_organizador, c.titulo, c.artista, c.descripcion,
    c.genero, c.ciudad, c.fecha_hora, c.precio, c.aforo, c.fecha_creacion, c.imagen';

/** Subconsulta que cuenta los inscritos de cada concierto (plazas ocupadas). */
const SQL_INSCRITOS = '(SELECT COUNT(*) FROM inscripciones i WHERE i.id_concierto = c.id_concierto)';

/**
 * Subconsultas de valoraciones de cada concierto. La media y el número de
 * valoraciones se calculan SIEMPRE con AVG()/COUNT(): no se guardan en ninguna
 * columna, por lo que nunca pueden quedar desactualizados.
 */
const SQL_MEDIA = '(SELECT AVG(v.puntuacion) FROM valoraciones v WHERE v.id_concierto = c.id_concierto)';
const SQL_NUM_VALORACIONES = '(SELECT COUNT(*) FROM valoraciones v WHERE v.id_concierto = c.id_concierto)';

/**
 * Vincula los parámetros (si los hay) y ejecuta una sentencia preparada.
 * Evita repetir el mismo bloque en cada consulta dinámica.
 *
 * @param mysqli_stmt $sentencia Sentencia ya preparada.
 * @param string      $tipos     Tipos de bind_param ('s', 'i', 'ss'...).
 * @param array       $valores   Valores a vincular, en orden.
 * @return void
 */
function ejecutar_sentencia(mysqli_stmt $sentencia, string $tipos, array $valores): void
{
    if ($valores) {
        $sentencia->bind_param($tipos, ...$valores);
    }
    $sentencia->execute();
}

/**
 * Devuelve las ciudades distintas con conciertos (para el filtro de ubicación).
 *
 * @return string[] Lista de ciudades ordenadas alfabéticamente.
 */
function obtener_ciudades(): array
{
    $resultado = obtener_conexion()->query('SELECT DISTINCT ciudad FROM conciertos ORDER BY ciudad');
    return array_column($resultado->fetch_all(MYSQLI_ASSOC), 'ciudad');
}

/**
 * Busca conciertos aplicando filtros, orden y paginación.
 *
 * Construye el WHERE de forma dinámica, pero SOLO con condiciones fijas
 * escritas aquí: los valores del usuario siempre van como parámetros "?".
 * El texto de búsqueda se escapa (% y _) para que el usuario no pueda usar
 * comodines de LIKE y obtener resultados inesperados.
 *
 * @param array    $filtros         Filtros ya normalizados por
 *                                  normalizar_filtros_concierto(): q, ciudad,
 *                                  desde, hasta, estado, orden, dir.
 * @param int      $pagina          Página solicitada (empieza en 1).
 * @param int      $por_pagina      Resultados por página.
 * @param int|null $id_organizador  Si se indica, solo conciertos de ese organizador.
 * @return array{conciertos:array,total:int,pagina:int,total_paginas:int}
 */
function buscar_conciertos(array $filtros, int $pagina, int $por_pagina, ?int $id_organizador = null): array
{
    $conexion = obtener_conexion();

    $condiciones = [];
    $tipos = '';
    $valores = [];

    if ($id_organizador !== null) {
        $condiciones[] = 'c.id_organizador = ?';
        $tipos .= 'i';
        $valores[] = $id_organizador;
    }

    // Búsqueda por nombre del concierto O por banda.
    if ($filtros['q'] !== '') {
        $patron = '%' . addcslashes($filtros['q'], '%_\\') . '%';
        $condiciones[] = '(c.titulo LIKE ? OR c.artista LIKE ?)';
        $tipos .= 'ss';
        $valores[] = $patron;
        $valores[] = $patron;
    }

    // Ubicación.
    if ($filtros['ciudad'] !== '') {
        $condiciones[] = 'c.ciudad = ?';
        $tipos .= 's';
        $valores[] = $filtros['ciudad'];
    }

    // Rango de fechas (de 00:00:00 del día "desde" a 23:59:59 del día "hasta").
    if ($filtros['desde'] !== '') {
        $condiciones[] = 'c.fecha_hora >= ?';
        $tipos .= 's';
        $valores[] = $filtros['desde'] . ' 00:00:00';
    }
    if ($filtros['hasta'] !== '') {
        $condiciones[] = 'c.fecha_hora <= ?';
        $tipos .= 's';
        $valores[] = $filtros['hasta'] . ' 23:59:59';
    }

    // Filtros combinados adicionales. Se leen con "?? ''" para que las llamadas
    // antiguas (que no envían estas claves) sigan funcionando igual que antes.
    // Género (lista blanca ya validada en normalizar_filtros_concierto()).
    if (($filtros['genero'] ?? '') !== '') {
        $condiciones[] = 'c.genero = ?';
        $tipos .= 's';
        $valores[] = $filtros['genero'];
    }
    // Precio máximo: conciertos que cuestan como mucho esa cantidad.
    if (($filtros['precio_max'] ?? '') !== '') {
        $condiciones[] = 'c.precio <= ?';
        $tipos .= 'd';
        $valores[] = (float) $filtros['precio_max'];
    }
    // Solo con plazas libres: inscritos (COUNT calculado) menor que el aforo.
    if (($filtros['con_plazas'] ?? '') === '1') {
        $condiciones[] = SQL_INSCRITOS . ' < c.aforo';
    }

    // Estado: se calcula con la hora actual de PHP (coherente con es_finalizado()).
    if ($filtros['estado'] === 'proximos') {
        $condiciones[] = 'c.fecha_hora > ?';
        $tipos .= 's';
        $valores[] = ahora();
    } elseif ($filtros['estado'] === 'finalizados') {
        $condiciones[] = 'c.fecha_hora <= ?';
        $tipos .= 's';
        $valores[] = ahora();
    }

    $where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

    // 1) Total de resultados (para calcular el número de páginas).
    $sentencia = $conexion->prepare('SELECT COUNT(*) FROM conciertos c ' . $where);
    ejecutar_sentencia($sentencia, $tipos, $valores);
    $total = (int) $sentencia->get_result()->fetch_row()[0];
    $sentencia->close();

    // Si piden una página que no existe (p. ej. tras filtrar), se usa la última.
    $total_paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina = min(max(1, $pagina), $total_paginas);
    $offset = ($pagina - 1) * $por_pagina;

    // 2) Página de resultados. El ORDER BY sale de la lista blanca.
    $columna = ORDEN_CONCIERTOS[$filtros['orden']] ?? ORDEN_CONCIERTOS['fecha'];
    $direccion = $filtros['dir'] === 'desc' ? 'DESC' : 'ASC';

    $sql = 'SELECT ' . COLUMNAS_CONCIERTO . ', ' . SQL_INSCRITOS . ' AS inscritos,
                   ' . SQL_MEDIA . ' AS media_valoracion, ' . SQL_NUM_VALORACIONES . ' AS num_valoraciones
              FROM conciertos c ' . $where . '
             ORDER BY ' . $columna . ' ' . $direccion . ', c.id_concierto ASC
             LIMIT ? OFFSET ?';

    $sentencia = $conexion->prepare($sql);
    ejecutar_sentencia($sentencia, $tipos . 'ii', array_merge($valores, [$por_pagina, $offset]));
    $conciertos = $sentencia->get_result()->fetch_all(MYSQLI_ASSOC);
    $sentencia->close();

    return [
        'conciertos'    => $conciertos,
        'total'         => $total,
        'pagina'        => $pagina,
        'total_paginas' => $total_paginas,
    ];
}

/**
 * Obtiene un concierto con sus datos de aforo y de organizador.
 *
 * Si se pasa $id_organizador, la propia consulta exige que el concierto
 * sea suyo (AND c.id_organizador = ?). Así, "no existe" y "existe pero es
 * de otro" son indistinguibles: nunca se revela información ajena.
 *
 * @param int      $id_concierto    id del concierto.
 * @param int|null $id_organizador  Exigir que pertenezca a este organizador.
 * @return array|null Concierto (con inscritos, num_valoraciones, media_valoracion y
 *                    nombre_organizador) o null si no existe / no es suyo.
 */
function obtener_concierto(int $id_concierto, ?int $id_organizador = null): ?array
{
    $sql = 'SELECT ' . COLUMNAS_CONCIERTO . ', u.nombre AS nombre_organizador,
                   ' . SQL_INSCRITOS . ' AS inscritos,
                   ' . SQL_NUM_VALORACIONES . ' AS num_valoraciones,
                   ' . SQL_MEDIA . ' AS media_valoracion
              FROM conciertos c
             INNER JOIN usuarios u ON u.id_usuario = c.id_organizador
             WHERE c.id_concierto = ?';
    $tipos = 'i';
    $valores = [$id_concierto];

    if ($id_organizador !== null) {
        $sql .= ' AND c.id_organizador = ?';
        $tipos .= 'i';
        $valores[] = $id_organizador;
    }

    $sentencia = obtener_conexion()->prepare($sql);
    ejecutar_sentencia($sentencia, $tipos, $valores);
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Crea un concierto. El organizador lo fija el servidor (sesión), nunca el formulario.
 *
 * @param int   $id_organizador id del organizador autenticado.
 * @param array $d              Datos ya validados y convertidos por
 *                              convertir_datos_concierto().
 * @return int id del concierto creado.
 */
function crear_concierto(int $id_organizador, array $d): int
{
    $conexion = obtener_conexion();

    $sentencia = $conexion->prepare(
        'INSERT INTO conciertos
            (id_organizador, titulo, artista, descripcion, genero, ciudad, fecha_hora, precio, aforo, imagen)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    // $d['imagen'] es el NOMBRE del archivo ya guardado (o null si no se subió imagen).
    $sentencia->bind_param(
        'isssssssis',
        $id_organizador, $d['titulo'], $d['artista'], $d['descripcion'], $d['genero'],
        $d['ciudad'], $d['fecha_hora'], $d['precio'], $d['aforo'], $d['imagen']
    );
    $sentencia->execute();
    $id = (int) $conexion->insert_id;
    $sentencia->close();

    return $id;
}

/**
 * Modifica un concierto propio aplicando las reglas de negocio.
 *
 * Todo ocurre en una transacción:
 *  1. SELECT ... FOR UPDATE bloquea la fila del concierto (y comprueba que
 *     es del organizador). Mientras dure la transacción, nadie puede
 *     inscribirse en este concierto, así que el recuento de inscritos
 *     que leemos es fiable.
 *  2. Se rechaza si el concierto ya empezó.
 *  3. Se rechaza si el nuevo aforo es menor que los inscritos actuales.
 *  4. UPDATE, filtrando otra vez por id_organizador (defensa en profundidad).
 *
 * @param int   $id_concierto    Concierto a modificar.
 * @param int   $id_organizador  Organizador autenticado (propietario).
 * @param array $d               Datos validados y convertidos.
 * @return array{estado:string,inscritos:int} estado: 'ok', 'no_encontrado',
 *         'finalizado' o 'aforo_menor_inscritos'. inscritos = inscritos actuales.
 */
function actualizar_concierto(int $id_concierto, int $id_organizador, array $d): array
{
    $conexion = obtener_conexion();
    $conexion->begin_transaction();

    try {
        $actual = bloquear_concierto_propio($id_concierto, $id_organizador);

        if ($actual === null) {
            $conexion->rollback();
            return ['estado' => 'no_encontrado', 'inscritos' => 0];
        }
        if (es_finalizado($actual['fecha_hora'])) {
            $conexion->rollback();
            return ['estado' => 'finalizado', 'inscritos' => 0];
        }

        $inscritos = contar_inscritos($id_concierto);
        if ((int) $d['aforo'] < $inscritos) {
            $conexion->rollback();
            return ['estado' => 'aforo_menor_inscritos', 'inscritos' => $inscritos];
        }

        $sentencia = $conexion->prepare(
            'UPDATE conciertos
                SET titulo = ?, artista = ?, descripcion = ?, genero = ?,
                    ciudad = ?, fecha_hora = ?, precio = ?, aforo = ?, imagen = ?
              WHERE id_concierto = ? AND id_organizador = ?'
        );
        // $d['imagen']: nombre del archivo que debe quedar asociado (el nuevo, el
        // anterior si no se cambia, o null si se quita). Lo decide la página.
        $sentencia->bind_param(
            'sssssssisii',
            $d['titulo'], $d['artista'], $d['descripcion'], $d['genero'],
            $d['ciudad'], $d['fecha_hora'], $d['precio'], $d['aforo'], $d['imagen'],
            $id_concierto, $id_organizador
        );
        $sentencia->execute();
        $sentencia->close();

        $conexion->commit();
        return ['estado' => 'ok', 'inscritos' => $inscritos];
    } catch (Throwable $ex) {
        $conexion->rollback();
        throw $ex;
    }
}

/**
 * Elimina un concierto propio si las reglas lo permiten.
 *
 * REGLA: un concierto que AÚN NO HA TENIDO LUGAR y tiene inscripciones no
 * se puede eliminar (hay personas que cuentan con asistir). Un concierto
 * ya finalizado sí, porque sus inscripciones están "resueltas" (el evento
 * ocurrió). En ese caso la BD borra en cascada (ON DELETE CASCADE) las
 * inscripciones y valoraciones asociadas; se devuelven los recuentos
 * para informar al organizador.
 *
 * Todo en una transacción con la fila bloqueada, para que nadie se inscriba
 * entre la comprobación y el DELETE.
 *
 * @param int $id_concierto    Concierto a eliminar.
 * @param int $id_organizador  Organizador autenticado (propietario).
 * @return array{estado:string,titulo:string,inscritos:int,valoraciones:int}
 *         estado: 'ok', 'no_encontrado' o 'con_inscripciones'.
 */
function eliminar_concierto(int $id_concierto, int $id_organizador): array
{
    $conexion = obtener_conexion();
    $conexion->begin_transaction();

    try {
        $actual = bloquear_concierto_propio($id_concierto, $id_organizador);

        if ($actual === null) {
            $conexion->rollback();
            return ['estado' => 'no_encontrado', 'titulo' => '', 'inscritos' => 0, 'valoraciones' => 0];
        }

        $inscritos = contar_inscritos($id_concierto);

        if ($inscritos > 0 && !es_finalizado($actual['fecha_hora'])) {
            $conexion->rollback();
            return ['estado' => 'con_inscripciones', 'titulo' => $actual['titulo'],
                    'inscritos' => $inscritos, 'valoraciones' => 0];
        }

        $sentencia = $conexion->prepare('SELECT COUNT(*) FROM valoraciones WHERE id_concierto = ?');
        $sentencia->bind_param('i', $id_concierto);
        $sentencia->execute();
        $valoraciones = (int) $sentencia->get_result()->fetch_row()[0];
        $sentencia->close();

        $sentencia = $conexion->prepare('DELETE FROM conciertos WHERE id_concierto = ? AND id_organizador = ?');
        $sentencia->bind_param('ii', $id_concierto, $id_organizador);
        $sentencia->execute();
        $sentencia->close();

        $conexion->commit();
        // Se devuelve el nombre de la imagen para que la página borre el archivo
        // DESPUÉS de confirmar el borrado en la BD (si el COMMIT falla, la imagen se conserva).
        return ['estado' => 'ok', 'titulo' => $actual['titulo'],
                'inscritos' => $inscritos, 'valoraciones' => $valoraciones,
                'imagen' => $actual['imagen']];
    } catch (Throwable $ex) {
        $conexion->rollback();
        throw $ex;
    }
}

/**
 * Bloquea (FOR UPDATE) la fila de un concierto, solo si es del organizador.
 * Debe llamarse DENTRO de una transacción abierta.
 *
 * @param int $id_concierto   id del concierto.
 * @param int $id_organizador id del organizador propietario.
 * @return array|null id_concierto, titulo, fecha_hora, aforo; o null si no
 *                    existe o no es suyo.
 */
function bloquear_concierto_propio(int $id_concierto, int $id_organizador): ?array
{
    $sentencia = obtener_conexion()->prepare(
        'SELECT id_concierto, titulo, fecha_hora, aforo, imagen
           FROM conciertos
          WHERE id_concierto = ? AND id_organizador = ?
            FOR UPDATE'
    );
    $sentencia->bind_param('ii', $id_concierto, $id_organizador);
    $sentencia->execute();
    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Cuenta las inscripciones (plazas ocupadas) de un concierto.
 * El aforo ocupado nunca se guarda: se calcula siempre con COUNT(*).
 *
 * @param int $id_concierto id del concierto.
 * @return int Número de inscritos.
 */
function contar_inscritos(int $id_concierto): int
{
    $sentencia = obtener_conexion()->prepare('SELECT COUNT(*) FROM inscripciones WHERE id_concierto = ?');
    $sentencia->bind_param('i', $id_concierto);
    $sentencia->execute();
    $total = (int) $sentencia->get_result()->fetch_row()[0];
    $sentencia->close();

    return $total;
}

/**
 * Devuelve un array de filtros completo con los valores por defecto,
 * aplicando los cambios indicados. Lo usan la portada y los paneles, que
 * llaman a buscar_conciertos() sin pasar por un formulario de filtros.
 *
 * @param array $cambios Claves a sobrescribir (p. ej. ['estado' => 'proximos']).
 * @return array Filtros listos para buscar_conciertos().
 */
function filtros_concierto_por_defecto(array $cambios = []): array
{
    return array_merge([
        'q' => '', 'ciudad' => '', 'desde' => '', 'hasta' => '',
        'genero' => '', 'precio_max' => '', 'con_plazas' => '',
        'estado' => 'proximos', 'orden' => 'fecha', 'dir' => 'asc', 'pagina' => 1,
    ], $cambios);
}
