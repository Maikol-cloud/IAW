==============================================================================
 SOUNDSTAGE - Sistema de gestión de conciertos
 Proyecto Final Lliure - Institut TIC de Barcelona
==============================================================================

1. DESCRIPCIÓN
------------------------------------------------------------------------------
SOUNDSTAGE es una aplicación web hecha con PHP (sin frameworks), MySQL/MariaDB
(con mysqli y consultas preparadas), HTML5 y CSS3. Permite que los
organizadores publiquen conciertos y consulten sus inscripciones y
estadísticas, y que los consumidores busquen conciertos, se inscriban (con
control de aforo), cancelen su plaza y valoren de 1 a 5 estrellas los
conciertos a los que asistieron. Hay dos roles con permisos distintos y un
panel (dashboard) diferente para cada uno.


2. USUARIOS DE PRUEBA  (los crea database.sql)
------------------------------------------------------------------------------
Contraseña de TODOS los usuarios de prueba:   Soundstage123

  Rol           Nombre         Correo electrónico
  ------------  -------------  ------------------------------
  Organizador   Laura Ortega   organizador1@soundstage.test
  Organizador   Marc Vidal     organizador2@soundstage.test
  Consumidor    Ana Ruiz       ana@soundstage.test
  Consumidor    Pau Serra      pau@soundstage.test
  Consumidor    Clara Mora     clara@soundstage.test
  Consumidor    David Gil      david@soundstage.test
  Consumidor    Sofía Prats    sofia@soundstage.test

El registro público (registro.php) SIEMPRE crea consumidores; nunca permite
elegir el rol de organizador. Para convertir a un usuario en organizador
(solo desde phpMyAdmin):
    UPDATE usuarios SET rol = 'organizador' WHERE email = 'correo@ejemplo.com';
(el usuario debe cerrar sesión y volver a entrar).

Situaciones preparadas en los datos de ejemplo:
  - "Sesión Íntima Electrónica": aforo 3 y 3 inscritos -> AFORO COMPLETO.
  - 3 conciertos ya celebrados y 5 próximos (las fechas son relativas al
    momento de importar la base de datos).
  - Valoraciones pendientes: Clara (Festival Indie de Otoño), David (Noche de
    Jazz) y Ana (Pop Arena) asistieron y aún no han valorado.
  - Ana puede cancelar su inscripción en "Metal Fest" (concierto futuro).


3. FUNCIONALIDADES PRINCIPALES
------------------------------------------------------------------------------
Comunes
  - Registro, login y logout. Contraseñas con password_hash()/password_verify().
  - Sesiones seguras (cookie HttpOnly y SameSite, ID regenerado al entrar).
  - header.php dinámico según el rol; error.php para todos los errores.
  - Catálogo público de conciertos y ficha de detalle (sin necesidad de login).
  - Búsqueda por nombre o banda; filtros por ciudad, género, precio máximo,
    rango de fechas, próximos/finalizados y "solo con plazas"; ordenación por
    nombre, banda o fecha; paginación.
Organizador
  - CRUD completo de conciertos (solo los propios; el servidor comprueba la
    propiedad en cada operación).
  - Lista de inscritos de cada uno de sus conciertos.
  - Un concierto futuro con inscritos NO se puede eliminar (se explica cómo
    resolverlo); uno ya celebrado sí (se borran sus inscripciones y valoraciones).
  - Panel con: conciertos creados, próximos, inscripciones, ocupación, media de
    valoraciones, ingresos estimados y accesos rápidos.
Consumidor
  - Inscribirse y cancelar su inscripción (solo en conciertos futuros).
  - Control de aforo y de duplicados (transacción con bloqueo + restricción UNIQUE).
  - CRUD completo de valoraciones (1-5 estrellas, reseña opcional): solo de
    conciertos finalizados a los que estuvo inscrito, una por concierto.
  - Panel con: próximas inscripciones, historial, conciertos disponibles,
    valoraciones pendientes y accesos rápidos.


4. FUNCIONALIDADES EXTRA
------------------------------------------------------------------------------
  - Subida de imagen del concierto, validada por extensión, tipo MIME real,
    tamaño (2 MB) y dimensiones; se re-codifica con GD y se guarda con nombre
    aleatorio. La carpeta de subidas no permite ejecutar archivos.
  - Estadísticas: del organizador (panel) y por concierto (ocupación, ingresos
    estimados y media de valoraciones).
  - Medias de valoración con estrellas y reparto por puntuación.
  - Filtros combinados y paginación reutilizable.
  - Protección CSRF en todos los formularios, escapado de salidas (XSS),
    cabeceras de seguridad HTTP y restricción de archivos sensibles (.htaccess).
  - Diseño oscuro responsive, iconos SVG propios y menú móvil SIN JavaScript.
  - Detección automática de la ruta base (funciona en cualquier subcarpeta).


