<?php
/**
 * config/conexion.php
 * ---------------------------------------------------------------------
 * Conexión a la base de datos mediante mysqli.
 *
 * Todos los archivos del proyecto obtienen la conexión llamando a
 * obtener_conexion(). Así hay un único punto donde se abre la conexión
 * y no se repite código de conexión en cada página.
 */

require_once __DIR__ . '/config.php';

/*
 * Se activa el modo "excepciones" de mysqli.
 *
 * Por defecto mysqli devuelve false o emite warnings cuando una consulta
 * falla, y es fácil olvidarse de comprobarlo. Con este modo, cualquier
 * error de MySQL lanza una excepción mysqli_sql_exception, de forma que:
 *   - ningún error pasa desapercibido,
 *   - podemos capturarlo con try/catch (por ejemplo, el error 1062 de
 *     "entrada duplicada" al inscribirse dos veces),
 *   - los errores no capturados se derivarán a error.php.
 */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Devuelve la conexión mysqli a la base de datos.
 *
 * Usa una variable estática: la conexión se abre la primera vez que se
 * llama a la función y en las siguientes llamadas se reutiliza la misma.
 * De este modo, aunque varios archivos pidan la conexión durante una misma
 * petición, solo se abre una vez (más eficiente).
 *
 * Establece el juego de caracteres utf8mb4 para que tildes, ñ y otros
 * símbolos se guarden y lean correctamente. Debe hacerse con
 * set_charset() y no con "SET NAMES", porque set_charset() también
 * informa a mysqli del charset real y escapa correctamente los datos.
 *
 * @return mysqli Conexión activa a la base de datos.
 * @throws mysqli_sql_exception Si no se puede conectar (servidor apagado,
 *                              credenciales o base de datos incorrectas).
 */
function obtener_conexion(): mysqli
{
    static $conexion = null;

    if ($conexion === null) {
        $conexion = new mysqli(
            DB_HOST,
            DB_USUARIO,
            DB_PASSWORD,
            DB_NOMBRE,
            DB_PUERTO
        );
        $conexion->set_charset(DB_CHARSET);
    }

    return $conexion;
}