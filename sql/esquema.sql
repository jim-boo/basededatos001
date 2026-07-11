-- ============================================================
--  Casa Domótica × Tuya Cloud — Esquema MySQL/MariaDB
--  Compatible con MySQL 5.6+/MariaDB 10.x (InfinityFree)
--  Charset utf8mb4 para nombres con emojis/acentos.
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- Zonificación: plantas del hogar
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plantas (
  id      INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  nombre  VARCHAR(60)      NOT NULL,
  orden   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Habitaciones vinculadas a una planta
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS habitaciones (
  id        INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  planta_id INT UNSIGNED     NOT NULL,
  nombre    VARCHAR(60)      NOT NULL,
  orden     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_hab_planta (planta_id),
  CONSTRAINT fk_habitacion_planta
    FOREIGN KEY (planta_id) REFERENCES plantas (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Dispositivos Tuya. `id` interno para FKs; `id_tuya` externo.
-- `ultimo_estado_local`: JSON {"code": valor, ...} — caché de estados.
-- `dps_mapping`: JSON que traduce funciones de la UI a codes Tuya,
--   ej. {"interruptor":"switch_led","brillo":"bright_value","brillo_max":1000}
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dispositivos (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_tuya             VARCHAR(64)  NOT NULL,
  habitacion_id       INT UNSIGNED NOT NULL,
  nombre              VARCHAR(80)  NOT NULL,
  tipo                ENUM('persiana','luz','enchufe','clima','sensor') NOT NULL,
  icono               VARCHAR(8)   NOT NULL DEFAULT '🔌',
  ultimo_estado_local TEXT         NULL,
  dps_mapping         TEXT         NULL,
  online              TINYINT(1)   NOT NULL DEFAULT 1,
  actualizado_en      DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_disp_tuya (id_tuya),
  KEY idx_disp_habitacion (habitacion_id),
  KEY idx_disp_tipo (tipo),
  CONSTRAINT fk_dispositivo_habitacion
    FOREIGN KEY (habitacion_id) REFERENCES habitaciones (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Automatizaciones (triggers por cambio de estado).
-- Un disparador con varias acciones (B, C, D) = varias filas
-- que comparten dispositivo_origen_id + estado_disparador.
--
-- estado_disparador: JSON {"code":"switch_1","valor":true}
-- condiciones (opcional): JSON
--   {"logica":"AND","reglas":[
--     {"tipo":"dispositivo","dispositivo_id":7,"code":"pir","operador":"==","valor":"pir"},
--     {"tipo":"franja_horaria","desde":"22:00","hasta":"07:00"} ]}
-- accion: JSON de comandos Tuya [{"code":"bright_value","value":500}]
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS automatizaciones (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre                VARCHAR(80)  NOT NULL DEFAULT '',
  dispositivo_origen_id INT UNSIGNED NOT NULL,
  estado_disparador     VARCHAR(255) NOT NULL,
  condiciones           TEXT         NULL,
  dispositivo_destino_id INT UNSIGNED NOT NULL,
  accion                VARCHAR(255) NOT NULL,
  retardo_segundos      INT UNSIGNED NOT NULL DEFAULT 0,
  activa                TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_auto_origen (dispositivo_origen_id, activa),
  KEY idx_auto_destino (dispositivo_destino_id),
  CONSTRAINT fk_auto_origen
    FOREIGN KEY (dispositivo_origen_id) REFERENCES dispositivos (id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_auto_destino
    FOREIGN KEY (dispositivo_destino_id) REFERENCES dispositivos (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Programador horario avanzado.
-- SET vacío o NULL = "todos" (todos los días / semanas / meses).
-- semanas_mes = semana ordinal dentro del mes (1ª..5ª).
-- accion_estado: JSON de comandos Tuya.
-- ultima_ejecucion evita disparos duplicados con crones frecuentes.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS horarios (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dispositivo_id   INT UNSIGNED NOT NULL,
  hora             TIME         NOT NULL,
  dias_semana      SET('L','M','X','J','V','S','D') NULL,
  semanas_mes      SET('1','2','3','4','5') NULL,
  meses            SET('1','2','3','4','5','6','7','8','9','10','11','12') NULL,
  accion_estado    VARCHAR(255) NOT NULL,
  activa           TINYINT(1)   NOT NULL DEFAULT 1,
  ultima_ejecucion DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_horario_activo (activa, hora),
  CONSTRAINT fk_horario_dispositivo
    FOREIGN KEY (dispositivo_id) REFERENCES dispositivos (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Cola de acciones diferidas (retardos de automatizaciones y
-- cualquier comando aplazado). La drena el cron.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cola_acciones (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dispositivo_id INT UNSIGNED NOT NULL,
  comandos       TEXT         NOT NULL,
  ejecutar_en    DATETIME     NOT NULL,
  origen         VARCHAR(40)  NOT NULL DEFAULT 'automatizacion',
  estado         ENUM('pendiente','ejecutada','error') NOT NULL DEFAULT 'pendiente',
  intentos       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  creado_en      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cola_pendientes (estado, ejecutar_en),
  CONSTRAINT fk_cola_dispositivo
    FOREIGN KEY (dispositivo_id) REFERENCES dispositivos (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Ajustes clave/valor: token Tuya cacheado, marcas de tiempo, etc.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ajustes (
  clave VARCHAR(60) NOT NULL,
  valor TEXT        NULL,
  PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  SEMILLA DE DEMOSTRACIÓN (opcional, borra estas líneas en
--  producción y da de alta tus dispositivos reales)
-- ============================================================
INSERT INTO plantas (nombre, orden) VALUES
  ('Planta Baja', 1), ('Planta 1', 2), ('Jardín', 3);

INSERT INTO habitaciones (planta_id, nombre, orden) VALUES
  (1, 'Salón', 1), (1, 'Cocina', 2),
  (2, 'Dormitorio', 1), (2, 'Baño Principal', 2),
  (3, 'Terraza', 1);

INSERT INTO dispositivos (id_tuya, habitacion_id, nombre, tipo, icono, dps_mapping, ultimo_estado_local) VALUES
  ('bfDEMO000000luz001', 1, 'Luz techo salón', 'luz', '💡',
   '{"interruptor":"switch_led","brillo":"bright_value","brillo_max":1000}',
   '{"switch_led":true,"bright_value":800}'),
  ('bfDEMO000000per001', 1, 'Persiana ventanal', 'persiana', '🪟',
   '{"control":"control","posicion":"percent_control"}',
   '{"control":"stop","percent_control":100}'),
  ('bfDEMO000000enc001', 2, 'Enchufe cafetera', 'enchufe', '🔌',
   '{"interruptor":"switch_1"}',
   '{"switch_1":false}'),
  ('bfDEMO000000cli001', 3, 'Termostato dormitorio', 'clima', '🌡️',
   '{"interruptor":"switch","temp_objetivo":"temp_set","temp_actual":"temp_current"}',
   '{"switch":false,"temp_set":21,"temp_current":19}'),
  ('bfDEMO000000sen001', 1, 'Sensor movimiento salón', 'sensor', '📡',
   '{"valores":{"Movimiento":"pir","Batería %":"battery_percentage"}}',
   '{"pir":"none","battery_percentage":92}');

-- Ejemplo: al detectar movimiento (sensor 5) y ser de noche → luz salón al 50 %
INSERT INTO automatizaciones
  (nombre, dispositivo_origen_id, estado_disparador, condiciones,
   dispositivo_destino_id, accion, retardo_segundos) VALUES
  ('Luz nocturna por movimiento', 5, '{"code":"pir","valor":"pir"}',
   '{"logica":"AND","reglas":[{"tipo":"franja_horaria","desde":"22:00","hasta":"07:00"}]}',
   1, '[{"code":"switch_led","value":true},{"code":"bright_value","value":500}]', 0);

-- Ejemplo: subir la persiana del salón a las 08:30 de lunes a viernes
INSERT INTO horarios (dispositivo_id, hora, dias_semana, meses, accion_estado) VALUES
  (2, '08:30:00', 'L,M,X,J,V', NULL, '[{"code":"percent_control","value":100}]');