5. REQUISITOS DE INSTALACIÓN
------------------------------------------------------------------------------
  - Servidor local con Apache 2.4, PHP y MySQL/MariaDB: XAMPP, WAMP, Laragon...
  - PHP 8.0 o superior (probado con PHP 8.3).
  - Extensiones de PHP activadas: mysqli, mbstring y fileinfo. Recomendada: gd
    (sin ella las imágenes se guardan sin re-codificar). En XAMPP y Laragon ya
    vienen activadas.
  - MySQL 8.0.16+ o MariaDB 10.2.1+ (para que se apliquen las restricciones
    CHECK; en versiones anteriores la aplicación valida igualmente).
  - Apache con AllowOverride All (valor por defecto de XAMPP y Laragon) para
    que funcionen los archivos .htaccess de protección.
  - Navegador moderno.


6. INSTALACIÓN: IMPORTAR LA BASE DE DATOS
------------------------------------------------------------------------------
ATENCIÓN: database.sql BORRA la base de datos "soundstage" si ya existe y la
vuelve a crear con los datos de ejemplo.

  1. Inicia Apache y MySQL (panel de control de XAMPP, o "Iniciar todo" en Laragon).
  2. Abre phpMyAdmin:  http://localhost/phpmyadmin   (usuario root, sin contraseña).
  3. Pulsa "Importar" (sin seleccionar ninguna base de datos).
  4. "Seleccionar archivo": elige database.sql  ->  "Importar".
  5. Debe aparecer "La importación ha finalizado correctamente" y la base de datos
     "soundstage" con 4 tablas: usuarios, conciertos, inscripciones, valoraciones.

(Si ya tenías una versión anterior con datos que quieres conservar, ejecuta en
su lugar migracion_imagenes.sql, que solo añade la columna de imagen.)


7. INSTALACIÓN: EJECUTAR LA APLICACIÓN
------------------------------------------------------------------------------
  1. Copia la carpeta "soundstage" completa a la raíz web:
       XAMPP:    C:\xampp\htdocs\soundstage
       Laragon:  C:\laragon\www\soundstage
       WAMP:     C:\wamp64\www\soundstage
  2. Abre en el navegador:
       XAMPP/WAMP:  http://localhost/soundstage/
       Laragon:     http://soundstage.test/   (o http://localhost/soundstage/)
     La ruta base se detecta sola: NO hay que editar ningún archivo.
  3. Entra con uno de los usuarios de la sección 2.

Si tu MySQL tiene contraseña para root u otro usuario, edita config/config.php
(DB_USUARIO, DB_PASSWORD, DB_NOMBRE, DB_PUERTO).
Si algún día la ruta base no se detecta bien (alias de Apache, enlaces
simbólicos), escribe la ruta a mano en BASE_URL_MANUAL (config/config.php),
por ejemplo '/soundstage'.
Sobre la carpeta uploads/conciertos/: debe poder escribir el servidor web
(en Windows no requiere ajustes). Los .htaccess son archivos ocultos: asegúrate
de copiarlos (config/, includes/, uploads/conciertos/ y la raíz).


8. NOTAS PARA EL EVALUADOR
------------------------------------------------------------------------------
  - config/config.php deja ENTORNO = 'desarrollo' (muestra el detalle técnico de
    los errores en error.php, útil al revisar). Para un despliegue real,
    cámbialo a 'produccion'.
  - Fuera del alcance (no implementado): recuperación de contraseña, bloqueo
    tras intentos fallidos de login, caducidad de sesión por inactividad,
    pasarela de pago (los ingresos son estimados: precio x inscripciones),
    administrador para gestionar roles.
  - Estructura:
      index.php, login.php, registro.php, logout.php, dashboard.php, error.php,
      panel_organizador.php, panel_consumidor.php, database.sql
      config/          configuración, conexión mysqli y autenticación/CSRF
      includes/        funciones, validaciones, modelos SQL, componentes HTML
      conciertos/      listar, detalle, crear, editar, eliminar
      inscripciones/   crear, cancelar, listar
      valoraciones/    crear, listar, editar, eliminar
      assets/css/      hojas de estilo
      uploads/         imágenes de los conciertos
      docs/            informe de auditoría técnica
==============================================================================
