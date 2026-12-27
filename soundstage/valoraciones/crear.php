<?php
/**
 * valoraciones/crear.php
 * ---------------------------------------------------------------------
 * CREATE: escribir una valoración de un concierto. Solo consumidores.
 * URL: /valoraciones/crear.php?concierto=ID
 *
 * Flujo (Post/Redirect/Get):
 *   GET  -> comprueba que el usuario PUEDE valorar y muestra el formulario.
 *   POST -> CSRF -> validar -> crear_valoracion() (vuelve a comprobar las
 *           reglas) -> aviso -> redirige a las valoraciones del concierto.
 *
 * Reglas que se aplican (en modelo_valoraciones.php): el concierto debe
 * haber finalizado, el usuario debe haber estado inscrito y no puede
 * haberlo valorado ya. El id del usuario sale de la sesión.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_valoraciones.php';

requerir_rol('consumidor');

$id_usuario = usuario_actual()['id_usuario'];
$id_concierto = leer_id($_GET, 'concierto');
if ($id_concierto === null) {
    ir_a_error(404);
}

/**
 * Traduce el motivo de rechazo en un aviso para el usuario y redirige.
 * Si el estado es 'ok' no hace nada y devuelve el control.
 *
 * @param string $estado      Resultado de comprobar_puede_valorar()/crear_valoracion().
 * @param int    $id_concierto Concierto implicado.
 * @return void
 */
function rechazar_si_no_puede(string $estado, int $id_concierto): void
{
    switch ($estado) {
        case 'ok':
            return;
        case 'no_encontrado':
            ir_a_error(404);
        case 'no_finalizado':
            flash('error', 'Todavía no puedes valorar este concierto: solo se pueden valorar conciertos que ya han finalizado.');
            redirigir('/conciertos/detalle.php?id=' . $id_concierto);
        case 'no_inscrito':
            flash('error', 'No puedes valorar este concierto porque no estuviste inscrito en él.');
            redirigir('/conciertos/detalle.php?id=' . $id_concierto);
        case 'duplicada':
            flash('info', 'Ya has valorado este concierto. Puedes modificar o eliminar tu valoración desde «Mis valoraciones».');
            redirigir('/valoraciones/listar.php');
    }
}

// Antes de enseñar el formulario, se comprueba que tiene sentido (GET y POST).
rechazar_si_no_puede(comprobar_puede_valorar($id_usuario, $id_concierto), $id_concierto);

$concierto = obtener_concierto($id_concierto);   // ya sabemos que existe
$errores = [];
$datos = ['puntuacion' => '', 'comentario' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf_o_error();

    $datos = leer_datos_valoracion();
    $errores = validar_valoracion($datos);

    if (empty($errores)) {
        $resultado = crear_valoracion($id_usuario, $id_concierto, (int) $datos['puntuacion'], $datos['comentario']);
        rechazar_si_no_puede($resultado['estado'], $id_concierto);   // p. ej. duplicada por doble envío

        flash('exito', 'Gracias por tu valoración de «' . $concierto['titulo'] . '».');
        redirigir('/valoraciones/listar.php?concierto=' . $id_concierto);
    }
}

$accion = url('/valoraciones/crear.php?concierto=' . $id_concierto);
$texto_boton = 'Publicar valoración';
$url_cancelar = url('/conciertos/detalle.php?id=' . $id_concierto);

$titulo_pagina = 'Valorar concierto';
require __DIR__ . '/../includes/header.php';
?>

<h1>Valorar concierto</h1>
<p class="subtitulo">«<?= e($concierto['titulo']) ?>» · <?= e($concierto['artista']) ?> · <?= e(formatear_fecha($concierto['fecha_hora'])) ?></p>

<?php if (!empty($errores)): ?>
    <div class="aviso aviso-error" role="alert">Revisa los campos marcados: hay errores en el formulario.</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/form_valoracion.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
