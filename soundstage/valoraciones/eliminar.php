<?php
/**
 * valoraciones/eliminar.php
 * ---------------------------------------------------------------------
 * DELETE: eliminar una valoración PROPIA. Solo consumidores y solo POST.
 * No muestra nada: procesa, avisa y redirige (lo envía un botón con
 * confirmación en "Mis valoraciones" o en la lista de un concierto).
 *
 * Seguridad:
 *   - POST + token CSRF.
 *   - El id de la valoración llega por el formulario, pero NO se confía
 *     en él: eliminar_valoracion() borra solo si pertenece al usuario de la
 *     sesión (DELETE ... WHERE id_valoracion = ? AND id_usuario = ?).
 *   - "volver" solo admite dos valores conocidos (lista blanca).
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_valoraciones.php';

requerir_rol('consumidor');   // sin sesión -> login; organizador -> 403
exigir_metodo_post();         // por GET -> 405
verificar_csrf_o_error();     // sin token válido -> error

$id = leer_id($_POST);
if ($id === null) {
    ir_a_error(400);
}

$resultado = eliminar_valoracion($id, usuario_actual()['id_usuario']);

if ($resultado['estado'] !== 'ok') {
    ir_a_error(404);   // no existe o es de otro usuario: misma respuesta
}

flash('exito', 'Tu valoración se ha eliminado.');

if (($_POST['volver'] ?? '') === 'concierto') {
    redirigir('/valoraciones/listar.php?concierto=' . $resultado['id_concierto']);
}
redirigir('/valoraciones/listar.php');
