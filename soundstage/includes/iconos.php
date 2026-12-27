<?php
/**
 * includes/iconos.php
 * ---------------------------------------------------------------------
 * Conjunto de iconos SVG en línea, con un único estilo (trazo fino y
 * extremos redondeados) para que toda la interfaz sea coherente.
 *
 * PROCEDENCIA: los iconos están dibujados a mano para este proyecto, con
 * el mismo estilo de trazo que las colecciones de iconos "outline" más
 * conocidas (p. ej. Feather Icons, licencia MIT). NO se usa ninguna
 * librería ni fuente de iconos externa: cada icono es un fragmento SVG
 * que se imprime directamente en la página. Ventajas: sin peticiones de
 * red, sin dependencias y heredan el color del texto (currentColor).
 */

/**
 * Devuelve el HTML de un icono SVG.
 *
 * El nombre se busca en una lista cerrada; si no existe se devuelve una
 * cadena vacía. Los iconos son SVG decorativos (aria-hidden): el texto que
 * los acompaña es el que leen los lectores de pantalla.
 *
 * @param string $nombre Nombre del icono (p. ej. 'calendario', 'pin').
 * @param int    $tam    Tamaño en píxeles (ancho y alto).
 * @return string Elemento <svg> listo para imprimir (contenido estático y seguro).
 */
function icono(string $nombre, int $tam = 18): string
{
    static $trazos = [
        'musica'     => '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
        'calendario' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'pin'        => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'entrada'    => '<path d="M3 9a2 2 0 0 0 0 6v3a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-3a2 2 0 0 1 0-6V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z"/><path d="M14 5v2M14 11v2M14 17v2"/>',
        'usuario'    => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'usuarios'   => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'estrella'   => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'buscar'     => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
        'mas'        => '<path d="M12 5v14M5 12h14"/>',
        'editar'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'papelera'   => '<path d="M3 6h18"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'ojo'        => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'check'      => '<path d="M20 6L9 17l-5-5"/>',
        'alerta'     => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
        'info'       => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'cerrar'     => '<path d="M18 6L6 18M6 6l12 12"/>',
        'menu'       => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'grafico'    => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
        'dinero'     => '<circle cx="12" cy="12" r="10"/><path d="M16 8.3A4.5 4.5 0 1 0 16 15.7M7 10.5h7M7 13.5h7"/>',
        'reloj'      => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'flecha'     => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'salir'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'casa'       => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'imagen'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
        'filtro'     => '<path d="M22 3H2l8 9.46V19l4 2v-8.54z"/>',
        'subir'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'panel'      => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    ];

    if (!isset($trazos[$nombre])) {
        return '';
    }

    return '<svg class="icono" xmlns="http://www.w3.org/2000/svg" width="' . $tam . '" height="' . $tam
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $trazos[$nombre] . '</svg>';
}
