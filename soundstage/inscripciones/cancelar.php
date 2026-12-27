<?php
/**
 * inscripciones/cancelar.php
 * ---------------------------------------------------------------------
 * Cancelar una inscripción PROPIA. Solo consumidores y solo POST.
 *
 * Seguridad:
 *   - Solo se acepta el id del concierto. La inscripción afectada es
 *     siempre la del usuario de la SESIÓN: aunque el formulario llevase un
 *     campo "id_usuario" manipulado, se ignora. Nadie puede cancelar la
 *     inscripción de otra persona.
 *   - Solo se puede cancelar mientras el concierto no haya empezado.
 *   - POST + token CSRF.
 *
 * El campo opcional "volver" indica a qué página regresar: 'detalle'
 * (desde la ficha del concierto) o, por defecto, "Mis inscripciones".
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_inscripciones.php';

requerir_rol('consumidor');
exigir_metodo_post();
verificar_csrf_o_error();

$id_concierto = leer_id($_POST);
if ($id_concierto === null) {
    ir_a_error(400);
}

// Lista blanca: solo se puede volver a dos sitios conocidos (evita redirecciones abiertas).
$volver = (($_POST['volver'] ?? '') === 'detalle')
    ? '/conciertos/detalle.php?id=' . $id_concierto
    : '/inscripciones/listar.php';

$resultado = cancelar_inscripcion(usuario_actual()['id_usuario'], $id_concierto);
$titulo = $resultado['titulo'];

switch ($resultado['estado']) {
    case 'ok':
        flash('exito', 'Has cancelado tu inscripción en «' . $titulo . '». La plaza ha quedado libre.');
        redirigir($volver);

    case 'finalizado':
        flash('error', 'No se puede cancelar la inscripción en «' . $titulo . '» porque el concierto ya ha comenzado o ha finalizado.');
        redirigir($volver);

    case 'no_inscrito':
        flash('info', 'No tenías ninguna inscripción en «' . $titulo . '», así que no hay nada que cancelar.');
        redirigir($volver);

    default: // 'no_encontrado'
        ir_a_error(404);
}
