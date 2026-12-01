-- Esquema de la base de datos GAIA (MySQL / MariaDB)
CREATE TABLE IF NOT EXISTS negocios (
  id VARCHAR(20) PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  tipo VARCHAR(80) NOT NULL DEFAULT '',
  estado VARCHAR(20) NOT NULL DEFAULT 'activo',
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ajustes (
  clave VARCHAR(40) PRIMARY KEY,
  valor TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios_panel (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nombre VARCHAR(80) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  rol VARCHAR(10) NOT NULL,            -- 'red' (dueño de GAIA) o 'negocio'
  negocio_id VARCHAR(20) NULL,
  intentos INT NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME NULL,
  activo TINYINT NOT NULL DEFAULT 1,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  celular VARCHAR(15) NOT NULL UNIQUE,
  pin_hash VARCHAR(255) NOT NULL,
  codigo_amigo VARCHAR(20) NOT NULL UNIQUE,
  secreto_pase VARCHAR(32) NOT NULL,
  referido_por INT NULL,
  referido_pagado TINYINT NOT NULL DEFAULT 0,
  acepta_datos TINYINT NOT NULL DEFAULT 0,
  avisos TINYINT NOT NULL DEFAULT 1,
  intentos INT NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME NULL,
  pase_id VARCHAR(80) NULL,
  demo TINYINT NOT NULL DEFAULT 0,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_uso DATETIME NULL,
  INDEX (referido_por)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada compra crea un "lote" de puntos con su fecha de vencimiento. Se gastan primero los que vencen antes.
CREATE TABLE IF NOT EXISTS lotes_puntos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  negocio_id VARCHAR(20) NOT NULL,
  inicial INT NOT NULL,
  restante INT NOT NULL,
  vence DATETIME NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (cliente_id, negocio_id, vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monedas (
  cliente_id INT NOT NULL,
  negocio_id VARCHAR(20) NOT NULL,
  saldo INT NOT NULL DEFAULT 0,
  PRIMARY KEY (cliente_id, negocio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimientos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  negocio_id VARCHAR(20) NOT NULL,
  tipo VARCHAR(3) NOT NULL,          -- 'pts' o 'mon'
  motivo VARCHAR(20) NOT NULL,       -- compra, canje, codigo, anulado, manual, referido
  cantidad INT NOT NULL,
  valor_compra INT NULL,
  texto VARCHAR(160) NOT NULL,
  usuario_panel INT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (cliente_id, creado),
  INDEX (negocio_id, creado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS canjes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  codigo CHAR(4) NOT NULL,
  cliente_id INT NOT NULL,
  negocio_id VARCHAR(20) NOT NULL,
  tipo VARCHAR(3) NOT NULL,          -- 'pts' o 'mon'
  cantidad INT NOT NULL,
  descripcion VARCHAR(160) NOT NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'Por entregar',
  detalle TEXT NULL,                 -- de qué lotes salieron los puntos (para devolverlos si se anula)
  usuario_panel INT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atendido DATETIME NULL,
  INDEX (negocio_id, codigo),
  INDEX (cliente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS codigos_promo (
  codigo VARCHAR(30) PRIMARY KEY,
  negocio_id VARCHAR(20) NOT NULL,
  puntos INT NOT NULL,
  usos INT NOT NULL DEFAULT 0,
  maximo INT NOT NULL DEFAULT 1,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS codigos_usados (
  codigo VARCHAR(30) NOT NULL,
  cliente_id INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (codigo, cliente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS premios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id VARCHAR(20) NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  monedas INT NOT NULL,
  imagen VARCHAR(40) NOT NULL DEFAULT '',
  activo TINYINT NOT NULL DEFAULT 1,
  orden INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sesiones (
  token_hash CHAR(64) PRIMARY KEY,
  tipo VARCHAR(10) NOT NULL,         -- 'cliente' o 'panel'
  sujeto_id INT NOT NULL,
  expira DATETIME NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (expira)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos_ip (
  ip VARCHAR(45) NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (ip, creado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pedidos_conectados (
  negocio_id VARCHAR(20) NOT NULL,
  pedido VARCHAR(60) NOT NULL,
  cliente_id INT NOT NULL,
  valor INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (negocio_id, pedido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Puntos de compras hechas con un celular que aún no tiene cuenta GAIA. Se entregan al crear la cuenta.
CREATE TABLE IF NOT EXISTS puntos_pendientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  celular VARCHAR(15) NOT NULL,
  negocio_id VARCHAR(20) NOT NULL,
  pedido VARCHAR(60) NOT NULL,
  valor INT NOT NULL,
  puntos INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  entregado DATETIME NULL,
  INDEX (celular)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
