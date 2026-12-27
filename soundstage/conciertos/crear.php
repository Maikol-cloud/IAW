<?php
/**
 * conciertos/crear.php
 * ---------------------------------------------------------------------
 * CREATE: alta de un concierto, con imagen opcional. Solo organizadores.
 *
 * Flujo (Post/Redirect/Get):
 *   GET  -> formulario vacío.
 *   POST -> CSRF -> validar campos -> validar y guardar la imagen ->
 *           crear el concierto -> aviso -> redirige al detalle.
 *           Si hay errores, vuelve a mostrar el formulario con los datos.
 *
 * El id_organizador NO viene del formulario: se toma de la sesión.
 *
 * ORDEN DE LAS COMPROBACIONES: la imagen solo se procesa cuando el resto de
 * campos es válido, para no guardar archivos de formularios que se van a
 * rechazar. Si la inserción en la BD fallara después de guardar la imagen,
 * el archivo se borra (no quedan archivos huérfanos).
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_conciertos.php';
require_once __DIR__ . '/../includes/imagenes.php';

requerir_rol('organizador');

$errores = [];
$imagen_actual = null;
$datos = [
    'titulo' => '', 'artista' => '', 'descripcion' => '', 'genero' => '',
    'ciudad' => '', 'fecha_hora' => '', 'precio' => '', 'aforo' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_supera_limite_servidor()) {
        // PHP descartó todo el formulario por ser demasiado grande (ver imagenes.php).
        $errores['imagen'] = 'El archivo es demasiado grande para el servidor. Elige una imagen de menos de 2 MB.';
    } else {
        verificar_csrf_o_error();

        $datos = leer_datos_concierto();
        $errores = validar_concierto($datos);
        $nueva_imagen = null;

        // La imagen solo se procesa si el resto del formulario es correcto.
        if (empty($errores)) {
            $subida = procesar_imagen_subida($_FILES['imagen'] ?? null);
            if ($subida['error'] !== null) {
                $errores['imagen'] = $subida['error'];
            } else {
                $nueva_imagen = $subida['nombre'];   // null si no se subió ninguna
            }
        }

        if (empty($errores)) {
            $d = convertir_datos_concierto($datos);
            $d['imagen'] = $nueva_imagen;

            try {
                $id = crear_concierto(usuario_actual()['id_usuario'], $d);
            } catch (Throwable $ex) {
                eliminar_imagen_concierto($nueva_imagen);   // no dejar la imagen huérfana
                throw $ex;
            }

            flash('exito', 'Concierto creado correctamente.');
            redirigir('/conciertos/detalle.php?id=' . $id);
        }
    }
}

$accion = url('/conciertos/crear.php');
$texto_boton = 'Crear concierto';
$url_cancelar = url('/conciertos/listar.php?mios=1');

$titulo_pagina = 'Crear concierto';
require __DIR__ . '/../includes/header.php';
?>

<div class="encabezado-pagina">
    <div>
        <h1>Crear concierto</h1>
        <p class="subtitulo">Rellena los datos del evento. La fecha debe ser futura.</p>
    </div>
</div>

<?php if (!empty($errores)): ?>
    <div class="aviso aviso-error" role="alert">Revisa los campos marcados: hay errores en el formulario.</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/form_concierto.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
