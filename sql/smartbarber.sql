-- ============================================================
-- SMART-BARBER — Esquema de la base de datos (MySQL / XAMPP)
-- ------------------------------------------------------------
-- Este archivo documenta el esquema para el informe y phpMyAdmin.
-- Contiene SOLO las tablas, sin datos.
--
-- Para instalar con datos de demostración usá el instalador:
--     http://localhost/<carpeta-del-proyecto>/api/instalar.php
-- (las contraseñas demo se cifran con bcrypt al instalarse).
--
-- Ver MANUAL.md en la raíz del proyecto para la guía completa.
-- ============================================================

CREATE DATABASE IF NOT EXISTS smartbarber
  CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
USE smartbarber;

-- Usuarios: clientes y administradores
CREATE TABLE IF NOT EXISTS usuarios (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  nombre        VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL UNIQUE,
  telefono      VARCHAR(30)  NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,            -- bcrypt (password_hash de PHP)
  rol           ENUM('cliente','admin') NOT NULL DEFAULT 'cliente'
) ENGINE=InnoDB;

-- Catálogo de servicios
CREATE TABLE IF NOT EXISTS servicios (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  nombre      VARCHAR(120) NOT NULL,
  descripcion VARCHAR(255) NOT NULL DEFAULT '',
  precio      INT NOT NULL,                        -- colones
  duracion    INT NOT NULL,                        -- minutos
  activo      TINYINT(1) NOT NULL DEFAULT 1,
  -- Grupos de compatibilidad (JSON). Dos servicios que comparten
  -- un grupo NO pueden combinarse en la misma cita.
  -- Ej: "Corte niño" ["cabello"] y "Corte + Barba" ["cabello","barba"]
  grupos      VARCHAR(255) NOT NULL DEFAULT '[]'
) ENGINE=InnoDB;

-- Personal (barberos / estilistas)
CREATE TABLE IF NOT EXISTS barberos (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  nombre       VARCHAR(120) NOT NULL,
  especialidad VARCHAR(160) NOT NULL DEFAULT '',
  activo       TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Citas. El espacio ocupado es [hora, hora + SUM(duración de sus
-- servicios)). La validación anti doble-reserva se hace en
-- api/citas.php dentro de una transacción con SELECT ... FOR UPDATE.
CREATE TABLE IF NOT EXISTS citas (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT  NOT NULL,
  barbero_id INT  NOT NULL,
  fecha      DATE NOT NULL,
  hora       TIME NOT NULL,
  estado     ENUM('pendiente','confirmada','completada','cancelada','no-show')
             NOT NULL DEFAULT 'pendiente',
  creada_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_agenda  (barbero_id, fecha, estado),
  INDEX idx_cliente (cliente_id, fecha),
  FOREIGN KEY (cliente_id) REFERENCES usuarios(id),
  FOREIGN KEY (barbero_id) REFERENCES barberos(id)
) ENGINE=InnoDB;

-- Relación N:M — una cita puede incluir varios servicios compatibles
-- (ej: corte + cejas en la misma reserva).
CREATE TABLE IF NOT EXISTS cita_servicios (
  cita_id     INT NOT NULL,
  servicio_id INT NOT NULL,
  orden       INT NOT NULL DEFAULT 0,
  PRIMARY KEY (cita_id, servicio_id),
  FOREIGN KEY (cita_id)     REFERENCES citas(id) ON DELETE CASCADE,
  FOREIGN KEY (servicio_id) REFERENCES servicios(id)
) ENGINE=InnoDB;

-- Configuración del negocio (clave/valor)
--   apertura '10:00' · cierre '20:00' · intervalo '30'
--   dias_laborales '[1,2,3,4,5,6]' (0=domingo) · bloqueos '["2026-12-25"]'
CREATE TABLE IF NOT EXISTS configuracion (
  clave VARCHAR(60) PRIMARY KEY,
  valor TEXT NOT NULL
) ENGINE=InnoDB;
