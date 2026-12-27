-- =====================================================================
-- SOUNDSTAGE - Script de base de datos
-- Importable directamente desde phpMyAdmin o HeidiSQL (Laragon).
--
-- Contenido:
--   1. Recreación de la base de datos (DROP + CREATE)
--   2. Creación de las 4 tablas con claves, restricciones e índices
--   3. Datos de ejemplo (usuarios, conciertos, inscripciones, valoraciones)
--
-- ATENCIÓN: este script BORRA la base de datos "soundstage" si ya existe.
-- =====================================================================

SET NAMES utf8mb4;

DROP DATABASE IF EXISTS soundstage;

-- utf8mb4 permite guardar cualquier carácter (tildes, ñ, emojis).
-- utf8mb4_unicode_ci hace las búsquedas insensibles a mayúsculas y tildes.
CREATE DATABASE soundstage
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE soundstage;

-- =====================================================================
-- TABLA 1: usuarios
-- Guarda a organizadores y consumidores. El campo "rol" decide qué
-- puede hacer cada uno en la aplicación.
-- =====================================================================
CREATE TABLE usuarios (
    id_usuario      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre          VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL,
    -- Nunca se guarda la contraseña en claro: aquí va el resultado de
    -- password_hash(). Se usa VARCHAR(255) para admitir otros algoritmos.
    password_hash   VARCHAR(255) NOT NULL,
    rol             ENUM('organizador','consumidor') NOT NULL DEFAULT 'consumidor',
    fecha_registro  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_usuario),
    -- UNIQUE evita dos cuentas con el mismo email y, además, crea un
    -- índice que acelera la búsqueda del usuario en el login.
    CONSTRAINT uq_usuarios_email UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- TABLA 2: conciertos
