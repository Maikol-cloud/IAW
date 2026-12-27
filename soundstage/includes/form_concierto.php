<?php
/**
 * includes/form_concierto.php
 * ---------------------------------------------------------------------
 * Formulario común de CREAR y EDITAR concierto (se incluye desde
 * crear.php y editar.php para no duplicar el HTML).
 *
 * Variables que debe definir la página que lo incluye:
 *   array       $datos          Valores actuales de los campos (texto).
 *   array       $errores        Errores por campo (puede estar vacío).
 *   string      $accion         URL a la que se envía el formulario (POST).
 *   string      $texto_boton    Texto del botón de envío.
 *   string      $url_cancelar   Enlace del botón "Cancelar".
 *   string|null $imagen_actual  (opcional) Nombre de la imagen guardada, en edición.
 *
 * IMAGEN: el formulario usa enctype="multipart/form-data", imprescindible
 * para enviar archivos. El atributo accept solo ayuda al selector de archivos
 * del navegador; la validación REAL (tipo MIME, tamaño, extensión, contenido)
 * la hace el servidor en includes/imagenes.php.
 */
$imagen_actual = $imagen_actual ?? null;
$url_imagen_actual = url_imagen_concierto($imagen_actual);
?>
<form method="post" action="<?= e($accion) ?>" class="formulario-ancho" enctype="multipart/form-data">
    <?= campo_csrf() ?>

    <div class="campo">
        <label for="titulo">Nombre del concierto</label>
        <input type="text" id="titulo" name="titulo" value="<?= e($datos['titulo']) ?>"
               required minlength="3" maxlength="150">
        <?php mostrar_error_campo($errores, 'titulo'); ?>
    </div>

    <div class="campo">
        <label for="artista">Banda o artista</label>
        <input type="text" id="artista" name="artista" value="<?= e($datos['artista']) ?>"
               required minlength="2" maxlength="100">
        <?php mostrar_error_campo($errores, 'artista'); ?>
    </div>

    <div class="campo-doble">
        <div class="campo">
            <label for="genero">Género</label>
            <select id="genero" name="genero" required>
                <option value="">Selecciona…</option>
                <?php foreach (GENEROS as $clave => $nombre): ?>
                    <option value="<?= e($clave) ?>" <?= $datos['genero'] === $clave ? 'selected' : '' ?>><?= e($nombre) ?></option>
                <?php endforeach; ?>
            </select>
            <?php mostrar_error_campo($errores, 'genero'); ?>
        </div>

        <div class="campo">
            <label for="ciudad">Ciudad (ubicación)</label>
            <input type="text" id="ciudad" name="ciudad" value="<?= e($datos['ciudad']) ?>"
                   required minlength="2" maxlength="80">
            <?php mostrar_error_campo($errores, 'ciudad'); ?>
        </div>
    </div>

    <div class="campo">
        <label for="fecha_hora">Fecha y hora</label>
        <input type="datetime-local" id="fecha_hora" name="fecha_hora" value="<?= e($datos['fecha_hora']) ?>"
               required min="<?= e(date('Y-m-d\TH:i')) ?>">
        <?php mostrar_error_campo($errores, 'fecha_hora'); ?>
    </div>

    <div class="campo-doble">
        <div class="campo">
            <label for="precio">Precio (€)</label>
            <input type="number" id="precio" name="precio" value="<?= e($datos['precio']) ?>"
                   required min="0" max="9999.99" step="0.01">
            <small>Escribe 0 si la entrada es gratuita.</small>
            <?php mostrar_error_campo($errores, 'precio'); ?>
        </div>

        <div class="campo">
            <label for="aforo">Aforo (capacidad)</label>
            <input type="number" id="aforo" name="aforo" value="<?= e($datos['aforo']) ?>"
                   required min="1" max="100000" step="1">
            <?php mostrar_error_campo($errores, 'aforo'); ?>
        </div>
    </div>

    <div class="campo">
        <label for="descripcion">Descripción (opcional)</label>
        <textarea id="descripcion" name="descripcion" rows="5" maxlength="2000"><?= e($datos['descripcion']) ?></textarea>
        <?php mostrar_error_campo($errores, 'descripcion'); ?>
    </div>

    <!-- Imagen del concierto (opcional) -->
    <fieldset class="campo campo-imagen">
        <legend><?= icono('imagen', 16) ?> Imagen del concierto (opcional)</legend>

        <?php if ($url_imagen_actual !== null): ?>
            <div class="imagen-actual">
                <img src="<?= e($url_imagen_actual) ?>" alt="Imagen actual del concierto">
                <div>
                    <p class="pequeno texto-suave">Imagen actual. Sube otra para reemplazarla o márcala para quitarla.</p>
                    <label class="casilla">
                        <input type="checkbox" name="eliminar_imagen" value="1">
                        <span>Quitar la imagen actual</span>
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <input type="file" id="imagen" name="imagen" accept="image/jpeg,image/png,image/webp">
        <small>
            JPG, PNG o WebP · máximo 2 MB · mínimo 320×180 px · se recomienda formato horizontal (16:9).
            Si el formulario tiene errores, tendrás que volver a elegir la imagen.
        </small>
        <?php mostrar_error_campo($errores, 'imagen'); ?>
    </fieldset>

    <div class="formulario-botones">
        <button type="submit" class="btn btn-primario"><?= e($texto_boton) ?></button>
        <a class="btn btn-secundario" href="<?= e($url_cancelar) ?>">Cancelar</a>
    </div>
</form>
