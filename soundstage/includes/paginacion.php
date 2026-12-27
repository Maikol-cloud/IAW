<?php
/**
 * includes/paginacion.php
 * ---------------------------------------------------------------------
 * Componente reutilizable de paginación (« Anterior 1 2 3 … Siguiente »).
 * Se usa con las clases CSS .paginacion definidas en conciertos.css.
 */

require_once __DIR__ . '/funciones.php';

/**
 * Imprime la barra de paginación.
 *
 * Muestra siempre la primera y la última página y una ventana de +/- 2
 * alrededor de la actual; los huecos se marcan con "…".
 * No imprime nada si solo hay una página.
 *
 * @param int      $actual   Página actual (>= 1).
 * @param int      $ultima   Última página (>= 1).
 * @param callable $url_de   Función que recibe un nº de página y devuelve su URL
 *                           completa (así cada listado decide cómo conserva sus filtros).
 * @return void
 */
function render_paginacion(int $actual, int $ultima, callable $url_de): void
{
    if ($ultima <= 1) {
        return;
    }

    $paginas = array_unique(array_merge([1, $ultima], range(max(1, $actual - 2), min($ultima, $actual + 2))));
    sort($paginas);
    ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($actual > 1): ?><a href="<?= e($url_de($actual - 1)) ?>">« Anterior</a><?php endif; ?>

        <?php $previa = 0; foreach ($paginas as $p): ?>
            <?php if ($p - $previa > 1): ?><span class="puntos">…</span><?php endif; ?>
            <?php if ($p === $actual): ?>
                <span class="pagina-actual" aria-current="page"><?= $p ?></span>
            <?php else: ?>
                <a href="<?= e($url_de($p)) ?>"><?= $p ?></a>
            <?php endif; ?>
            <?php $previa = $p; ?>
        <?php endforeach; ?>

        <?php if ($actual < $ultima): ?><a href="<?= e($url_de($actual + 1)) ?>">Siguiente »</a><?php endif; ?>
    </nav>
    <?php
}
