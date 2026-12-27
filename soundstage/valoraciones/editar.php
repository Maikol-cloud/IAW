<?php
/**
 * valoraciones/editar.php
 * ---------------------------------------------------------------------
 * UPDATE: modificar una valoración PROPIA. Solo consumidores.
 * URL: /valoraciones/editar.php?id=ID_VALORACION
 *
 * Control de propiedad (siempre en el servidor):
 *   - obtener_valoracion_propia($id, $id_usuario) solo devuelve la
 *     valoración si es del usuario de la sesión (WHERE id_usuario = ?).
 *   - actualizar_valoracion() lo vuelve a exigir en el propio UPDATE.
 *   - Si no existe o es de otra persona, la respuesta es la misma (404).
 *
 * Solo se pueden cambiar la puntuación y la reseña. El concierto y el
 * autor no se leen del formulario, así que no pueden manipularse.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_valoraciones.php';

requerir_rol('consumidor');

$id_usuario = usuario_actual()['id_usuario'];
$id = leer_id($_GET);
$valoracion = $id === null ? null : obtener_valoracion_propia($id, $id_usuario);

if ($valoracion === null) {
    ir_a_error(404);
}

$errores = [];
$datos = [
    'puntuacion' => (string) $valoracion['puntuacion'],
    'comentario' => $valoracion['comentario'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf_o_error();

    $datos = leer_datos_valoracion();
    $errores = validar_valoracion($datos);

    if (empty($errores)) {
        $estado = actualizar_valoracion($id, $id_usuario, (int) $datos['puntuacion'], $datos['comentario']);

        if ($estado !== 'ok') {
            ir_a_error(404);
        }

        flash('exito', 'Tu valoración se ha actualizado correctamente.');
        redirigir('/valoraciones/listar.php?concierto=' . (int) $valoracion['id_concierto']);
    }
}

$accion = url('/valoraciones/editar.php?id=' . $id);
$texto_boton = 'Guardar cambios';
$url_cancelar = url('/valoraciones/listar.php');

$titulo_pagina = 'Editar valoración';
require __DIR__ . '/../includes/header.php';
?>

<h1>Editar valoración</h1>
<p class="subtitulo">«<?= e($valoracion['titulo']) ?>» · <?= e($valoracion['artista']) ?> · <?= e(formatear_fecha($valoracion['fecha_hora'])) ?></p>

<?php if (!empty($errores)): ?>
    <div class="aviso aviso-error" role="alert">Revisa los campos marcados: hay errores en el formulario.</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/form_valoracion.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
