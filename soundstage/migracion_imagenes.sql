-- =====================================================================
-- SOUNDSTAGE - Migración: imágenes de conciertos
--
-- Solo es necesaria si YA tienes la base de datos importada y NO quieres
-- volver a importar database.sql (que borra y recrea todo, perdiendo los
-- datos que hayas creado).
--
-- Cómo usarla: en phpMyAdmin, selecciona la base "soundstage", pestaña SQL,
-- pega este contenido y pulsa Continuar. Ejecútala UNA sola vez
-- (si la repites, MySQL avisará de que la columna ya existe).
-- =====================================================================

USE soundstage;

-- 1) Nueva columna: nombre del archivo de imagen (opcional).
ALTER TABLE conciertos
    ADD COLUMN imagen VARCHAR(255) NULL AFTER descripcion;

-- 2) Asocia las imágenes de ejemplo a los 8 conciertos de ejemplo
--    (los archivos demo_*.jpg vienen en uploads/conciertos/).
UPDATE conciertos SET imagen = 'demo_indie.jpg'       WHERE id_concierto = 1;
UPDATE conciertos SET imagen = 'demo_jazz.jpg'        WHERE id_concierto = 2;
UPDATE conciertos SET imagen = 'demo_rock.jpg'        WHERE id_concierto = 3;
UPDATE conciertos SET imagen = 'demo_electronica.jpg' WHERE id_concierto = 4;
UPDATE conciertos SET imagen = 'demo_pop.jpg'         WHERE id_concierto = 5;
UPDATE conciertos SET imagen = 'demo_metal.jpg'       WHERE id_concierto = 6;
UPDATE conciertos SET imagen = 'demo_clasica.jpg'     WHERE id_concierto = 7;
UPDATE conciertos SET imagen = 'demo_reggaeton.jpg'   WHERE id_concierto = 8;
