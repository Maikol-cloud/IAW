<?php
/**
 * includes/modelo_usuarios.php
 * ---------------------------------------------------------------------
 * Consultas SQL de la tabla `usuarios`.
 *
 * Todo el SQL relacionado con usuarios vive aquí (las páginas no
 * escriben SQL). Todas las consultas usan prepared statements: los
 * valores viajan separados de la sentencia SQL, por lo que un dato
 * malicioso como "' OR 1=1 --" nunca se interpreta como código.
 */

require_once __DIR__ . '/../config/conexion.php';

/**
 * Busca un usuario por su email.
 *
 * Devuelve también password_hash porque login.php lo necesita para
 * password_verify(). Ese campo NUNCA debe guardarse en sesión ni mostrarse.
 *
 * @param string $email Email normalizado (minúsculas, sin espacios).
 * @return array|null Fila del usuario o null si no existe.
 */
function buscar_usuario_por_email(string $email): ?array
{
    $conexion = obtener_conexion();

    $sentencia = $conexion->prepare(
        'SELECT id_usuario, nombre, email, password_hash, rol
           FROM usuarios
          WHERE email = ?'
    );
    $sentencia->bind_param('s', $email);
    $sentencia->execute();

    $fila = $sentencia->get_result()->fetch_assoc();
    $sentencia->close();

    return $fila ?: null;
}

/**
 * Comprueba si ya existe una cuenta con ese email.
 *
 * @param string $email Email normalizado.
 * @return bool true si ya está registrado.
 */
function email_existe(string $email): bool
{
    $conexion = obtener_conexion();

    $sentencia = $conexion->prepare('SELECT 1 FROM usuarios WHERE email = ? LIMIT 1');
    $sentencia->bind_param('s', $email);
    $sentencia->execute();

    $existe = $sentencia->get_result()->num_rows > 0;
    $sentencia->close();

    return $existe;
}

/**
 * Crea un usuario nuevo con rol CONSUMIDOR y devuelve su id.
 *
 * DECISIÓN DE SEGURIDAD: la función no recibe el rol como parámetro y
 * el valor 'consumidor' está escrito directamente en el SQL. Así es
 * imposible, aunque alguien manipule el formulario, que el registro
 * público cree un organizador. Los organizadores se crean fuera de la
 * aplicación (script SQL / administrador).
 *
 * La contraseña se guarda con password_hash(): algoritmo bcrypt con
 * "salt" aleatorio incluido. PASSWORD_DEFAULT permite que PHP use un
 * algoritmo más fuerte en el futuro sin tocar este código.
 *
 * Aunque registro.php comprueba antes si el email existe, entre esa
 * comprobación y el INSERT otro usuario podría registrarse con el mismo
 * email. La restricción UNIQUE de la BD lo detecta (error 1062) y aquí
 * se captura para devolver null en lugar de romper la página.
 *
 * @param string $nombre   Nombre ya validado.
 * @param string $email    Email ya validado y normalizado.
 * @param string $password Contraseña en claro ya validada.
 * @return int|null id del nuevo usuario, o null si el email ya existía.
 * @throws mysqli_sql_exception Ante cualquier otro error de MySQL.
 */
function crear_usuario_consumidor(string $nombre, string $email, string $password): ?int
{
    $conexion = obtener_conexion();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $sentencia = $conexion->prepare(
            "INSERT INTO usuarios (nombre, email, password_hash, rol)
             VALUES (?, ?, ?, 'consumidor')"
        );
        $sentencia->bind_param('sss', $nombre, $email, $hash);
        $sentencia->execute();

        $id = $conexion->insert_id;
        $sentencia->close();

        return (int) $id;
    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() === 1062) {
            return null; // email duplicado (condición de carrera)
        }
        throw $ex;
    }
}
