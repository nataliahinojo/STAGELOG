-- =====================================================================
-- StageLog · Esquema de base de datos · Incremento 1
-- Motor: MySQL / MariaDB (InnoDB, utf8mb4)
-- Criterios de diseño:
--   * Nada se borra: se usan indicadores (activo, anulada) y claves
--     foráneas con ON DELETE RESTRICT, para que el registro sea auditable.
--   * Catálogos (tipos_equipo, tipos_fallo) en tablas aparte (3FN).
--   * Cada incidencia guarda quién, con qué dispositivo y tarjeta, por
--     qué método y dos horas: la del suceso y la de recepción.
-- =====================================================================

-- El archivo está en UTF-8: así las tildes se importan bien también desde consola.
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS stagelog
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stagelog;

-- ---------------------------------------------------------------------
-- Usuarios y roles
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre        VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,            -- password_hash() de PHP
  rol           ENUM('administrador','produccion','tecnico')
                NOT NULL DEFAULT 'tecnico',
  activo        TINYINT(1) NOT NULL DEFAULT 1,    -- baja lógica
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Catálogos
-- ---------------------------------------------------------------------
CREATE TABLE tipos_equipo (
  id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(60) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tipos_equipo_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE tipos_fallo (
  id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(60) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tipos_fallo_nombre (nombre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Equipos (no es un inventario completo: solo lo necesario para
-- identificar el equipo y llevar su historial)
-- ---------------------------------------------------------------------
CREATE TABLE equipos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre         VARCHAR(100) NOT NULL,
  tipo_equipo_id INT UNSIGNED NOT NULL,
  nfc_uid        VARCHAR(20) NULL,                -- UID de la etiqueta, en hexadecimal
  estado         ENUM('operativo','en_revision','baja')
                 NOT NULL DEFAULT 'operativo',
  notas          TEXT NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipos_nfc_uid (nfc_uid),        -- varios NULL permitidos
  KEY ix_equipos_tipo (tipo_equipo_id),
  CONSTRAINT fk_equipos_tipo FOREIGN KEY (tipo_equipo_id)
    REFERENCES tipos_equipo (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Eventos
-- ---------------------------------------------------------------------
CREATE TABLE eventos (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre        VARCHAR(150) NOT NULL,
  recinto       VARCHAR(150) NOT NULL,
  fecha         DATE NOT NULL,
  estado        ENUM('planificado','en_curso','cerrado')
                NOT NULL DEFAULT 'planificado',
  email_informe VARCHAR(150) NULL,                -- destinatario del informe
  creado_por    INT UNSIGNED NOT NULL,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cerrado_en    DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_eventos_fecha (fecha),
  KEY ix_eventos_estado (estado),
  CONSTRAINT fk_eventos_creador FOREIGN KEY (creado_por)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Dispositivos (terminales ESP32). Solo se guarda el hash del token.
-- ---------------------------------------------------------------------
CREATE TABLE dispositivos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre          VARCHAR(80) NOT NULL,
  tipo            ENUM('terminal','otro') NOT NULL DEFAULT 'terminal',
  token_hash      CHAR(64) NOT NULL,              -- SHA-256 en hexadecimal
  activo          TINYINT(1) NOT NULL DEFAULT 1,  -- revocable
  ultima_conexion DATETIME NULL,
  creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dispositivos_token (token_hash)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Incidencias: la tabla central del proyecto
-- ---------------------------------------------------------------------
CREATE TABLE incidencias (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  evento_id             INT UNSIGNED NOT NULL,
  equipo_id             INT UNSIGNED NULL,        -- NULL = equipo por aclarar
  tipo_fallo_id         INT UNSIGNED NOT NULL,
  gravedad              ENUM('baja','media','alta','critica')
                        NOT NULL DEFAULT 'media',
  descripcion           TEXT NULL,

  -- Auditoría: quién, con qué y cómo se identificó
  usuario_id            INT UNSIGNED NOT NULL,
  dispositivo_id        INT UNSIGNED NULL,        -- NULL si se registra desde la web
  tarjeta_uid           VARCHAR(20) NULL,         -- UID tal como se leyó
  metodo_identificacion ENUM('sesion_web','codigo_enlace','nfc')
                        NOT NULL DEFAULT 'sesion_web',
  origen                ENUM('manual','esp32','movil_nfc','qr','lista','voz','talkback')
                        NOT NULL DEFAULT 'manual',
  ocurrido_en           DATETIME NOT NULL,        -- hora del suceso
  recibido_en           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- hora del servidor

  -- Seguimiento
  afecto_show           TINYINT(1) NULL,
  resuelta              TINYINT(1) NOT NULL DEFAULT 0,
  solucion              TEXT NULL,
  duracion_min          SMALLINT UNSIGNED NULL,

  -- Anulación lógica: nunca se borra
  anulada               TINYINT(1) NOT NULL DEFAULT 0,
  anulada_por           INT UNSIGNED NULL,
  anulada_en            DATETIME NULL,
  motivo_anulacion      VARCHAR(255) NULL,

  PRIMARY KEY (id),
  KEY ix_inc_evento_hora (evento_id, ocurrido_en),
  KEY ix_inc_equipo (equipo_id),
  KEY ix_inc_usuario (usuario_id),
  CONSTRAINT fk_inc_evento FOREIGN KEY (evento_id)
    REFERENCES eventos (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inc_equipo FOREIGN KEY (equipo_id)
    REFERENCES equipos (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inc_tipo_fallo FOREIGN KEY (tipo_fallo_id)
    REFERENCES tipos_fallo (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inc_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inc_dispositivo FOREIGN KEY (dispositivo_id)
    REFERENCES dispositivos (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inc_anulada_por FOREIGN KEY (anulada_por)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Lecturas NFC recibidas de los dispositivos (prueba ESP32 → API).
-- Se guarda el UID tal como llega, aunque no corresponda a ningún equipo.
-- ---------------------------------------------------------------------
CREATE TABLE lecturas_nfc (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dispositivo_id INT UNSIGNED NOT NULL,
  uid            VARCHAR(20) NOT NULL,
  equipo_id      INT UNSIGNED NULL,               -- NULL = UID desconocido
  leido_en       DATETIME NOT NULL,               -- hora del dispositivo
  recibido_en    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_lecturas_uid (uid),
  KEY ix_lecturas_dispositivo (dispositivo_id, recibido_en),
  CONSTRAINT fk_lecturas_dispositivo FOREIGN KEY (dispositivo_id)
    REFERENCES dispositivos (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_lecturas_equipo FOREIGN KEY (equipo_id)
    REFERENCES equipos (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Datos iniciales de los catálogos
-- ---------------------------------------------------------------------
INSERT INTO tipos_equipo (nombre) VALUES
  ('Micrófono'), ('Caja de inyección (DI)'), ('Stagebox'),
  ('Monitor de escenario'), ('Altavoz PA'), ('Mesa de mezclas'),
  ('Procesador / rack'), ('Cableado'), ('Otro');

INSERT INTO tipos_fallo (nombre) VALUES
  ('Sin señal'), ('Ruido'), ('Zumbido'), ('Distorsión'),
  ('Realimentación'), ('Desconexión'), ('Rotura'), ('Otro');
