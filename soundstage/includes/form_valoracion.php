<?php
/**
 * includes/form_valoracion.php
 * ---------------------------------------------------------------------
 * Formulario común de CREAR y EDITAR valoración (lo incluyen crear.php y
 * editar.php para no duplicar HTML).
 *
 * Variables que debe definir la página que lo incluye:
 *   array  $datos         puntuacion (string '1'..'5' o '') y comentario.
 *   array  $errores       Errores por campo.
 *   string $accion        URL de destino del POST.
 *   string $texto_boton   Texto del botón de envío.
 *   string $url_cancelar  Enlace del botón "Cancelar".
 *
 * SELECTOR DE ESTRELLAS (solo HTML + CSS, sin JavaScript):
 * son 5 <input type="radio"> reales con su <label> en forma de estrella.
 * Se escriben en orden 5,4,3,2,1 y el CSS (flex-direction: row-reverse)
 * los dibuja de 1 a 5. Así "input:checked ~ label" ilumina la estrella
 * elegida y todas las anteriores. Al ser radios con "required", el
 * navegador impide enviar sin puntuación (validación del lado cliente).
 */
?>
<form method="post" action="<?= e($accion) ?>" class="formulario-ancho">
    <?= campo_csrf() ?>

    <fieldset class="campo selector-estrellas">
        <legend>Puntuación</legend>
        <div class="estrellas-input">
            <?php foreach ([5, 4, 3, 2, 1] as $n): ?>
                <input type="radio" id="puntuacion-<?= $n ?>" name="puntuacion" value="<?= $n ?>"
                       <?= $datos['puntuacion'] === (string) $n ? 'checked' : '' ?> required>
                <label for="puntuacion-<?= $n ?>" title="<?= $n ?> estrella<?= $n === 1 ? '' : 's' ?>">
                    <span class="solo-lector"><?= $n ?> estrella<?= $n === 1 ? '' : 's' ?></span>★
                </label>
            <?php endforeach; ?>
        </div>
        <small>1 = muy mala · 5 = excelente</small>
        <?php mostrar_error_campo($errores, 'puntuacion'); ?>
    </fieldset>

    <div class="campo">
        <label for="comentario">Reseña (opcional)</label>
        <textarea id="comentario" name="comentario" rows="6" maxlength="1000"
                  placeholder="Cuenta cómo fue tu experiencia: sonido, ambiente, organización…"><?= e($datos['comentario']) ?></textarea>
        <small>Opcional. Si la escribes, entre 10 y 1000 caracteres.</small>
        <?php mostrar_error_campo($errores, 'comentario'); ?>
    </div>

    <div class="formulario-botones">
        <button type="submit" class="btn btn-oro"><?= e($texto_boton) ?></button>
        <a class="btn btn-secundario" href="<?= e($url_cancelar) ?>">Cancelar</a>
    </div>
</form>
