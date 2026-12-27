<?php
/**
 * conciertos/eliminar.php
 * ---------------------------------------------------------------------
 * DELETE: elimina un concierto PROPIO. Solo organizadores y solo POST.
 * No muestra nada: procesa, avisa y redirige (lo envía el botón de detalle.php).
 *
 * Reglas (las aplica eliminar_concierto() en una transacción):
 *   - Solo el organizador propietario puede eliminar.
 *   - Un concierto FUTURO con inscripciones NO se puede eliminar: se
 *     explica el motivo y cómo resolverlo.
 *   - Un concierto FINALIZADO sí; se borran también sus inscripciones y
 *     valoraciones (ON DELETE CASCADE) y se informa de cuántas eran.
 *   - Al eliminar el concierto se borra también su imagen subida del disco.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_conciertos.php';
require_once __DIR__ . '/../includes/imagenes.php';

requerir_rol('organizador');   // sin sesión -> login; consumidor -> 403
exigir_metodo_post();          // por GET -> 405
verificar_csrf_o_error();      // sin token válido -> error

// El id viaja en el POST, pero NO se confía en él: la propiedad se
// comprueba dentro de eliminar_concierto() con el id de la sesión.
$id = leer_id($_POST);
if ($id === null) {
    ir_a_error(400);
}

$resultado = eliminar_concierto($id, usuario_actual()['id_usuario']);

switch ($resultado['estado']) {
    case 'ok':
        // La BD ya confirmó el borrado: se elimina también el archivo de imagen subido
        // (las imágenes de ejemplo demo_*.jpg nunca se borran; ver imagenes.php).
        eliminar_imagen_concierto($resultado['imagen'] ?? null);
        $mensaje = 'Concierto «' . $resultado['titulo'] . '» eliminado.';
        if ($resultado['inscritos'] > 0 || $resultado['valoraciones'] > 0) {
            $mensaje .= ' También se eliminaron ' . $resultado['inscritos'] . ' inscripciones y '
                . $resultado['valoraciones'] . ' valoraciones asociadas.';
        }
        flash('exito', $mensaje);
        redirigir('/conciertos/listar.php?mios=1');

    case 'con_inscripciones':
        // Error comprensible + cómo resolverlo.
        flash('error', 'No se puede eliminar «' . $resultado['titulo'] . '»: tiene '
            . $resultado['inscritos'] . ' inscripción(es) activa(s) y el concierto aún no ha tenido lugar. '
            . 'Para poder eliminarlo: espera a que el concierto finalice, o pide a los inscritos que '
            . 'cancelen su inscripción desde «Mis inscripciones». '
            . 'Si solo necesitas cambiar algo (fecha, ciudad, aforo...), puedes editar el concierto.');
        redirigir('/conciertos/detalle.php?id=' . $id);

    default: // 'no_encontrado': no existe o es de otro organizador
        ir_a_error(404);
}
