<?php
/**
 * inscripciones/crear.php
 * ---------------------------------------------------------------------
 * Inscribirse en un concierto. Solo consumidores y solo POST.
 * No muestra nada: procesa, avisa con un mensaje y redirige al detalle
 * del concierto (patrón Post/Redirect/Get: F5 no repite la inscripción).
 *
 * Seguridad:
 *   - requerir_rol('consumidor'): un organizador o un visitante no entran.
 *   - POST + token CSRF: otra web no puede inscribir al usuario sin que lo sepa.
 *   - El id del USUARIO sale de la sesión; del formulario solo llega el
 *     id del concierto, y se valida como entero.
 *   - Las reglas (aforo, duplicados, conciertos pasados) las aplica
 *     inscribir_usuario() dentro de una transacción.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_inscripciones.php';

requerir_rol('consumidor');   // sin sesión -> login; organizador -> 403
exigir_metodo_post();         // por GET -> 405
verificar_csrf_o_error();     // sin token válido -> error

$id_concierto = leer_id($_POST);
if ($id_concierto === null) {
    ir_a_error(400);
}

$resultado = inscribir_usuario(usuario_actual()['id_usuario'], $id_concierto);
$titulo = $resultado['titulo'];
$destino = '/conciertos/detalle.php?id=' . $id_concierto;

switch ($resultado['estado']) {
    case 'ok':
        flash('exito', 'Te has inscrito en «' . $titulo . '». ¡Nos vemos allí!');
        redirigir($destino);

    case 'duplicada':
        flash('info', 'Ya estabas inscrito en «' . $titulo . '». Solo se permite una inscripción por concierto.');
        redirigir($destino);

    case 'aforo_completo':
        flash('error', 'No se ha podido completar la inscripción: «' . $titulo . '» tiene el aforo completo.');
        redirigir($destino);

    case 'finalizado':
        flash('error', 'No puedes inscribirte en «' . $titulo . '» porque el concierto ya ha comenzado o ha finalizado.');
        redirigir($destino);

    default: // 'no_encontrado'
        ir_a_error(404);
}
