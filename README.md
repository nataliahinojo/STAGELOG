# StageLog · Incremento 1

Registro de incidencias técnicas en eventos en directo.
Proyecto Intermodular · 2º DAW · Natalia Hinojo Garri

PHP 8.1 o superior (PDO), MySQL/MariaDB, Apache (XAMPP), HTML, CSS y JavaScript sin librerías.

## Instalación en XAMPP (Windows)

1. Copia la carpeta `stagelog` en `C:\xampp\htdocs\`.
2. Arranca **Apache** y **MySQL** desde el panel de XAMPP.
3. En `http://localhost/phpmyadmin`, pestaña **Importar**, carga `database/stagelog.sql`.
4. Si tu MySQL tiene contraseña, copia `config/config.example.php` como `config/config.php` y edítalo.
5. Abre una consola en `C:\xampp\htdocs\stagelog` y elige una opción:

   - Datos de prueba inventados (usuarios, equipos, eventos e incidencias):

         C:\xampp\php\php.exe scripts\datos_prueba.php

     Usuarios `admin@demo.test`, `produccion@demo.test` y `tecnica@demo.test`,
     contraseña `stagelog-demo`. Solo para desarrollo en local.

   - Instalación limpia, creando solo el administrador:

         C:\xampp\php\php.exe scripts\crear_admin.php "Tu Nombre" tu@correo.es

6. Entra en `http://localhost/stagelog/public/`.

### Si tu XAMPP usa otros puertos

- Si Apache no está en el puerto 80 (por ejemplo, en el 8080), la dirección pasa a ser
  `http://localhost:8080/stagelog/public/`.
- Si el puerto 3306 de MySQL está ocupado, cambia `port` en `C:\xampp\mysql\bin\my.ini`
  (por ejemplo, a 3307) y pon el mismo valor en `db_puerto` de `config/config.php`.
  En phpMyAdmin hay que indicarlo también en `C:\xampp\phpMyAdmin\config.inc.php`.

## API de dispositivos

Alta de un dispositivo (el token se muestra una sola vez):

    C:\xampp\php\php.exe scripts\crear_dispositivo.php "Terminal 1"

| Método y ruta        | Cuerpo                                                  | Respuesta |
|----------------------|---------------------------------------------------------|-----------|
| `GET api/ping`       | —                                                       | 200       |
| `POST api/lecturas`  | `{"uid":"04A31B2C","leido_en":"2026-12-01T18:30:00+01:00"}` (`leido_en` opcional) | 201 |

Cabecera obligatoria: `Authorization: Bearer <token>`.
Errores: 400, 401, 404, 405, 413, 422 y 500, siempre en JSON.

Para Postman, importa `postman/StageLog.postman_collection.json` y pega el token en la variable `token`.

## Prueba con ESP32 y PN532

1. Instala en Arduino IDE las placas **esp32** y la librería **Adafruit PN532**.
2. Copia `secretos.example.h` como `secretos.h` y pon WiFi, IP del ordenador y token.
3. Pon el PN532 en modo I2C y conéctalo: SDA→IO38, SCL→IO39, 3V3 y GND.
4. Carga el programa y abre el monitor serie a 115200 baudios.
   Si no aparece texto, activa *USB CDC On Boot* en el menú Herramientas.
5. El ordenador y el ESP32 deben estar en la misma red y el cortafuegos de Windows debe permitir Apache.

**Estado:** este programa todavía no se ha compilado ni probado en el hardware.

## Pruebas automáticas

Sobre una base de datos **recién importada** y con los datos de prueba (el script añade registros):

    C:\xampp\php\php.exe tests\prueba_flujo.php http://localhost/stagelog/public

Para empezar de cero, borra la base `stagelog` en phpMyAdmin y vuelve a importarla.

## Estructura

    config/     Configuración
    database/   Script SQL
    esp32/      Programa del lector
    postman/    Colección de pruebas de la API
    public/     Páginas web, API y recursos (lo que abre el navegador)
    scripts/    Utilidades de consola
    src/        Conexión, sesiones, permisos, validación y vistas
    tests/      Prueba del flujo completo

## Limitaciones conocidas de este incremento

- Sin gestión de usuarios ni de dispositivos desde la web (Incremento 2).
- Sin límite de intentos de inicio de sesión.
- En la red local se usa HTTP: el token viaja sin cifrar. No usar fuera de pruebas.
- El terminal no guarda lecturas si falla la WiFi (US-25, entrega final).