-- Cada concierto pertenece a un organizador (id_organizador).
-- El "estado" (próximo/finalizado) NO se guarda: se calcula comparando
-- fecha_hora con la fecha actual, para que nunca quede desincronizado.
-- =====================================================================
CREATE TABLE conciertos (
    id_concierto    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_organizador  INT UNSIGNED NOT NULL,
    titulo          VARCHAR(150) NOT NULL,
    artista         VARCHAR(100) NOT NULL,
    descripcion     TEXT NULL,
    -- Nombre del archivo de imagen (NO la ruta). Los archivos viven en uploads/conciertos/.
    -- Es opcional (NULL): sin imagen, la web muestra un degradado según el género.
    imagen          VARCHAR(255) NULL,
    genero          ENUM('rock','pop','indie','electronica','hiphop',
                         'jazz','clasica','reggaeton','metal','otros') NOT NULL,
    ciudad          VARCHAR(80) NOT NULL,
    fecha_hora      DATETIME NOT NULL,
    precio          DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    aforo           INT UNSIGNED NOT NULL,
    fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_concierto),

    -- Si se borra un organizador, se borran también sus conciertos.
    CONSTRAINT fk_conciertos_organizador
        FOREIGN KEY (id_organizador) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,

    -- Red de seguridad en la BD (PHP también valida estos rangos).
    CONSTRAINT chk_conciertos_precio CHECK (precio >= 0),
    CONSTRAINT chk_conciertos_aforo  CHECK (aforo > 0),

    -- Índices para las consultas más frecuentes:
    -- (el de id_organizador lo exige la FK y sirve para "mis conciertos")
    INDEX idx_conciertos_organizador (id_organizador),
    INDEX idx_conciertos_fecha       (fecha_hora),
    INDEX idx_conciertos_ciudad      (ciudad),
    INDEX idx_conciertos_genero      (genero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- TABLA 3: inscripciones
-- Relación entre un consumidor y un concierto. Cancelar una inscripción
-- equivale a borrar su fila, lo que libera la plaza automáticamente.
-- Las plazas ocupadas se obtienen con COUNT(*), no se guardan.
-- =====================================================================
CREATE TABLE inscripciones (
    id_inscripcion     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario         INT UNSIGNED NOT NULL,
    id_concierto       INT UNSIGNED NOT NULL,
    fecha_inscripcion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_inscripcion),

    CONSTRAINT fk_inscripciones_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_inscripciones_concierto
        FOREIGN KEY (id_concierto) REFERENCES conciertos (id_concierto)
        ON DELETE CASCADE ON UPDATE CASCADE,

    -- Un usuario solo puede inscribirse UNA vez en cada concierto.
    -- Es la protección definitiva contra duplicados, incluso si dos
    -- peticiones llegan a la vez. También indexa "mis inscripciones".
    CONSTRAINT uq_inscripcion_usuario_concierto UNIQUE (id_usuario, id_concierto),

    -- Para contar inscritos y listar asistentes de un concierto.
    INDEX idx_inscripciones_concierto (id_concierto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- TABLA 4: valoraciones
-- Opinión de un consumidor sobre un concierto finalizado.
-- La media de puntuación se calcula con AVG(), no se almacena.
-- =====================================================================
CREATE TABLE valoraciones (
    id_valoracion       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario          INT UNSIGNED NOT NULL,
    id_concierto        INT UNSIGNED NOT NULL,
    puntuacion          TINYINT UNSIGNED NOT NULL,
    comentario          VARCHAR(1000) NOT NULL,
    fecha_creacion      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- NULL hasta que la valoración se edita por primera vez; después
    -- MySQL la actualiza solo en cada UPDATE.
    fecha_modificacion  DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id_valoracion),

    CONSTRAINT fk_valoraciones_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_valoraciones_concierto
        FOREIGN KEY (id_concierto) REFERENCES conciertos (id_concierto)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT chk_valoraciones_puntuacion CHECK (puntuacion BETWEEN 1 AND 5),

    -- Una sola valoración por usuario y concierto.
    CONSTRAINT uq_valoracion_usuario_concierto UNIQUE (id_usuario, id_concierto),

    -- Para listar valoraciones y calcular medias por concierto.
    INDEX idx_valoraciones_concierto (id_concierto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATOS DE EJEMPLO
-- Todos los usuarios de prueba tienen la contraseña: Soundstage123
-- El hash se generó con password_hash('Soundstage123', PASSWORD_DEFAULT)
-- y se comprobó con password_verify(). Todos comparten el mismo hash
-- (el "salt" va incluido dentro del propio hash, es normal y válido).
-- =====================================================================

-- ---------------------------------------------------------------------
-- Usuarios: ids 1-2 organizadores, ids 3-7 consumidores
-- ---------------------------------------------------------------------
INSERT INTO usuarios (id_usuario, nombre, email, password_hash, rol) VALUES
(1, 'Laura Ortega', 'organizador1@soundstage.test', '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'organizador'),
(2, 'Marc Vidal',   'organizador2@soundstage.test', '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'organizador'),
(3, 'Ana Ruiz',     'ana@soundstage.test',          '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'consumidor'),
(4, 'Pau Serra',    'pau@soundstage.test',          '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'consumidor'),
(5, 'Clara Mora',   'clara@soundstage.test',        '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'consumidor'),
(6, 'David Gil',    'david@soundstage.test',        '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'consumidor'),
(7, 'Sofía Prats',  'sofia@soundstage.test',        '$2y$10$KxIrH19ehLU.eZ9nXoIXx./RvUacrAeSscYnLN5idbY8KJ/6ryiEG', 'consumidor');

-- ---------------------------------------------------------------------
-- Conciertos. Fechas relativas a NOW() para que siempre haya conciertos
-- finalizados (ids 1, 2, 5) y próximos (ids 3, 4, 6, 7, 8).
-- Las imágenes demo_*.jpg están en uploads/conciertos/ (arte propio del proyecto).
-- Artistas ficticios. El concierto 4 tiene aforo 3 para poder probar
-- el caso "aforo completo" (ya tiene 3 inscritos).
-- Todos los id_organizador (1 y 2) existen en usuarios y son organizadores.
-- ---------------------------------------------------------------------
INSERT INTO conciertos (id_concierto, id_organizador, titulo, artista, descripcion, imagen, genero, ciudad, fecha_hora, precio, aforo) VALUES
(1, 1, 'Festival Indie de Otoño',  'Luna Marina',     'Una noche de guitarras suaves y letras íntimas con lo mejor del indie local.',        'demo_indie.jpg', 'indie',       'Barcelona', DATE_SUB(NOW(), INTERVAL 40 DAY), 20.00, 150),
(2, 1, 'Noche de Jazz',            'Quartet Nocturno','Jazz en directo con improvisación y repertorio de clásicos reinterpretados.',          'demo_jazz.jpg', 'jazz',        'Madrid',    DATE_SUB(NOW(), INTERVAL 15 DAY), 25.00,  80),
(3, 1, 'Rock en Directo',          'Hierro Azul',     'Rock potente y sin filtros. Un directo pensado para cantar de principio a fin.',       'demo_rock.jpg', 'rock',        'Barcelona', DATE_ADD(NOW(), INTERVAL 20 DAY), 30.00, 200),
(4, 1, 'Sesión Íntima Electrónica','Pulso Digital',   'Sesión de música electrónica en formato reducido: solo 3 plazas disponibles.',         'demo_electronica.jpg', 'electronica', 'Valencia',  DATE_ADD(NOW(), INTERVAL 10 DAY), 35.00,   3),
(5, 2, 'Pop Arena',                'Estela Roja',     'Gira de estadio con los mayores éxitos de la artista y un espectáculo visual único.',  'demo_pop.jpg', 'pop',         'Sevilla',   DATE_SUB(NOW(), INTERVAL 60 DAY), 45.00, 300),
(6, 2, 'Metal Fest',               'Forja Negra',     'Una jornada completa de metal con riffs contundentes y mucha energía.',                'demo_metal.jpg', 'metal',       'Bilbao',    DATE_ADD(NOW(), INTERVAL 60 DAY), 40.00, 250),
(7, 2, 'Clásica en la Catedral',   'Orquesta Aurora', 'Programa de música clásica con obras de repertorio sinfónico.',                        'demo_clasica.jpg', 'clasica',     'Barcelona', DATE_ADD(NOW(), INTERVAL 30 DAY), 15.00, 120),
(8, 2, 'Reggaeton Night',          'Ritmo Caribe',    'La fiesta más latina del año con los éxitos que no paran de sonar.',                   'demo_reggaeton.jpg', 'reggaeton',   'Valencia',  DATE_ADD(NOW(), INTERVAL 25 DAY), 28.00, 400);

-- ---------------------------------------------------------------------
-- Inscripciones (todas de consumidores, ids 3-7, a conciertos 1-8).
-- En los conciertos finalizados, la inscripción es anterior a la fecha
-- del concierto (coherencia temporal).
-- ---------------------------------------------------------------------
INSERT INTO inscripciones (id_usuario, id_concierto, fecha_inscripcion) VALUES
-- Concierto 1 (finalizado hace 40 días)
(3, 1, DATE_SUB(NOW(), INTERVAL 50 DAY)),
(4, 1, DATE_SUB(NOW(), INTERVAL 49 DAY)),
(5, 1, DATE_SUB(NOW(), INTERVAL 48 DAY)),
-- Concierto 2 (finalizado hace 15 días)
(3, 2, DATE_SUB(NOW(), INTERVAL 25 DAY)),
(6, 2, DATE_SUB(NOW(), INTERVAL 24 DAY)),
-- Concierto 5 (finalizado hace 60 días)
(3, 5, DATE_SUB(NOW(), INTERVAL 70 DAY)),
(4, 5, DATE_SUB(NOW(), INTERVAL 69 DAY)),
(7, 5, DATE_SUB(NOW(), INTERVAL 68 DAY)),
-- Concierto 4 (próximo, aforo 3 -> COMPLETO)
(3, 4, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(5, 4, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(6, 4, DATE_SUB(NOW(), INTERVAL 3 DAY)),
-- Otros conciertos próximos
(4, 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(7, 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 6, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 8, NOW()),
(7, 8, NOW());

-- ---------------------------------------------------------------------
-- Valoraciones (solo de conciertos finalizados y de usuarios inscritos).
-- Quedan sin valorar a propósito: Clara (5) en el concierto 1 y David (6)
-- en el 2, para probar "pendientes de valorar" y la creación de valoraciones.
-- ---------------------------------------------------------------------
INSERT INTO valoraciones (id_usuario, id_concierto, puntuacion, comentario, fecha_creacion) VALUES
(3, 1, 5, 'Una noche preciosa, el sonido y la atmósfera fueron inmejorables. Repetiría sin dudarlo.',   DATE_SUB(NOW(), INTERVAL 38 DAY)),
(4, 1, 4, 'Muy buen concierto, aunque la entrada al recinto fue algo lenta. La música, genial.',         DATE_SUB(NOW(), INTERVAL 37 DAY)),
(3, 2, 4, 'Jazz de gran nivel con músicos muy compenetrados. Se me hizo corto el repertorio.',           DATE_SUB(NOW(), INTERVAL 13 DAY)),
(4, 5, 3, 'Espectáculo visual muy cuidado, pero el sonido en la zona alta no fue el mejor.',             DATE_SUB(NOW(), INTERVAL 58 DAY)),
(7, 5, 5, 'Increíble de principio a fin. La mejor experiencia en directo que he vivido este año.',       DATE_SUB(NOW(), INTERVAL 57 DAY));
