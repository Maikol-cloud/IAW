<?php
/**
 * conciertos/editar.php
 * ---------------------------------------------------------------------
 * UPDATE: modificación de un concierto PROPIO, incluida su imagen.
 * Solo organizadores.
 *
 * Control de propiedad (siempre en el servidor):
 *   - Al cargar la página: obtener_concierto($id, $id_organizador) solo
 *     devuelve el concierto si es del organizador de la sesión.
 *   - Al guardar: actualizar_concierto() vuelve a comprobarlo dentro de
 *     una transacción. Un id manipulado en la URL no sirve de nada.
 *   - Si el concierto no existe o es de otro organizador, la respuesta es
 *     la misma (404), para no revelar qué conciertos existen.
 *
 * Reglas: no se edita un concierto finalizado y el aforo no puede quedar
 * por debajo de los inscritos actuales.
 *
 * IMAGEN. Hay tres casos y la página calcula cuál es el nombre final:
 *   - se sube una imagen nueva   -> se guarda y sustituye a la anterior;
 *   - se marca "Quitar imagen"   -> la columna imagen pasa a NULL;
 *   - no se toca nada            -> se conserva la imagen actual.
 * El archivo antiguo solo se borra del disco DESPUÉS de que la BD confirme
 * el cambio; si la BD rechaza la edición, se borra la imagen nueva recién
 * subida y se conserva la antigua.
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/modelo_conciertos.php';
require_once __DIR__ . '/../includes/imagenes.php';

requerir_rol('organizador');

$id_organizador = usuario_actual()['id_usuario'];

// El id llega por la URL (?id=) tanto en GET como en POST (action del formulario).
$id = leer_id($_GET);
$concierto = $id === null ? null : obtener_concierto($id, $id_organizador);

if ($concierto === null) {
    ir_a_error(404);
}

// Un concierto que ya ha empezado no se modifica.
if (es_finalizado($concierto['fecha_hora'])) {
    flash('error', 'Este concierto ya ha finalizado y no se puede modificar.');
    redirigir('/conciertos/detalle.php?id=' . $id);
}

$errores = [];
$imagen_actual = $concierto['imagen'];   // la usa form_concierto.php para mostrarla

// Valores iniciales del formulario: los guardados en la BD.
$datos = [
    'titulo'      => $concierto['titulo'],
    'artista'     => $concierto['artista'],
    'descripcion' => (string) $concierto['descripcion'],
    'genero'      => $concierto['genero'],
    'ciudad'      => $concierto['ciudad'],
    'fecha_hora'  => date('Y-m-d\TH:i', strtotime($concierto['fecha_hora'])),
    'precio'      => (string) $concierto['precio'],
    'aforo'       => (string) $concierto['aforo'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_supera_limite_servidor()) {
        $errores['imagen'] = 'El archivo es demasiado grande para el servidor. Elige una imagen de menos de 2 MB.';
    } else {
        verificar_csrf_o_error();

        $datos = leer_datos_concierto();
        $errores = validar_concierto($datos);
        $nueva_imagen = null;

        // La imagen nueva solo se procesa si el resto del formulario es correcto.
        if (empty($errores)) {
            $subida = procesar_imagen_subida($_FILES['imagen'] ?? null);
            if ($subida['error'] !== null) {
                $errores['imagen'] = $subida['error'];
            } else {
                $nueva_imagen = $subida['nombre'];
            }
        }

        if (empty($errores)) {
            // Nombre de imagen que debe quedar guardado en la BD.
            $quitar = ($_POST['eliminar_imagen'] ?? '') === '1';
            if ($nueva_imagen !== null) {
                $imagen_final = $nueva_imagen;
            } elseif ($quitar) {
                $imagen_final = null;
            } else {
                $imagen_final = $concierto['imagen'];
            }

            $d = convertir_datos_concierto($datos);
            $d['imagen'] = $imagen_final;

            try {
                $resultado = actualizar_concierto($id, $id_organizador, $d);
            } catch (Throwable $ex) {
                eliminar_imagen_concierto($nueva_imagen);
                throw $ex;
            }

            if ($resultado['estado'] === 'ok') {
                // La BD ya confirmó el cambio: ahora sí se puede borrar la imagen anterior.
                if ($imagen_final !== $concierto['imagen']) {
                    eliminar_imagen_concierto($concierto['imagen']);
                }
                flash('exito', 'Concierto actualizado correctamente.');
                redirigir('/conciertos/detalle.php?id=' . $id);
            }

            // Cualquier otro resultado: la edición NO se guardó, así que la imagen nueva sobra.
            eliminar_imagen_concierto($nueva_imagen);

            switch ($resultado['estado']) {
                case 'no_encontrado':
                    ir_a_error(404);

                case 'finalizado':
                    flash('error', 'Este concierto ya ha finalizado y no se puede modificar.');
                    redirigir('/conciertos/detalle.php?id=' . $id);

                case 'aforo_menor_inscritos':
                    $errores['aforo'] = 'El aforo no puede ser inferior a los ' . $resultado['inscritos']
                        . ' inscritos actuales. Indica ' . $resultado['inscritos'] . ' o más.';
                    break;
            }
        }
    }
}

$accion = url('/conciertos/editar.php?id=' . $id);
$texto_boton = 'Guardar cambios';
$url_cancelar = url('/conciertos/detalle.php?id=' . $id);

$titulo_pagina = 'Editar concierto';
require __DIR__ . '/../includes/header.php';
?>

<div class="encabezado-pagina">
    <div>
        <h1>Editar concierto</h1>
        <p class="subtitulo">
            Inscritos actuales: <strong><?= (int) $concierto['inscritos'] ?></strong>.
            El aforo no puede ser menor que esa cifra.
        </p>
    </div>
</div>

<?php if (!empty($errores)): ?>
    <div class="aviso aviso-error" role="alert">Revisa los campos marcados: hay errores en el formulario.</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/form_concierto.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
