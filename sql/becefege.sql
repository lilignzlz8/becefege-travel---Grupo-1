-- =========================================================
--  Becefegé Travel · Base de datos (proyecto académico)
--  MySQL / MariaDB · utf8mb4
--  Importar: mysql -u root < sql/becefege.sql  (o desde phpMyAdmin)
-- =========================================================
SET NAMES utf8mb4;
SET time_zone = '-05:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS becefege CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE becefege;

DROP TABLE IF EXISTS compra_eventos, solicitudes_cancelacion, asistencias, horarios, turnos, compra_detalle, compras, paquete_fotos, paquetes, categorias, tipos_servicio, mensajes_contacto, usuarios, areas;

-- Tipos de servicio: permite vender en el futuro hoteles, transporte, seguros, etc.
CREATE TABLE tipos_servicio (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  slug VARCHAR(90) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categorias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tipo_servicio_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  slug VARCHAR(90) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NULL,
  orden SMALLINT NOT NULL DEFAULT 0,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cat_tipo FOREIGN KEY (tipo_servicio_id) REFERENCES tipos_servicio(id) ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE paquetes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categoria_id INT UNSIGNED NOT NULL,
  tipo_servicio_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  destino VARCHAR(120) NOT NULL,
  resumen VARCHAR(255) NOT NULL,
  descripcion TEXT NOT NULL,
  itinerario TEXT NULL COMMENT 'Un día por línea: Título|Detalle',
  incluye TEXT NULL COMMENT 'Un elemento por línea',
  no_incluye TEXT NULL COMMENT 'Un elemento por línea',
  dias TINYINT UNSIGNED NOT NULL,
  noches TINYINT UNSIGNED NOT NULL,
  precio DECIMAL(10,2) NOT NULL,
  imagen VARCHAR(255) NULL,
  imagen_alt VARCHAR(200) NULL,
  etiqueta VARCHAR(30) NULL,
  destacado TINYINT(1) NOT NULL DEFAULT 0,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_paq_visible (visible, categoria_id),
  CONSTRAINT fk_paq_cat FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON UPDATE CASCADE,
  CONSTRAINT fk_paq_tipo FOREIGN KEY (tipo_servicio_id) REFERENCES tipos_servicio(id) ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE paquete_fotos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paquete_id INT UNSIGNED NOT NULL,
  archivo VARCHAR(255) NOT NULL,
  alt VARCHAR(200) NOT NULL,
  orden SMALLINT NOT NULL DEFAULT 0,
  CONSTRAINT fk_foto_paq FOREIGN KEY (paquete_id) REFERENCES paquetes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Áreas de la empresa (Ventas, Atención al cliente...). Se pueden crear nuevas desde el panel.
CREATE TABLE areas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Clientes y empleados en una sola tabla, diferenciados por rol
CREATE TABLE usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(60) NOT NULL,
  apellido VARCHAR(60) NOT NULL,
  cedula VARCHAR(13) NULL,
  telefono VARCHAR(20) NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('cliente','administrador','vendedor','soporte') NOT NULL DEFAULT 'cliente',
  direccion VARCHAR(200) NULL,
  ciudad VARCHAR(80) NULL,
  fecha_nacimiento DATE NULL,
  area_id INT UNSIGNED NULL COMMENT 'Solo empleados',
  cargo VARCHAR(80) NULL COMMENT 'Solo empleados',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  ultimo_acceso DATETIME NULL,
  KEY idx_usr_rol (rol, creado_en),
  CONSTRAINT fk_usr_area FOREIGN KEY (area_id) REFERENCES areas(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Tipos de turno de trabajo
CREATE TABLE turnos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(40) NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Horario semanal de cada empleado (1 = lunes ... 7 = domingo)
CREATE TABLE horarios (
  usuario_id INT UNSIGNED NOT NULL,
  dia_semana TINYINT UNSIGNED NOT NULL,
  turno_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (usuario_id, dia_semana),
  CONSTRAINT fk_hor_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_hor_turno FOREIGN KEY (turno_id) REFERENCES turnos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Registro diario de asistencia
CREATE TABLE asistencias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  turno_id INT UNSIGNED NULL,
  estado ENUM('presente','tarde','ausente','permiso','vacaciones','libre') NOT NULL,
  hora_entrada TIME NULL,
  hora_salida TIME NULL,
  observacion VARCHAR(255) NULL,
  registrado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_asis (usuario_id, fecha),
  KEY idx_asis_fecha (fecha),
  CONSTRAINT fk_asis_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_asis_turno FOREIGN KEY (turno_id) REFERENCES turnos(id) ON DELETE SET NULL,
  CONSTRAINT fk_asis_reg FOREIGN KEY (registrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Solo se guarda la marca y los últimos 4 dígitos de la tarjeta (nunca el número ni el CVV)
CREATE TABLE compras (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(20) NULL UNIQUE,
  usuario_id INT UNSIGNED NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  iva DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  metodo_pago ENUM('tarjeta','transferencia','deposito') NOT NULL,
  tarjeta_marca VARCHAR(20) NULL,
  tarjeta_ultimos4 CHAR(4) NULL,
  banco VARCHAR(60) NULL,
  referencia_pago VARCHAR(30) NULL,
  estado ENUM('pendiente','pagada','anulada') NOT NULL DEFAULT 'pendiente',
  pasajero_nombre VARCHAR(120) NOT NULL,
  pasajero_documento VARCHAR(20) NOT NULL,
  pasajero_email VARCHAR(150) NOT NULL,
  pasajero_telefono VARCHAR(20) NOT NULL,
  fecha_viaje DATE NOT NULL,
  notas VARCHAR(500) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_compra_fecha (creado_en),
  CONSTRAINT fk_compra_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE compra_detalle (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compra_id INT UNSIGNED NOT NULL,
  paquete_id INT UNSIGNED NULL,
  descripcion VARCHAR(200) NOT NULL,
  cantidad SMALLINT UNSIGNED NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_det_compra FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
  CONSTRAINT fk_det_paq FOREIGN KEY (paquete_id) REFERENCES paquetes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE mensajes_contacto (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL,
  telefono VARCHAR(20) NULL,
  asunto VARCHAR(60) NOT NULL,
  mensaje TEXT NOT NULL,
  leido TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_msg_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Solicitudes de cancelación (desde la web o registradas por el personal cuando el cliente llama o escribe)
CREATE TABLE solicitudes_cancelacion (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compra_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL COMMENT 'Cliente dueño de la compra',
  canal ENUM('web','whatsapp','telefono','correo','presencial') NOT NULL DEFAULT 'web',
  motivo VARCHAR(80) NOT NULL,
  detalle TEXT NULL,
  porcentaje_reembolso TINYINT UNSIGNED NOT NULL DEFAULT 0,
  monto_reembolso DECIMAL(10,2) NOT NULL DEFAULT 0,
  estado ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
  respuesta VARCHAR(500) NULL,
  registrado_por INT UNSIGNED NULL,
  resuelto_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  KEY idx_sol_estado (estado, creado_en),
  CONSTRAINT fk_sol_compra FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
  CONSTRAINT fk_sol_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_sol_reg FOREIGN KEY (registrado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_sol_res FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Historial de cada compra (auditoría)
CREATE TABLE compra_eventos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compra_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  accion VARCHAR(40) NOT NULL,
  detalle VARCHAR(500) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ev_compra (compra_id, creado_en),
  CONSTRAINT fk_ev_compra FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
  CONSTRAINT fk_ev_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
-- ---------- Tipos de servicio ----------
INSERT INTO tipos_servicio (id, nombre, slug, descripcion, activo) VALUES
(1, 'Paquetes turísticos', 'paquetes-turisticos', 'Viajes armados con hotel, traslados y tours.', 1),
(2, 'Hoteles', 'hoteles', 'Reservas de alojamiento sin paquete (próximamente).', 0),
(3, 'Transporte', 'transporte', 'Vuelos, buses y traslados (próximamente).', 0),
(4, 'Seguros de viaje', 'seguros-de-viaje', 'Asistencia médica y de equipaje (próximamente).', 0);

-- ---------- Categorías ----------
INSERT INTO categorias (id, tipo_servicio_id, nombre, slug, descripcion, orden, activo) VALUES
(1, 1, 'Islas y Playas', 'islas-y-playas', 'Galápagos y la costa del Pacífico ecuatoriano: sol, mar, surf y vida silvestre.', 1, 1),
(2, 1, 'Aventura y Naturaleza', 'aventura-y-naturaleza', 'Volcanes, selva amazónica, cascadas y bosques nublados para viajeros activos.', 2, 1),
(3, 1, 'Cultura y Ciudades', 'cultura-y-ciudades', 'Centros históricos, mercados andinos, gastronomía y patrimonio del Ecuador.', 3, 1),
(4, 1, 'Caribe Todo Incluido', 'caribe-todo-incluido', 'Resorts frente al mar Caribe con comidas, bebidas y actividades incluidas.', 4, 1),
(5, 1, 'Sudamérica', 'sudamerica', 'Machu Picchu, Río, Buenos Aires y más capitales del continente.', 5, 1),
(6, 1, 'Grandes Destinos', 'grandes-destinos', 'Estados Unidos y Europa: ciudades icónicas con todo organizado.', 6, 1);

-- ---------- Paquetes (31) ----------
INSERT INTO paquetes (id, categoria_id, tipo_servicio_id, nombre, slug, destino, resumen, descripcion, itinerario, incluye, no_incluye, dias, noches, precio, imagen, imagen_alt, etiqueta, destacado, visible, creado_en) VALUES
(1, 1, 1, 'Galápagos Esencial', 'galapagos-esencial', 'Santa Cruz y San Cristóbal, Galápagos', 'Santa Cruz y San Cristóbal: lobos marinos, tortugas gigantes y snorkel en aguas cristalinas.', 'Recorre las dos islas más visitadas del archipiélago con un ritmo cómodo y guías naturalistas. Caminarás entre tortugas gigantes en la parte alta de Santa Cruz, verás lobos marinos durmiendo en el muelle de San Cristóbal y harás snorkel con peces tropicales y tortugas marinas.\n\nEs el paquete ideal para conocer Galápagos por primera vez: vuelos coordinados, hoteles frente al mar y excursiones en lancha con todo el equipo incluido.', 'Llegada a Santa Cruz|Vuelo a Baltra, cruce del canal de Itabaca y visita a la reserva El Chato con tortugas gigantes en libertad.\nBahía Tortuga y Las Grietas|Caminata a una de las playas más bonitas del archipiélago y baño entre paredes de roca volcánica.\nNavegación a San Cristóbal|Lancha rápida a San Cristóbal, tarde en playa Mann y encuentro con los lobos marinos del malecón.\nKicker Rock|Excursión en lancha con snorkel junto al islote León Dormido, hogar de tiburones de arrecife y tortugas.\nRegreso a Guayaquil|Mañana libre en el Centro de Interpretación y vuelo de regreso.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje\nBoleto aéreo Guayaquil, Baltra, San Cristóbal, Guayaquil\nLancha rápida entre islas\nEquipo de snorkel', 'Tasa de ingreso al Parque Nacional Galápagos ($200)\nTarjeta de control de tránsito ($20)\nPropinas\nBebidas alcohólicas\nGastos personales', 5, 4, 1250, 'assets/img/paquetes/galapagos-esencial.jpg', 'Paisaje de Santa Cruz y San Cristóbal, Galápagos', 'Más vendido', 1, 1, '2026-06-01 00:00:00'),
(2, 1, 1, 'Galápagos Aventura Isabela', 'galapagos-aventura-isabela', 'Santa Cruz e Isabela, Galápagos', 'Volcán Sierra Negra, túneles de lava y snorkel con pingüinos en la isla más salvaje de Galápagos.', 'Una semana para descubrir el lado más silvestre de Galápagos. Isabela, la isla más grande, combina volcanes activos, lagunas con flamencos y playas casi vacías. Desde Santa Cruz navegarás hacia el oeste para caminar sobre lava, hacer snorkel con pingüinos y ver iguanas marinas en su hábitat.\n\nPensado para viajeros con buena condición física que buscan algo más que la ruta clásica.', 'Llegada a Santa Cruz|Traslado desde Baltra y visita a la Estación Científica Charles Darwin.\nNavegación a Isabela|Lancha rápida a Puerto Villamil y tarde en la laguna de flamencos.\nVolcán Sierra Negra|Caminata por la segunda caldera más grande del mundo y los campos de lava del volcán Chico.\nLos Túneles|Snorkel entre arcos de lava con tortugas, rayas y caballitos de mar.\nTintoreras y Muro de las Lágrimas|Kayak en la bahía con pingüinos y visita histórica en bicicleta.\nRegreso a Santa Cruz|Navegación de vuelta, tarde libre en Puerto Ayora y cena de despedida.\nVuelo a Guayaquil|Traslado al aeropuerto de Baltra y regreso.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje\nBoleto aéreo Guayaquil, Baltra, Guayaquil\nLanchas rápidas Santa Cruz e Isabela\nEquipo de snorkel y kayak', 'Tasa de ingreso al Parque Nacional Galápagos ($200)\nTarjeta de control de tránsito ($20)\nTasa municipal de Isabela ($10)\nPropinas\nBebidas alcohólicas\nGastos personales', 7, 6, 1890, 'assets/img/paquetes/galapagos-aventura-isabela.jpg', 'Paisaje de Santa Cruz e Isabela, Galápagos', 'Aventura', 1, 1, '2026-06-01 01:00:00'),
(3, 1, 1, 'Montañita Surf & Sol', 'montanita-surf-sol', 'Montañita, Santa Elena', 'Clases de surf, playa y vida nocturna frente al Pacífico en el pueblo más relajado de la costa.', 'Montañita es sinónimo de olas, artesanías y buena energía. Este paquete incluye transporte desde Guayaquil, hostal a pocos pasos del mar y dos clases de surf con instructores locales, para que te pongas de pie sobre la tabla aunque sea tu primera vez.\n\nLas noches son para la calle de los cocteles, la música en vivo y los atardeceres naranjas en la punta.', 'Viaje a la ruta del sol|Salida desde Guayaquil, llegada a Montañita y primera clase de surf al atardecer.\nOlas y Olón|Segunda clase de surf por la mañana y visita a la playa de Olón y su santuario en la colina.\nRegreso|Mañana libre para compras de artesanías y regreso a Guayaquil.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje\nDos clases de surf con tabla y licra', 'Cenas\nPropinas\nBebidas alcohólicas\nGastos personales', 3, 2, 149, 'assets/img/paquetes/montanita-surf-sol.jpg', 'Paisaje de Montañita, Santa Elena', 'Económico', 0, 1, '2026-06-01 02:00:00'),
(4, 1, 1, 'Ruta del Spondylus', 'ruta-del-spondylus', 'Salinas, Puerto López e Isla de la Plata', 'Salinas, Puerto López e Isla de la Plata con avistamiento de ballenas jorobadas.', 'Recorre la costa ecuatoriana por la Ruta del Spondylus, desde los malecones de Salinas hasta el Parque Nacional Machalilla. Entre junio y septiembre, las ballenas jorobadas llegan a estas aguas para aparearse y es posible verlas saltar a pocos metros del bote.\n\nLa Isla de la Plata, conocida como la pequeña Galápagos, completa el viaje con piqueros de patas azules y fragatas.', 'Salinas|Salida desde Guayaquil, paseo por el malecón y La Chocolatera, el punto más saliente de la costa.\nRuta costera a Puerto López|Paradas en Ayangue y Olón, llegada a Puerto López y tarde en la playa.\nIsla de la Plata y ballenas|Navegación con avistamiento de ballenas, caminata entre piqueros y snorkel.\nLos Frailes y regreso|Mañana en la playa Los Frailes y retorno a Guayaquil.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje\nExcursión a Isla de la Plata con almuerzo\nEntrada al Parque Nacional Machalilla', 'Cenas\nPropinas\nBebidas alcohólicas\nGastos personales', 4, 3, 285, 'assets/img/paquetes/ruta-del-spondylus.jpg', 'Paisaje de Salinas, Puerto López e Isla de la Plata', 'Temporada de ballenas', 1, 1, '2026-06-01 03:00:00'),
(5, 1, 1, 'Salinas Express', 'salinas-express', 'Salinas, Santa Elena', 'Fin de semana en el balneario favorito de Guayaquil: playa, malecón y La Chocolatera.', 'La escapada perfecta para desconectarte sin ir lejos. Salinas te espera con su malecón, playas de arena clara y una oferta gastronómica de mariscos que vale el viaje.\n\nIncluye hotel frente al mar y un recorrido por La Chocolatera y la lobería de la base naval.', 'Llegada a Salinas|Salida temprano desde Guayaquil, tarde de playa y atardecer en el malecón.\nLa Chocolatera y regreso|Visita a La Chocolatera y la lobería, almuerzo libre y regreso por la tarde.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje', 'Almuerzos y cenas\nPropinas\nBebidas alcohólicas\nGastos personales', 2, 1, 129, 'assets/img/paquetes/salinas-express.jpg', 'Paisaje de Salinas, Santa Elena', 'Escapada', 0, 1, '2026-06-01 04:00:00'),
(6, 1, 1, 'Manta, Montecristi y Playa Murciélago', 'manta-montecristi-murcielago', 'Manta y Montecristi, Manabí', 'Playa Murciélago, el sombrero de paja toquilla de Montecristi y la mejor gastronomía manabita.', 'Manabí es tierra de buena comida y gente amable. Desde Manta, puerto atunero del Pacífico, visitarás Montecristi, cuna del famoso sombrero de paja toquilla, y la Ciudad Alfaro.\n\nTendrás tiempo para disfrutar la playa Murciélago y probar el viche, el ceviche manabita y el bolón de verde.', 'Llegada a Manta|Viaje desde Guayaquil, almuerzo de mariscos y tarde en playa Murciélago.\nMontecristi y Ciudad Alfaro|Talleres de paja toquilla, museo de la Ciudad Alfaro y mirador del cerro.\nSan Lorenzo y regreso|Mañana en la playa de San Lorenzo y retorno a Guayaquil.', 'Alojamiento en hotel seleccionado (habitación doble)\nDesayunos diarios\nTraslados terrestres indicados en el itinerario\nGuía naturalista o local certificado\nSeguro básico de viaje\nVisita a un taller de sombreros de paja toquilla', 'Cenas\nPropinas\nBebidas alcohólicas\nGastos personales', 3, 2, 165, 'assets/img/paquetes/manta-montecristi-murcielago.jpg', 'Paisaje de Manta y Montecristi, Manabí', NULL, 0, 1, '2026-06-01 05:00:00'),
(7, 2, 1, 'Baños Aventura', 'banos-aventura', 'Baños de Agua Santa, Tungurahua', 'Cascadas, puenting, ruta en bici y aguas termales a los pies del volcán Tungurahua.', 'Baños es la capital de la aventura del Ecuador. Recorrerás en bicicleta la Ruta de las Cascadas hasta el Pailón del Diablo, te columpiarás en la Casa del Árbol y, si te animas, saltarás del puente San Francisco.\n\nAl final del día, las piscinas termales de la Virgen relajan los músculos con vista a la cascada iluminada.', 'Viaje a Baños|Salida desde Guayaquil, llegada por la tarde y baño en las termas de la Virgen.\nRuta de las Cascadas|Bicicleta hasta el Pailón del Diablo, tarabita en el Manto de la Novia y puenting opcional.\nCasa del Árbol y regreso|Columpio del fin del mundo y regreso a Guayaquil.', 'Alojamiento en hostería o lodge\nDesayunos diarios\nTransporte turístico privado desde Guayaquil\nGuía de aventura certificado\nEquipo de seguridad para las actividades\nSeguro básico de viaje\nAlquiler de bicicleta y casco\nEntrada a la Casa del Árbol y al Pailón del Diablo\nEntrada a termas de la Virgen', 'Puenting y canopy (opcionales)\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales', 3, 2, 189, 'assets/img/paquetes/banos-aventura.jpg', 'Paisaje de Baños de Agua Santa, Tungurahua', 'Popular', 1, 1, '2026-06-01 06:00:00'),
(8, 2, 1, 'Amazonía Tena y Misahuallí', 'amazonia-tena-misahualli', 'Tena y Puerto Misahuallí, Napo', 'Selva, rafting en el río Napo y convivencia con comunidades kichwa de la Amazonía.', 'Una introducción a la Amazonía ecuatoriana sin perder comodidad. Te alojarás en un lodge a orillas del río Napo, harás rafting de nivel intermedio y visitarás una comunidad kichwa para aprender sobre plantas medicinales y elaborar chocolate artesanal.\n\nPor las noches, la selva se escucha como en ningún otro lugar.', 'Viaje a la selva|Salida desde Guayaquil, llegada a Tena y caminata nocturna por la selva.\nRafting en el Jatunyacu|Descenso de rápidos clase III con guías certificados.\nComunidad kichwa|Canoa a una comunidad, taller de chocolate y visita a los monos de Misahuallí.\nCueva de Jumandy y regreso|Recorrido por la cueva y retorno a Guayaquil.', 'Alojamiento en hostería o lodge\nDesayunos diarios\nTransporte turístico privado desde Guayaquil\nGuía de aventura certificado\nEquipo de seguridad para las actividades\nSeguro básico de viaje\nRafting en el río Jatunyacu con equipo\nPensión completa en el lodge', 'Bebidas alcohólicas\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales', 4, 3, 320, 'assets/img/paquetes/amazonia-tena-misahualli.jpg', 'Paisaje de Tena y Puerto Misahuallí, Napo', NULL, 0, 1, '2026-06-01 07:00:00'),
(9, 2, 1, 'Cotopaxi y Quilotoa', 'cotopaxi-quilotoa', 'Parque Nacional Cotopaxi y laguna Quilotoa', 'Volcán Cotopaxi, la laguna turquesa del cráter Quilotoa y mercados andinos.', 'Dos de los paisajes más fotografiados del Ecuador en un solo viaje. Subirás hasta el refugio del volcán Cotopaxi, a más de 4.800 metros, y bajarás al borde de la laguna Quilotoa, un cráter lleno de agua color esmeralda.\n\nTe alojarás en una hacienda andina con chimenea y comida casera.', 'Viaje a la Sierra|Salida desde Guayaquil y llegada a la hacienda en Latacunga.\nVolcán Cotopaxi|Laguna de Limpiopungo y caminata hasta el refugio José Rivas.\nLaguna Quilotoa y regreso|Mirador del cráter, descenso opcional a la laguna y retorno.', 'Alojamiento en hostería o lodge\nDesayunos diarios\nTransporte turístico privado desde Guayaquil\nGuía de aventura certificado\nEquipo de seguridad para las actividades\nSeguro básico de viaje\nEntrada al Parque Nacional Cotopaxi\nAlmuerzo en la hacienda', 'Alquiler de caballos o kayak en Quilotoa\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales', 3, 2, 210, 'assets/img/paquetes/cotopaxi-quilotoa.jpg', 'Paisaje de Parque Nacional Cotopaxi y laguna Quilotoa', NULL, 1, 1, '2026-06-01 08:00:00'),
(10, 2, 1, 'Mindo Bosque Nublado', 'mindo-bosque-nublado', 'Mindo, Pichincha', 'Colibríes, mariposas, tarabita y cascadas en uno de los bosques nublados más ricos del planeta.', 'Mindo alberga más de 500 especies de aves y es un paraíso para los amantes de la naturaleza. Cruzarás el valle en tarabita, caminarás hasta las cascadas del Nambillo y visitarás un mariposario y un jardín de colibríes.\n\nTambién conocerás el proceso del cacao en una pequeña fábrica de chocolate.', 'Llegada a Mindo|Viaje desde Guayaquil, mariposario y jardín de colibríes.\nCascadas y regreso|Tarabita, sendero de cascadas y tour del chocolate antes del retorno.', 'Alojamiento en hostería o lodge\nDesayunos diarios\nTransporte turístico privado desde Guayaquil\nGuía de aventura certificado\nEquipo de seguridad para las actividades\nSeguro básico de viaje\nTarabita y sendero de cascadas\nTour de chocolate', 'Almuerzos y cenas\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales', 2, 1, 119, 'assets/img/paquetes/mindo-bosque-nublado.jpg', 'Paisaje de Mindo, Pichincha', 'Escapada', 0, 1, '2026-06-01 09:00:00'),
(11, 2, 1, 'Cuyabeno Selva Amazónica', 'cuyabeno-selva-amazonica', 'Reserva de Producción Faunística Cuyabeno, Sucumbíos', 'Delfines rosados, anacondas y atardeceres en la Laguna Grande, en lo profundo de la Amazonía.', 'Cuyabeno es una de las reservas más biodiversas del mundo. Navegarás en canoa por ríos de aguas negras buscando delfines rosados, monos, caimanes y cientos de aves.\n\nDormirás en un lodge ecológico dentro de la reserva, sin carreteras ni ruido, y visitarás a la comunidad siona.', 'Llegada a Lago Agrio|Vuelo, traslado al puente del Cuyabeno y navegación de dos horas al lodge.\nLaguna Grande|Búsqueda de delfines rosados y baño en la laguna al atardecer.\nComunidad siona|Visita a la comunidad, preparación de pan de yuca y charla con el chamán.\nCaminata en la selva|Sendero de plantas medicinales y salida nocturna para ver caimanes.\nRegreso|Navegación de vuelta y vuelo a Guayaquil.', 'Alojamiento en hostería o lodge\nDesayunos diarios\nTransporte turístico privado desde Guayaquil\nGuía de aventura certificado\nEquipo de seguridad para las actividades\nSeguro básico de viaje\nBoleto aéreo Guayaquil, Lago Agrio, Guayaquil\nPensión completa en el lodge\nCanoa motorizada y botas de caucho', 'Bebidas alcohólicas\nPropinas para guías\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales', 5, 4, 480, 'assets/img/paquetes/cuyabeno-selva-amazonica.jpg', 'Paisaje de Reserva de Producción Faunística Cuyabeno, Sucumbíos', 'Expedición', 1, 1, '2026-06-01 10:00:00'),
(12, 3, 1, 'Cuenca Patrimonial', 'cuenca-patrimonial', 'Cuenca, Azuay', 'Centro histórico, sombreros de paja toquilla y Parque Nacional Cajas.', 'Cuenca es Patrimonio Cultural de la Humanidad y una de las ciudades más bonitas de Sudamérica. Caminarás por sus calles empedradas, entrarás a la Catedral de las cúpulas azules y conocerás el Museo Pumapungo con sus ruinas incas.\n\nEl paquete incluye una visita al Parque Nacional Cajas, con más de 200 lagunas entre páramos.', 'Viaje por el Cajas|Salida desde Guayaquil por la vía del Cajas con parada en la laguna Toreadora.\nCentro histórico|Catedral, flores del mercado, Museo Pumapungo y mirador de Turi.\nArtesanías y regreso|Sombreros de paja toquilla, cerámica y retorno a Guayaquil.', 'Alojamiento en hotel céntrico\nDesayunos diarios\nTransporte turístico\nCity tour con guía local\nEntradas a los sitios indicados\nSeguro básico de viaje\nEntrada al Parque Nacional Cajas\nVisita a una fábrica de sombreros', 'Almuerzos y cenas no especificados\nPropinas\nCompras y gastos personales', 3, 2, 215, 'assets/img/paquetes/cuenca-patrimonial.jpg', 'Paisaje de Cuenca, Azuay', 'Favorito', 1, 1, '2026-06-01 11:00:00'),
(13, 3, 1, 'Quito Colonial', 'quito-colonial', 'Quito, Pichincha', 'Casco colonial, teleférico y la Mitad del Mundo en la capital del Ecuador.', 'Quito tiene el centro histórico mejor conservado de América Latina. Visitarás la iglesia de La Compañía cubierta de pan de oro, la Plaza Grande y la Basílica del Voto Nacional.\n\nSubirás en teleférico hasta 4.000 metros y pararás un pie en cada hemisferio en la Mitad del Mundo.', 'Llegada a Quito|Vuelo, traslado al hotel y paseo nocturno por la calle La Ronda.\nCentro histórico|La Compañía, San Francisco, Plaza Grande y Basílica del Voto Nacional.\nMitad del Mundo y regreso|Monumento, museo Intiñán, teleférico y vuelo de regreso.', 'Alojamiento en hotel céntrico\nDesayunos diarios\nTransporte turístico\nCity tour con guía local\nEntradas a los sitios indicados\nSeguro básico de viaje\nBoleto aéreo Guayaquil, Quito, Guayaquil\nTeleférico y entrada a la Mitad del Mundo', 'Almuerzos y cenas no especificados\nPropinas\nCompras y gastos personales', 3, 2, 199, 'assets/img/paquetes/quito-colonial.jpg', 'Paisaje de Quito, Pichincha', NULL, 0, 1, '2026-06-01 12:00:00'),
(14, 3, 1, 'Ruta de los Volcanes y Otavalo', 'ruta-volcanes-otavalo', 'Imbabura y Pichincha', 'Mercado de Otavalo, laguna de Cuicocha y la avenida de los volcanes.', 'Recorre la sierra norte por la famosa avenida de los volcanes. Visitarás el mercado indígena de Otavalo, uno de los más grandes de Sudamérica, la laguna volcánica de Cuicocha y el pueblo de Cotacachi, famoso por sus artículos de cuero.\n\nTe hospedarás en una hacienda tradicional con vista al Imbabura.', 'Avenida de los volcanes|Salida desde Quito con paradas en miradores y llegada a la hacienda.\nOtavalo y Cuicocha|Mercado de Otavalo, laguna Cuicocha y talleres de Cotacachi.\nPeguche y regreso|Cascada de Peguche, talleres de tejido y retorno.', 'Alojamiento en hotel céntrico\nDesayunos diarios\nTransporte turístico\nCity tour con guía local\nEntradas a los sitios indicados\nSeguro básico de viaje\nPaseo en bote por la laguna Cuicocha', 'Almuerzos y cenas no especificados\nPropinas\nCompras y gastos personales', 3, 2, 205, 'assets/img/paquetes/ruta-volcanes-otavalo.jpg', 'Paisaje de Imbabura y Pichincha', NULL, 0, 1, '2026-06-01 13:00:00'),
(15, 3, 1, 'Loja y Vilcabamba', 'loja-vilcabamba', 'Loja y Vilcabamba', 'La capital musical del Ecuador y el valle de la longevidad.', 'Loja es la cuna de músicos y artistas del país, con un centro colonial lleno de color. Muy cerca, Vilcabamba, el valle de la longevidad, ofrece clima primaveral, caminatas y aguas cristalinas.\n\nIncluye la visita al Santuario de El Cisne y al Parque Nacional Podocarpus.', 'Llegada a Loja|Vuelo, city tour por la Puerta de la Ciudad y la plaza San Sebastián.\nPodocarpus|Sendero de bosque nublado y cascadas en el parque nacional.\nVilcabamba|Valle de la longevidad, caminata al cerro Mandango y tarde de relax.\nEl Cisne y regreso|Santuario de la Virgen de El Cisne y vuelo de regreso.', 'Alojamiento en hotel céntrico\nDesayunos diarios\nTransporte turístico\nCity tour con guía local\nEntradas a los sitios indicados\nSeguro básico de viaje\nBoleto aéreo Guayaquil, Loja, Guayaquil\nEntrada al Parque Nacional Podocarpus', 'Almuerzos y cenas no especificados\nPropinas\nCompras y gastos personales', 4, 3, 260, 'assets/img/paquetes/loja-vilcabamba.jpg', 'Paisaje de Loja y Vilcabamba', NULL, 0, 1, '2026-06-01 14:00:00'),
(16, 3, 1, 'Guayaquil Histórico', 'guayaquil-historico', 'Guayaquil, Guayas', 'Malecón 2000, Las Peñas, Cerro Santa Ana y la mejor gastronomía local.', 'Conoce la Perla del Pacífico como un turista más. Recorrerás el Malecón 2000, subirás los 444 escalones del Cerro Santa Ana hasta el faro y caminarás por el barrio Las Peñas, el más antiguo de la ciudad.\n\nTambién visitarás el Parque Seminario con sus iguanas y probarás encebollado, cangrejo y bolón.', 'Centro y malecón|Parque Seminario, Catedral, Malecón 2000 y Museo Antropológico (MAAC).\nLas Peñas y Santa Ana|Barrio Las Peñas, faro del cerro Santa Ana y ruta gastronómica.', 'Alojamiento en hotel céntrico\nDesayunos diarios\nTransporte turístico\nCity tour con guía local\nEntradas a los sitios indicados\nSeguro básico de viaje\nRuta gastronómica con degustaciones', 'Almuerzos y cenas no especificados\nPropinas\nCompras y gastos personales', 2, 1, 99, 'assets/img/paquetes/guayaquil-historico.jpg', 'Paisaje de Guayaquil, Guayas', 'Económico', 0, 1, '2026-06-01 15:00:00'),
(17, 4, 1, 'Cancún', 'cancun', 'Cancún, México', 'Todo incluido frente al mar Caribe y excursión a Chichén Itzá.', 'Arena blanca, mar turquesa y un resort donde no tendrás que preocuparte por nada. Cancún combina playas de postal con la historia maya de Chichén Itzá, una de las nuevas siete maravillas del mundo.\n\nIncluye vuelos desde Guayaquil con conexión, hotel todo incluido en la zona hotelera y una excursión de día completo.', 'Llegada a Cancún|Vuelo desde Guayaquil, traslado al resort y bienvenida.\nPlaya y resort|Día libre para disfrutar de las piscinas, la playa y las actividades.\nChichén Itzá|Excursión a la zona arqueológica y baño en el cenote Ik Kil.\nIsla Mujeres opcional|Día libre o excursión opcional en catamarán.\nRegreso|Traslado al aeropuerto y vuelo a Guayaquil.', 'Boleto aéreo Guayaquil ida y vuelta (clase económica)\nHotel todo incluido: comidas, snacks y bebidas\nTraslados aeropuerto, hotel, aeropuerto\nActividades y entretenimiento del resort\nAsistencia de viaje internacional\nExcursión a Chichén Itzá y cenote Ik Kil', 'Propinas\nExcursiones opcionales fuera del resort\nTasas aeroportuarias locales si aplican', 5, 4, 1390, 'assets/img/paquetes/cancun.jpg', 'Paisaje de Cancún, México', 'Más vendido', 1, 1, '2026-06-01 16:00:00'),
(18, 4, 1, 'Punta Cana', 'punta-cana', 'Punta Cana, República Dominicana', 'Resort todo incluido, Isla Saona y playas de arena blanca.', 'Punta Cana es sinónimo de descanso. Seis días en un resort cinco estrellas frente a la playa Bávaro, con restaurantes temáticos, bares en la piscina y espectáculos nocturnos.\n\nLa excursión a Isla Saona, en catamarán, incluye la famosa piscina natural de estrellas de mar.', 'Llegada|Vuelo desde Guayaquil vía Panamá y traslado al resort.\nPlaya Bávaro|Día libre en el resort.\nIsla Saona|Catamarán, piscina natural y almuerzo en la isla.\nDía libre|Spa, deportes acuáticos o golf opcional.\nDía libre|Última tarde de playa y cena de despedida.\nRegreso|Traslado al aeropuerto y vuelo a Guayaquil.', 'Boleto aéreo Guayaquil ida y vuelta (clase económica)\nHotel todo incluido: comidas, snacks y bebidas\nTraslados aeropuerto, hotel, aeropuerto\nActividades y entretenimiento del resort\nAsistencia de viaje internacional\nExcursión a Isla Saona en catamarán con almuerzo', 'Propinas\nExcursiones opcionales fuera del resort\nTasas aeroportuarias locales si aplican', 6, 5, 1650, 'assets/img/paquetes/punta-cana.jpg', 'Paisaje de Punta Cana, República Dominicana', NULL, 1, 1, '2026-06-01 17:00:00'),
(19, 4, 1, 'Cartagena de Indias', 'cartagena-de-indias', 'Cartagena, Colombia', 'Ciudad amurallada, Islas del Rosario y noches de salsa.', 'Cartagena enamora con sus balcones de flores, calles de colores y atardeceres desde la muralla. Te alojarás en un hotel con plan todo incluido en Bocagrande y visitarás las Islas del Rosario, con aguas cristalinas y arrecifes.\n\nPor la noche, el barrio Getsemaní ofrece salsa, arte urbano y buena comida.', 'Llegada|Vuelo desde Guayaquil y paseo en coche por la ciudad amurallada.\nCity tour|Castillo de San Felipe, convento de La Popa y barrio Getsemaní.\nIslas del Rosario|Lancha a las islas, playa y snorkel.\nRegreso|Mañana libre y vuelo a Guayaquil.', 'Boleto aéreo Guayaquil ida y vuelta (clase económica)\nHotel todo incluido: comidas, snacks y bebidas\nTraslados aeropuerto, hotel, aeropuerto\nActividades y entretenimiento del resort\nAsistencia de viaje internacional\nCity tour con Castillo de San Felipe\nExcursión a Islas del Rosario', 'Propinas\nExcursiones opcionales fuera del resort\nTasas aeroportuarias locales si aplican', 4, 3, 890, 'assets/img/paquetes/cartagena-de-indias.jpg', 'Paisaje de Cartagena, Colombia', NULL, 0, 1, '2026-06-01 18:00:00'),
(20, 4, 1, 'San Andrés', 'san-andres', 'San Andrés, Colombia', 'El mar de los siete colores, Johnny Cay y el acuario natural.', 'San Andrés es el Caribe más cercano y accesible. Su mar de siete tonalidades de azul es perfecto para el snorkel, y la isla se recorre en carrito de golf.\n\nIncluye hotel todo incluido, la vuelta a la isla y la excursión a Johnny Cay y el Acuario.', 'Llegada|Vuelo desde Guayaquil y traslado al hotel.\nVuelta a la isla|Hoyo Soplador, Cueva de Morgan y West View.\nJohnny Cay y Acuario|Lancha a los cayos, snorkel con mantarrayas.\nDía libre|Playa Spratt Bight y compras libres de impuestos.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo Guayaquil ida y vuelta (clase económica)\nHotel todo incluido: comidas, snacks y bebidas\nTraslados aeropuerto, hotel, aeropuerto\nActividades y entretenimiento del resort\nAsistencia de viaje internacional\nVuelta a la isla\nExcursión a Johnny Cay y el Acuario', 'Tarjeta de turismo de San Andrés\nPropinas\nExcursiones opcionales fuera del resort\nTasas aeroportuarias locales si aplican', 5, 4, 780, 'assets/img/paquetes/san-andres.jpg', 'Paisaje de San Andrés, Colombia', 'Económico', 0, 1, '2026-06-01 19:00:00'),
(21, 4, 1, 'Aruba', 'aruba', 'Aruba, Antillas', 'Eagle Beach, flamencos y atardeceres en la isla feliz del Caribe.', 'Aruba tiene sol todo el año y algunas de las playas mejor calificadas del mundo. Te hospedarás en un resort todo incluido en Palm Beach y conocerás Eagle Beach, el Parque Nacional Arikok y el faro California.\n\nEl paquete incluye un tour en jeep por la costa norte, más salvaje y rocosa.', 'Llegada|Vuelo desde Guayaquil y traslado a Palm Beach.\nEagle Beach|Día de playa y atardecer en el faro California.\nCosta norte|Tour en jeep, Puente Natural y Piscina Natural.\nDía libre|Snorkel opcional en el barco Antilla.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo Guayaquil ida y vuelta (clase económica)\nHotel todo incluido: comidas, snacks y bebidas\nTraslados aeropuerto, hotel, aeropuerto\nActividades y entretenimiento del resort\nAsistencia de viaje internacional\nTour en jeep 4x4 por la costa norte', 'Propinas\nExcursiones opcionales fuera del resort\nTasas aeroportuarias locales si aplican', 5, 4, 1590, 'assets/img/paquetes/aruba.jpg', 'Paisaje de Aruba, Antillas', 'Premium', 0, 1, '2026-06-01 20:00:00'),
(22, 5, 1, 'Cusco y Machu Picchu', 'cusco-machu-picchu', 'Cusco y Machu Picchu, Perú', 'Valle Sagrado, tren a Aguas Calientes y la ciudadela inca de Machu Picchu.', 'Un viaje para tachar de la lista. Recorrerás Cusco, la antigua capital del imperio inca, el Valle Sagrado con sus mercados y terrazas, y llegarás en tren panorámico a Machu Picchu.\n\nLos días de aclimatación están pensados para que disfrutes la altura sin prisa.', 'Llegada a Cusco|Vuelo desde Guayaquil vía Lima, mate de coca y tarde de descanso.\nCity tour|Qorikancha, Catedral y Sacsayhuamán.\nValle Sagrado|Mercado de Pisac, Ollantaytambo y tren a Aguas Calientes.\nMachu Picchu|Visita guiada a la ciudadela y regreso a Cusco.\nDía libre|Montaña de Colores o barrio de San Blas opcional.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nTren panorámico a Aguas Calientes\nEntrada y guía en Machu Picchu\nBoleto turístico de Cusco', 'Almuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 6, 5, 1480, 'assets/img/paquetes/cusco-machu-picchu.jpg', 'Paisaje de Cusco y Machu Picchu, Perú', 'Favorito', 1, 1, '2026-06-01 21:00:00'),
(23, 5, 1, 'Río de Janeiro', 'rio-de-janeiro', 'Río de Janeiro, Brasil', 'Cristo Redentor, Pan de Azúcar y las playas de Copacabana e Ipanema.', 'Río es energía pura. Subirás al Corcovado para ver al Cristo Redentor, tomarás el teleférico al Pan de Azúcar al atardecer y pasarás tus días entre Copacabana e Ipanema.\n\nHotel frente a la playa y una noche de samba incluida.', 'Llegada|Vuelo desde Guayaquil y traslado a Copacabana.\nCristo Redentor|Tren al Corcovado, Escalera Selarón y barrio de Santa Teresa.\nPan de Azúcar|Teleférico al atardecer y noche de samba.\nPlayas|Ipanema, Leblon y el atardecer en Arpoador.\nDía libre|Excursión opcional a Petrópolis.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nTour Corcovado y Pan de Azúcar\nNoche de samba con cena', 'Almuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 6, 5, 1720, 'assets/img/paquetes/rio-de-janeiro.jpg', 'Paisaje de Río de Janeiro, Brasil', NULL, 1, 1, '2026-06-01 22:00:00'),
(24, 5, 1, 'Buenos Aires', 'buenos-aires', 'Buenos Aires, Argentina', 'Tango, La Boca, Recoleta y la mejor carne de Sudamérica.', 'La capital argentina mezcla aire europeo con pasión latina. Recorrerás La Boca y Caminito, el cementerio de Recoleta, Puerto Madero y Palermo.\n\nIncluye una cena show de tango y una excursión al Delta del Tigre.', 'Llegada|Vuelo desde Guayaquil y traslado al hotel en Recoleta.\nCity tour|Plaza de Mayo, San Telmo, La Boca y Puerto Madero.\nTigre|Navegación por el Delta del Paraná.\nPalermo|Bosques de Palermo, museos y cena show de tango.\nDía libre|Feria de San Telmo o compras en Florida.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nCena show de tango\nExcursión al Delta del Tigre', 'Almuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 6, 5, 1380, 'assets/img/paquetes/buenos-aires.jpg', 'Paisaje de Buenos Aires, Argentina', NULL, 0, 1, '2026-06-01 23:00:00'),
(25, 5, 1, 'Santiago y Valparaíso', 'santiago-valparaiso', 'Santiago y Valparaíso, Chile', 'Cordillera de los Andes, viñedos y los cerros de colores de Valparaíso.', 'Santiago combina rascacielos con vistas a la cordillera. Desde allí visitarás una viña del valle del Maipo y el puerto de Valparaíso, con sus ascensores antiguos y murales.\n\nUn viaje perfecto para quienes disfrutan la buena mesa y el vino.', 'Llegada|Vuelo desde Guayaquil y traslado al hotel.\nSantiago|Cerro San Cristóbal, Plaza de Armas y Sky Costanera.\nValparaíso|Cerros Alegre y Concepción, ascensores y Viña del Mar.\nValle del Maipo|Visita a viñedo con degustación.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nTour a viña con degustación\nExcursión a Valparaíso y Viña del Mar', 'Almuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 5, 4, 1190, 'assets/img/paquetes/santiago-valparaiso.jpg', 'Paisaje de Santiago y Valparaíso, Chile', NULL, 0, 1, '2026-06-02 00:00:00'),
(26, 5, 1, 'Lima Gastronómica', 'lima-gastronomica', 'Lima, Perú', 'La capital gastronómica de América: cevicherías, mercados y Miraflores.', 'Lima se recorre con el paladar. Este paquete incluye una ruta de cevicherías, una clase de cocina peruana y una visita al mercado de Surquillo.\n\nTambién conocerás el centro histórico, el Parque del Amor en Miraflores y el barrio bohemio de Barranco.', 'Llegada|Vuelo desde Guayaquil y atardecer en el malecón de Miraflores.\nCentro y Barranco|Plaza Mayor, catacumbas de San Francisco y Puente de los Suspiros.\nCocina peruana|Mercado de Surquillo y clase de cocina con almuerzo.\nRegreso|Mañana libre y vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nClase de cocina peruana\nRuta gastronómica con degustaciones', 'Almuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 4, 3, 690, 'assets/img/paquetes/lima-gastronomica.jpg', 'Paisaje de Lima, Perú', 'Gastronomía', 0, 1, '2026-06-02 01:00:00'),
(27, 5, 1, 'Salar de Uyuni y La Paz', 'salar-uyuni-la-paz', 'Uyuni y La Paz, Bolivia', 'El espejo de sal más grande del mundo y la ciudad más alta de Sudamérica.', 'Un paisaje que parece de otro planeta. Recorrerás el Salar de Uyuni en 4x4, visitarás la Isla Incahuasi con sus cactus gigantes y verás el cielo reflejado en la sal.\n\nEn La Paz subirás al teleférico más alto del mundo y conocerás el Valle de la Luna.', 'Llegada a La Paz|Vuelo desde Guayaquil vía Lima y descanso para aclimatarse.\nLa Paz|Teleférico, mercado de las Brujas y Valle de la Luna.\nSalar de Uyuni|Cementerio de trenes, salar e Isla Incahuasi.\nAtardecer en el salar|Fotos de perspectiva y atardecer en el espejo de agua.\nRegreso|Vuelo a La Paz y conexión a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel de categoría turista superior\nDesayunos diarios\nTraslados de llegada y salida\nExcursiones indicadas con guía en español\nAsistencia de viaje internacional\nVuelos internos La Paz, Uyuni, La Paz\nTour en 4x4 por el Salar', 'Entrada a la Isla Incahuasi\nAlmuerzos y cenas no especificados\nPropinas\nGastos personales\nTasas de salida si aplican', 5, 4, 1250, 'assets/img/paquetes/salar-uyuni-la-paz.jpg', 'Paisaje de Uyuni y La Paz, Bolivia', 'Aventura', 0, 1, '2026-06-02 02:00:00'),
(28, 6, 1, 'Miami y Orlando', 'miami-orlando', 'Miami y Orlando, Estados Unidos', 'Miami Beach, compras y dos días de parques temáticos en Orlando.', 'El viaje favorito de las familias. Empezarás en Miami con su playa, el barrio art déco y Little Havana, y seguirás a Orlando para disfrutar de los parques temáticos.\n\nIncluye auto de alquiler para moverte con libertad y entradas a dos parques.', 'Llegada a Miami|Vuelo directo desde Guayaquil y tarde en South Beach.\nMiami|Little Havana, Wynwood Walls y Bayside.\nRuta a Orlando|Viaje por carretera con parada en outlets.\nParque temático|Día completo en el primer parque.\nParque temático|Día completo en el segundo parque.\nCompras|Día libre en los centros comerciales de Orlando.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel céntrico\nDesayunos diarios\nTraslados de llegada y salida\nVisitas panorámicas con guía en español\nAsistencia de viaje internacional\nAuto de alquiler por 6 días\nEntradas a dos parques temáticos', 'Visa o ESTA (trámite personal)\nAlmuerzos y cenas\nPropinas\nTasas turísticas municipales', 7, 6, 1980, 'assets/img/paquetes/miami-orlando.jpg', 'Paisaje de Miami y Orlando, Estados Unidos', 'Familias', 1, 1, '2026-06-02 03:00:00'),
(29, 6, 1, 'Nueva York', 'nueva-york', 'Nueva York, Estados Unidos', 'Times Square, Central Park, la Estatua de la Libertad y Broadway.', 'La ciudad que nunca duerme te espera con sus íconos: Times Square, el Empire State, Central Park y el puente de Brooklyn.\n\nIncluye hotel en Manhattan, el ferry a la Estatua de la Libertad y una entrada a un musical de Broadway.', 'Llegada|Vuelo desde Guayaquil y paseo nocturno por Times Square.\nBajo Manhattan|Estatua de la Libertad, Wall Street y memorial 11S.\nMidtown|Empire State, Rockefeller Center y Quinta Avenida.\nCentral Park|Paseo en bicicleta, museos y noche en Broadway.\nBrooklyn|Cruce del puente, DUMBO y Williamsburg.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel céntrico\nDesayunos diarios\nTraslados de llegada y salida\nVisitas panorámicas con guía en español\nAsistencia de viaje internacional\nFerry a la Estatua de la Libertad\nEntrada a un musical de Broadway', 'Visa o ESTA (trámite personal)\nAlmuerzos y cenas\nPropinas\nTasas turísticas municipales', 6, 5, 2150, 'assets/img/paquetes/nueva-york.jpg', 'Paisaje de Nueva York, Estados Unidos', 'Premium', 0, 1, '2026-06-02 04:00:00'),
(30, 6, 1, 'Madrid y Barcelona', 'madrid-barcelona', 'Madrid y Barcelona, España', 'El Prado, la Gran Vía, la Sagrada Familia y el Barrio Gótico.', 'Dos ciudades, dos personalidades. Madrid te recibe con museos de clase mundial, tapas y la vida de la Gran Vía. Barcelona, con Gaudí, el Mediterráneo y el Barrio Gótico.\n\nEl tren de alta velocidad une ambas ciudades en menos de tres horas.', 'Llegada a Madrid|Vuelo desde Guayaquil y paseo por la Gran Vía.\nMadrid clásico|Puerta del Sol, Plaza Mayor y Palacio Real.\nArte y Retiro|Museo del Prado y Parque del Retiro.\nToledo|Excursión de día completo a la ciudad imperial.\nTren a Barcelona|Llegada y paseo por las Ramblas.\nGaudí|Sagrada Familia, Park Güell y Casa Batlló.\nBarrio Gótico|Catedral, El Born y Barceloneta.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel céntrico\nDesayunos diarios\nTraslados de llegada y salida\nVisitas panorámicas con guía en español\nAsistencia de viaje internacional\nTren de alta velocidad Madrid, Barcelona\nEntrada a la Sagrada Familia y al Museo del Prado', 'Visa o ESTA (trámite personal)\nAlmuerzos y cenas\nPropinas\nTasas turísticas municipales', 8, 7, 2890, 'assets/img/paquetes/madrid-barcelona.jpg', 'Paisaje de Madrid y Barcelona, España', NULL, 1, 1, '2026-06-02 05:00:00'),
(31, 6, 1, 'París y Roma', 'paris-roma', 'París, Francia y Roma, Italia', 'Torre Eiffel, Louvre, Coliseo y Vaticano en un solo viaje.', 'El gran viaje por Europa. En París subirás a la Torre Eiffel, navegarás por el Sena y recorrerás el Louvre y Montmartre. En Roma caminarás por el Coliseo, el Foro Romano y la Fontana di Trevi.\n\nIncluye vuelo entre ciudades y entradas a los principales monumentos.', 'Llegada a París|Vuelo desde Guayaquil y paseo por los Campos Elíseos.\nParís clásico|Torre Eiffel y crucero por el Sena.\nLouvre y Montmartre|Museo del Louvre y el Sagrado Corazón.\nVersalles|Excursión al palacio y sus jardines.\nVuelo a Roma|Traslado y noche en el Trastevere.\nRoma antigua|Coliseo, Foro Romano y Palatino.\nVaticano|Museos Vaticanos, Capilla Sixtina y San Pedro.\nRoma barroca|Fontana di Trevi, Panteón y Plaza Navona.\nRegreso|Vuelo a Guayaquil.', 'Boleto aéreo desde Guayaquil (clase económica)\nAlojamiento en hotel céntrico\nDesayunos diarios\nTraslados de llegada y salida\nVisitas panorámicas con guía en español\nAsistencia de viaje internacional\nVuelo París, Roma\nEntradas a Torre Eiffel, Louvre, Coliseo y Museos Vaticanos', 'Visa o ESTA (trámite personal)\nAlmuerzos y cenas\nPropinas\nTasas turísticas municipales', 9, 8, 3450, 'assets/img/paquetes/paris-roma.jpg', 'Paisaje de París, Francia y Roma, Italia', 'Premium', 0, 1, '2026-06-02 06:00:00');

-- ---------- Galería ----------
INSERT INTO paquete_fotos (paquete_id, archivo, alt, orden) VALUES
(1, 'assets/img/paquetes/galapagos-esencial-2.jpg', 'Otra vista de Santa Cruz y San Cristóbal, Galápagos', 2),
(1, 'assets/img/paquetes/galapagos-esencial-3.jpg', 'Detalle del viaje a Santa Cruz y San Cristóbal, Galápagos', 3),
(2, 'assets/img/paquetes/galapagos-aventura-isabela-2.jpg', 'Otra vista de Santa Cruz e Isabela, Galápagos', 2),
(2, 'assets/img/paquetes/galapagos-aventura-isabela-3.jpg', 'Detalle del viaje a Santa Cruz e Isabela, Galápagos', 3),
(3, 'assets/img/paquetes/montanita-surf-sol-2.jpg', 'Otra vista de Montañita, Santa Elena', 2),
(3, 'assets/img/paquetes/montanita-surf-sol-3.jpg', 'Detalle del viaje a Montañita, Santa Elena', 3),
(4, 'assets/img/paquetes/ruta-del-spondylus-2.jpg', 'Otra vista de Salinas, Puerto López e Isla de la Plata', 2),
(4, 'assets/img/paquetes/ruta-del-spondylus-3.jpg', 'Detalle del viaje a Salinas, Puerto López e Isla de la Plata', 3),
(5, 'assets/img/paquetes/salinas-express-2.jpg', 'Otra vista de Salinas, Santa Elena', 2),
(6, 'assets/img/paquetes/manta-montecristi-murcielago-2.jpg', 'Otra vista de Manta y Montecristi, Manabí', 2),
(6, 'assets/img/paquetes/manta-montecristi-murcielago-3.jpg', 'Detalle del viaje a Manta y Montecristi, Manabí', 3),
(7, 'assets/img/paquetes/banos-aventura-2.jpg', 'Otra vista de Baños de Agua Santa, Tungurahua', 2),
(7, 'assets/img/paquetes/banos-aventura-3.jpg', 'Detalle del viaje a Baños de Agua Santa, Tungurahua', 3),
(8, 'assets/img/paquetes/amazonia-tena-misahualli-2.jpg', 'Otra vista de Tena y Puerto Misahuallí, Napo', 2),
(9, 'assets/img/paquetes/cotopaxi-quilotoa-2.jpg', 'Otra vista de Parque Nacional Cotopaxi y laguna Quilotoa', 2),
(9, 'assets/img/paquetes/cotopaxi-quilotoa-3.jpg', 'Detalle del viaje a Parque Nacional Cotopaxi y laguna Quilotoa', 3),
(10, 'assets/img/paquetes/mindo-bosque-nublado-2.jpg', 'Otra vista de Mindo, Pichincha', 2),
(10, 'assets/img/paquetes/mindo-bosque-nublado-3.jpg', 'Detalle del viaje a Mindo, Pichincha', 3),
(11, 'assets/img/paquetes/cuyabeno-selva-amazonica-2.jpg', 'Otra vista de Reserva de Producción Faunística Cuyabeno, Sucumbíos', 2),
(11, 'assets/img/paquetes/cuyabeno-selva-amazonica-3.jpg', 'Detalle del viaje a Reserva de Producción Faunística Cuyabeno, Sucumbíos', 3),
(12, 'assets/img/paquetes/cuenca-patrimonial-2.jpg', 'Otra vista de Cuenca, Azuay', 2),
(13, 'assets/img/paquetes/quito-colonial-2.jpg', 'Otra vista de Quito, Pichincha', 2),
(13, 'assets/img/paquetes/quito-colonial-3.jpg', 'Detalle del viaje a Quito, Pichincha', 3),
(14, 'assets/img/paquetes/ruta-volcanes-otavalo-2.jpg', 'Otra vista de Imbabura y Pichincha', 2),
(14, 'assets/img/paquetes/ruta-volcanes-otavalo-3.jpg', 'Detalle del viaje a Imbabura y Pichincha', 3),
(15, 'assets/img/paquetes/loja-vilcabamba-2.jpg', 'Otra vista de Loja y Vilcabamba', 2),
(15, 'assets/img/paquetes/loja-vilcabamba-3.jpg', 'Detalle del viaje a Loja y Vilcabamba', 3),
(16, 'assets/img/paquetes/guayaquil-historico-2.jpg', 'Otra vista de Guayaquil, Guayas', 2),
(17, 'assets/img/paquetes/cancun-2.jpg', 'Otra vista de Cancún, México', 2),
(17, 'assets/img/paquetes/cancun-3.jpg', 'Detalle del viaje a Cancún, México', 3),
(18, 'assets/img/paquetes/punta-cana-2.jpg', 'Otra vista de Punta Cana, República Dominicana', 2),
(18, 'assets/img/paquetes/punta-cana-3.jpg', 'Detalle del viaje a Punta Cana, República Dominicana', 3),
(19, 'assets/img/paquetes/cartagena-de-indias-2.jpg', 'Otra vista de Cartagena, Colombia', 2),
(19, 'assets/img/paquetes/cartagena-de-indias-3.jpg', 'Detalle del viaje a Cartagena, Colombia', 3),
(20, 'assets/img/paquetes/san-andres-2.jpg', 'Otra vista de San Andrés, Colombia', 2),
(20, 'assets/img/paquetes/san-andres-3.jpg', 'Detalle del viaje a San Andrés, Colombia', 3),
(21, 'assets/img/paquetes/aruba-2.jpg', 'Otra vista de Aruba, Antillas', 2),
(21, 'assets/img/paquetes/aruba-3.jpg', 'Detalle del viaje a Aruba, Antillas', 3),
(22, 'assets/img/paquetes/cusco-machu-picchu-2.jpg', 'Otra vista de Cusco y Machu Picchu, Perú', 2),
(22, 'assets/img/paquetes/cusco-machu-picchu-3.jpg', 'Detalle del viaje a Cusco y Machu Picchu, Perú', 3),
(23, 'assets/img/paquetes/rio-de-janeiro-2.jpg', 'Otra vista de Río de Janeiro, Brasil', 2),
(23, 'assets/img/paquetes/rio-de-janeiro-3.jpg', 'Detalle del viaje a Río de Janeiro, Brasil', 3),
(24, 'assets/img/paquetes/buenos-aires-2.jpg', 'Otra vista de Buenos Aires, Argentina', 2),
(24, 'assets/img/paquetes/buenos-aires-3.jpg', 'Detalle del viaje a Buenos Aires, Argentina', 3),
(25, 'assets/img/paquetes/santiago-valparaiso-2.jpg', 'Otra vista de Santiago y Valparaíso, Chile', 2),
(25, 'assets/img/paquetes/santiago-valparaiso-3.jpg', 'Detalle del viaje a Santiago y Valparaíso, Chile', 3),
(27, 'assets/img/paquetes/salar-uyuni-la-paz-2.jpg', 'Otra vista de Uyuni y La Paz, Bolivia', 2),
(27, 'assets/img/paquetes/salar-uyuni-la-paz-3.jpg', 'Detalle del viaje a Uyuni y La Paz, Bolivia', 3),
(28, 'assets/img/paquetes/miami-orlando-2.jpg', 'Otra vista de Miami y Orlando, Estados Unidos', 2),
(28, 'assets/img/paquetes/miami-orlando-3.jpg', 'Detalle del viaje a Miami y Orlando, Estados Unidos', 3),
(29, 'assets/img/paquetes/nueva-york-2.jpg', 'Otra vista de Nueva York, Estados Unidos', 2),
(29, 'assets/img/paquetes/nueva-york-3.jpg', 'Detalle del viaje a Nueva York, Estados Unidos', 3),
(30, 'assets/img/paquetes/madrid-barcelona-2.jpg', 'Otra vista de Madrid y Barcelona, España', 2),
(30, 'assets/img/paquetes/madrid-barcelona-3.jpg', 'Detalle del viaje a Madrid y Barcelona, España', 3),
(31, 'assets/img/paquetes/paris-roma-2.jpg', 'Otra vista de París, Francia y Roma, Italia', 2),
(31, 'assets/img/paquetes/paris-roma-3.jpg', 'Detalle del viaje a París, Francia y Roma, Italia', 3);

-- ---------- Áreas ----------
INSERT INTO areas (id, nombre, descripcion, activo) VALUES
(1, 'Ventas', 'Asesores de viaje: atención en tienda, cotizaciones y cierre de ventas.', 1),
(2, 'Atención al cliente', 'Soporte posventa, cambios, cancelaciones y mensajes.', 1),
(3, 'Administración', 'Gerencia, contabilidad y recursos humanos.', 1),
(4, 'Marketing', 'Redes sociales y campañas. Área nueva, aún sin personal.', 1);

-- ---------- Usuarios de prueba ----------
-- admin@becefege.test / Admin123*  ·  vendedor@becefege.test / Vendedor123  ·  soporte@becefege.test / Soporte123  ·  cliente@becefege.test / Cliente123 (todos los clientes de ejemplo usan Cliente123)
INSERT INTO usuarios (id, nombre, apellido, cedula, telefono, email, password_hash, rol, direccion, ciudad, fecha_nacimiento, area_id, cargo, activo, creado_en) VALUES
(1, 'Lucciola', 'González', '0912345678', '0991112233', 'admin@becefege.test', '$2y$10$Pw8wgBJDOTiejGhohcisgOCXjFlJiS.BP58S28w09vYYk01FkHLOS', 'administrador', 'Cdla. Kennedy Norte, Mz. 5 V. 12', 'Guayaquil', '1990-03-14', 3, 'Gerente general', 1, '2026-05-02 09:00:00'),
(2, 'Carlos', 'Vera', '0923456789', '0992223344', 'vendedor@becefege.test', '$2y$10$qs4fVgSI1q38GaZQkc94HODS7h8Ao5LGjhdvRSuQAkecICDTTCeFq', 'vendedor', 'Urdesa Central, Calle Circunvalación', 'Guayaquil', '1994-07-22', 1, 'Asesor de viajes', 1, '2026-05-10 09:00:00'),
(3, 'Lucía', 'Andrade', '0934567890', '0993334455', 'soporte@becefege.test', '$2y$10$W2meGTU4J5AhAqf0zBgzQO56Bug.Ia42lngSE2rs3qKN8YF/gFm3C', 'soporte', 'Sauces 6, Mz. 270', 'Guayaquil', '1996-11-02', 2, 'Agente de atención al cliente', 1, '2026-05-15 09:00:00'),
(4, 'Andrés', 'Salazar', '0945678901', '0984445566', 'vendedor2@becefege.test', '$2y$10$qs4fVgSI1q38GaZQkc94HODS7h8Ao5LGjhdvRSuQAkecICDTTCeFq', 'vendedor', NULL, 'Durán', '1992-01-30', 1, 'Asesor de viajes', 0, '2026-06-01 09:00:00'),
(5, 'Gabriel', 'Ortiz', '0956789012', '0985556677', 'gabriel.ortiz@becefege.test', '$2y$10$qs4fVgSI1q38GaZQkc94HODS7h8Ao5LGjhdvRSuQAkecICDTTCeFq', 'vendedor', 'Alborada 9na etapa', 'Guayaquil', '1997-05-09', 1, 'Asesor de viajes', 1, '2026-07-01 09:00:00'),
(6, 'Mónica', 'Salas', '0967890123', '0986667788', 'monica.salas@becefege.test', '$2y$10$qs4fVgSI1q38GaZQkc94HODS7h8Ao5LGjhdvRSuQAkecICDTTCeFq', 'vendedor', 'Samborondón, Km 2.5', 'Samborondón', '1989-09-17', 1, 'Asesora corporativa', 1, '2026-08-03 09:00:00'),
(7, 'Kevin', 'Rojas', '0978901234', '0987778899', 'kevin.rojas@becefege.test', '$2y$10$W2meGTU4J5AhAqf0zBgzQO56Bug.Ia42lngSE2rs3qKN8YF/gFm3C', 'soporte', 'La Garzota, Mz. 14', 'Guayaquil', '1999-12-05', 2, 'Agente de atención al cliente', 1, '2026-09-01 09:00:00'),
(10, 'María José', 'Cedeño', '0950000000', '0981234560', 'cliente@becefege.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Av. Francisco de Orellana, Edif. Torres del Norte', 'Guayaquil', '1995-04-18', NULL, NULL, 1, '2026-07-03 09:00:00'),
(11, 'Jorge', 'Mendoza', '0950734121', '0981235677', 'jorge.mendoza@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Cdla. Los Ceibos, Calle 4ta', 'Guayaquil', '1987-02-11', NULL, NULL, 1, '2026-07-19 10:07:00'),
(12, 'Gabriela', 'Torres', '0951468242', '0981236794', 'gabriela.torres@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Vía a la Costa Km 14, Puerto Azul', 'Guayaquil', '1992-08-25', NULL, NULL, 1, '2026-08-02 11:14:00'),
(13, 'Luis', 'Paredes', '0952202363', '0981237911', 'luis.paredes@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Av. Las Américas y Calle 10', 'Milagro', '1984-06-03', NULL, NULL, 1, '2026-08-21 12:21:00'),
(14, 'Valeria', 'Zambrano', '0952936484', '0981239028', 'valeria.zambrano@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', NULL, 'Manta', '1998-10-29', NULL, NULL, 1, '2026-09-05 13:28:00'),
(15, 'Diego', 'Castillo', '0953670605', '0981240145', 'diego.castillo@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Cdla. Bellavista, Mz. 3', 'Guayaquil', '1991-01-15', NULL, NULL, 1, '2026-09-28 14:35:00'),
(16, 'Paula', 'Villacís', '0954404726', '0981241262', 'paula.villacis@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'La Joya, Etapa Diamante', 'Daule', '1993-12-08', NULL, NULL, 1, '2026-10-09 15:42:00'),
(17, 'Esteban', 'Rivadeneira', '0955138847', '0981242379', 'esteban.riva@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', NULL, 'Quito', NULL, NULL, NULL, 1, '2026-10-24 16:49:00'),
(18, 'Camila', 'Aguirre', '0955872968', '0981243496', 'camila.aguirre@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Ciudad Celeste, Etapa La Brisa', 'Samborondón', '2000-03-21', NULL, NULL, 1, '2026-11-06 17:56:00'),
(19, 'Fernando', 'Ochoa', '0956607089', '0981244613', 'fernando.ochoa@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Centenario, Calle Domingo Comín', 'Guayaquil', '1979-07-07', NULL, NULL, 1, '2026-11-18 09:03:00'),
(20, 'Sofía', 'Bajaña', '0957341210', '0981245730', 'sofia.bajana@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', NULL, 'Babahoyo', '1996-05-30', NULL, NULL, 1, NOW() - INTERVAL 6 DAY),
(21, 'Ricardo', 'Moreira', '0958075331', '0981246847', 'ricardo.moreira@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', 'Cdla. Atarazana, Mz. B', 'Guayaquil', '1988-09-12', NULL, NULL, 1, NOW() - INTERVAL 3 DAY),
(22, 'Martina', 'Loor', '0958809452', '0981247964', 'martina.loor@correo.test', '$2y$10$VD.njyRuWzQGhR3V54RDEO40.aLSwSZLSITMhWfNh85wB1y47AVaW', 'cliente', NULL, 'Guayaquil', NULL, NULL, NULL, 1, GREATEST(CURDATE(), NOW() - INTERVAL 3 HOUR));

-- ---------- Turnos y horarios ----------
INSERT INTO turnos (id, nombre, hora_inicio, hora_fin, activo) VALUES
(1, 'Mañana', '08:00:00', '13:00:00', 1),
(2, 'Tarde', '13:00:00', '18:00:00', 1),
(3, 'Jornada completa', '08:00:00', '18:00:00', 1);

INSERT INTO horarios (usuario_id, dia_semana, turno_id) VALUES
(1, 1, 3),
(1, 2, 3),
(1, 3, 3),
(1, 4, 3),
(1, 5, 3),
(2, 1, 1),
(2, 2, 1),
(2, 3, 1),
(2, 4, 1),
(2, 5, 1),
(2, 6, 1),
(5, 1, 2),
(5, 2, 2),
(5, 3, 2),
(5, 4, 2),
(5, 5, 2),
(5, 6, 2),
(6, 2, 3),
(6, 3, 3),
(6, 4, 3),
(6, 5, 3),
(6, 6, 3),
(3, 1, 1),
(3, 2, 1),
(3, 3, 1),
(3, 4, 1),
(3, 5, 1),
(7, 1, 2),
(7, 2, 2),
(7, 3, 2),
(7, 4, 2),
(7, 5, 2),
(7, 6, 2);

-- ---------- Asistencia de ejemplo (últimos 12 días, relativa a la fecha de importación) ----------
INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, hora_entrada, hora_salida, observacion, registrado_por)
SELECT usuario_id, fecha, turno_id, estado,
  CASE estado WHEN 'presente' THEN SUBTIME(hora_inicio, SEC_TO_TIME(60 * MOD(usuario_id + n, 9)))
              WHEN 'tarde' THEN ADDTIME(hora_inicio, SEC_TO_TIME(60 * (12 + MOD(usuario_id * n, 25)))) END,
  CASE WHEN estado IN ('presente', 'tarde') THEN ADDTIME(hora_fin, SEC_TO_TIME(60 * MOD(usuario_id * 3 + n, 14))) END,
  CASE estado WHEN 'permiso' THEN 'Cita médica con certificado' WHEN 'ausente' THEN 'No se presentó ni avisó' WHEN 'tarde' THEN 'Tráfico en la vía' END,
  1
FROM (
  SELECT h.usuario_id, h.turno_id, t.hora_inicio, t.hora_fin, d.n, CURDATE() - INTERVAL d.n DAY AS fecha,
    CASE WHEN MOD(h.usuario_id * 7 + d.n * 3, 17) = 0 THEN 'ausente'
         WHEN MOD(h.usuario_id * 5 + d.n * 11, 13) = 0 THEN 'permiso'
         WHEN MOD(h.usuario_id * 3 + d.n * 7, 6) = 0 THEN 'tarde'
         ELSE 'presente' END AS estado
  FROM horarios h
  JOIN turnos t ON t.id = h.turno_id
  JOIN (SELECT 1 n UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
        UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12) d
    ON WEEKDAY(CURDATE() - INTERVAL d.n DAY) + 1 = h.dia_semana
) x;

-- Hoy: entrada (y salida si su turno ya terminó) para quienes ya empezaron su turno (la administradora marca la suya desde el panel)
INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, hora_entrada, hora_salida, registrado_por)
SELECT h.usuario_id, CURDATE(), h.turno_id, IF(h.usuario_id = 5, 'tarde', 'presente'),
  LEAST(CURTIME(), IF(h.usuario_id = 5, ADDTIME(t.hora_inicio, '00:14:00'), SUBTIME(t.hora_inicio, SEC_TO_TIME(60 * MOD(h.usuario_id, 7))))),
  IF(CURTIME() > t.hora_fin, ADDTIME(t.hora_fin, SEC_TO_TIME(60 * MOD(h.usuario_id * 3, 11))), NULL), h.usuario_id
FROM horarios h JOIN turnos t ON t.id = h.turno_id
WHERE h.dia_semana = WEEKDAY(CURDATE()) + 1 AND t.hora_inicio <= CURTIME() AND h.usuario_id <> 1;

-- Vacaciones de Mónica la próxima semana
INSERT INTO asistencias (usuario_id, fecha, turno_id, estado, observacion, registrado_por) VALUES
(6, CURDATE() + INTERVAL 7 DAY, NULL, 'vacaciones', 'Vacaciones aprobadas', 1),
(6, CURDATE() + INTERVAL 8 DAY, NULL, 'vacaciones', 'Vacaciones aprobadas', 1);

-- ---------- Compras de ejemplo ----------
INSERT INTO compras (id, numero, usuario_id, subtotal, iva, total, metodo_pago, tarjeta_marca, tarjeta_ultimos4, banco, referencia_pago, estado, pasajero_nombre, pasajero_documento, pasajero_email, pasajero_telefono, fecha_viaje, notas, creado_en) VALUES
(1, 'BCF-000001', 10, 2500, 375, 2875, 'tarjeta', 'Visa', '4242', NULL, NULL, 'pagada', 'María José Cedeño', '0950000000', 'cliente@becefege.test', '0981234560', '2026-07-30', NULL, '2026-07-10 10:22:00'),
(2, 'BCF-000002', 11, 2780, 417, 3197, 'transferencia', NULL, NULL, 'Banco Pichincha', '483917', 'pagada', 'Jorge Mendoza', '0950734121', 'jorge.mendoza@correo.test', '0981235677', '2026-08-23', NULL, '2026-07-25 16:05:00'),
(3, 'BCF-000003', 12, 1679, 251.85, 1930.85, 'tarjeta', 'Visa', '1111', NULL, NULL, 'pagada', 'Gabriela Torres', '0951468242', 'gabriela.torres@correo.test', '0981236794', '2026-09-13', NULL, '2026-08-06 11:40:00'),
(4, 'BCF-000004', 13, 756, 113.4, 869.4, 'deposito', NULL, NULL, 'Produbanco', '491751', 'pagada', 'Luis Paredes', '0952202363', 'luis.paredes@correo.test', '0981237911', '2026-10-11', NULL, '2026-08-25 19:12:00'),
(5, 'BCF-000005', 10, 430, 64.5, 494.5, 'tarjeta', 'Visa', '4242', NULL, NULL, 'pagada', 'María José Cedeño', '0950000000', 'cliente@becefege.test', '0981234560', '2026-10-28', NULL, '2026-09-02 09:31:00'),
(6, 'BCF-000006', 14, 3300, 495, 3795, 'tarjeta', 'Mastercard', '4444', NULL, NULL, 'pagada', 'Valeria Zambrano', '0952936484', 'valeria.zambrano@correo.test', '0981239028', '2026-11-13', NULL, '2026-09-09 14:50:00'),
(7, 'BCF-000007', 15, 2890, 433.5, 3323.5, 'transferencia', NULL, NULL, 'Banco Guayaquil', '503502', 'anulada', 'Diego Castillo', '0953670605', 'diego.castillo@correo.test', '0981240145', '2026-12-14', NULL, '2026-10-01 12:15:00'),
(8, 'BCF-000008', 16, 855, 128.25, 983.25, 'tarjeta', 'Mastercard', '0005', NULL, NULL, 'pagada', 'Paula Villacís', '0954404726', 'paula.villacis@correo.test', '0981241262', '2026-11-04', NULL, '2026-10-12 17:44:00'),
(9, 'BCF-000009', 17, 3440, 516, 3956, 'tarjeta', 'Visa', '4242', NULL, NULL, 'pagada', 'Esteban Rivadeneira', '0955138847', 'esteban.riva@correo.test', '0981242379', '2026-11-29', NULL, '2026-10-28 08:58:00'),
(10, 'BCF-000010', 18, 556, 83.4, 639.4, 'deposito', NULL, NULL, 'Banco Pichincha', '515253', 'pagada', 'Camila Aguirre', '0955872968', 'camila.aguirre@correo.test', '0981243496', '2026-12-19', NULL, '2026-11-08 20:03:00'),
(11, 'BCF-000011', 19, 7920, 1188, 9108, 'tarjeta', 'Visa', '1111', NULL, NULL, 'pagada', 'Fernando Ochoa', '0956607089', 'fernando.ochoa@correo.test', '0981244613', '2027-01-09', NULL, '2026-11-20 15:27:00'),
(12, 'BCF-000012', 12, 420, 63, 483, 'tarjeta', 'Mastercard', '0005', NULL, NULL, 'pagada', 'Gabriela Torres', '0951468242', 'gabriela.torres@correo.test', '0981236794', CURDATE() + INTERVAL 10 DAY, NULL, NOW() - INTERVAL 5 DAY),
(13, 'BCF-000013', 20, 6900, 1035, 7935, 'transferencia', NULL, NULL, 'Banco del Pacífico', '527004', 'pendiente', 'Sofía Bajaña', '0957341210', 'sofia.bajana@correo.test', '0981245730', CURDATE() + INTERVAL 25 DAY, NULL, NOW() - INTERVAL 2 DAY),
(14, 'BCF-000014', 21, 1890, 283.5, 2173.5, 'tarjeta', 'Mastercard', '4444', NULL, NULL, 'pagada', 'Ricardo Moreira', '0958075331', 'ricardo.moreira@correo.test', '0981246847', CURDATE() + INTERVAL 18 DAY, NULL, NOW() - INTERVAL 26 HOUR),
(15, 'BCF-000015', 10, 198, 29.7, 227.7, 'deposito', NULL, NULL, 'Banco Guayaquil', '534838', 'pendiente', 'María José Cedeño', '0950000000', 'cliente@becefege.test', '0981234560', CURDATE() + INTERVAL 30 DAY, NULL, GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 200 MINUTE)),
(16, 'BCF-000016', 13, 810, 121.5, 931.5, 'tarjeta', 'Mastercard', '0005', NULL, NULL, 'pagada', 'Luis Paredes', '0952202363', 'luis.paredes@correo.test', '0981237911', CURDATE() + INTERVAL 45 DAY, NULL, GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 130 MINUTE)),
(17, 'BCF-000017', 22, 1780, 267, 2047, 'tarjeta', 'Visa', '4242', NULL, NULL, 'pagada', 'Martina Loor', '0958809452', 'martina.loor@correo.test', '0981247964', CURDATE() + INTERVAL 60 DAY, NULL, GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 50 MINUTE));

INSERT INTO compra_detalle (compra_id, paquete_id, descripcion, cantidad, precio_unitario, total) VALUES
(1, 1, 'Galápagos Esencial (5 días / 4 noches)', 2, 1250, 2500),
(2, 17, 'Cancún (5 días / 4 noches)', 2, 1390, 2780),
(3, 22, 'Cusco y Machu Picchu (6 días / 5 noches)', 1, 1480, 1480),
(3, 13, 'Quito Colonial (3 días / 2 noches)', 1, 199, 199),
(4, 7, 'Baños Aventura (3 días / 2 noches)', 4, 189, 756),
(5, 12, 'Cuenca Patrimonial (3 días / 2 noches)', 2, 215, 430),
(6, 18, 'Punta Cana (6 días / 5 noches)', 2, 1650, 3300),
(7, 30, 'Madrid y Barcelona (8 días / 7 noches)', 1, 2890, 2890),
(8, 4, 'Ruta del Spondylus (4 días / 3 noches)', 3, 285, 855),
(9, 23, 'Río de Janeiro (6 días / 5 noches)', 2, 1720, 3440),
(10, 3, 'Montañita Surf & Sol (3 días / 2 noches)', 2, 149, 298),
(10, 5, 'Salinas Express (2 días / 1 noche)', 2, 129, 258),
(11, 28, 'Miami y Orlando (7 días / 6 noches)', 4, 1980, 7920),
(12, 9, 'Cotopaxi y Quilotoa (3 días / 2 noches)', 2, 210, 420),
(13, 31, 'París y Roma (9 días / 8 noches)', 2, 3450, 6900),
(14, 2, 'Galápagos Aventura Isabela (7 días / 6 noches)', 1, 1890, 1890),
(15, 16, 'Guayaquil Histórico (2 días / 1 noche)', 2, 99, 198),
(16, 6, 'Manta, Montecristi y Playa Murciélago (3 días / 2 noches)', 2, 165, 330),
(16, 11, 'Cuyabeno Selva Amazónica (5 días / 4 noches)', 1, 480, 480),
(17, 19, 'Cartagena de Indias (4 días / 3 noches)', 2, 890, 1780);

-- ---------- Solicitudes de cancelación ----------
INSERT INTO solicitudes_cancelacion (compra_id, usuario_id, canal, motivo, detalle, porcentaje_reembolso, monto_reembolso, estado, respuesta, registrado_por, resuelto_por, creado_en, resuelto_en) VALUES
(7, 15, 'telefono', 'Cambio de planes', 'Llamó para cancelar porque no le aprobaron las vacaciones en el trabajo.', 100, 3323.5, 'aprobada', 'Reembolso total aprobado. Se devuelve por transferencia en 5 días hábiles.', 3, 1, '2026-10-03 10:40:00', '2026-10-03 16:05:00'),
(12, 12, 'web', 'Problemas de salud', 'Tuve una cirugía programada y no podré viajar en la fecha. Adjunto certificado si lo necesitan.', 50, 241.5, 'pendiente', NULL, 12, NULL, NOW() - INTERVAL 5 HOUR, NULL),
(14, 21, 'whatsapp', 'Cambio de planes', 'Escribió por WhatsApp pidiendo cancelar: se casa su hermana en esas fechas.', 100, 2173.5, 'pendiente', NULL, 3, NULL, NOW() - INTERVAL 2 HOUR, NULL),
(9, 17, 'correo', 'Encontró otra tarifa', 'Pidió cancelar por correo porque encontró un precio más bajo en otra agencia.', 0, 0, 'rechazada', 'Fuera de plazo: faltaban menos de 7 días para el viaje. Se ofreció cambio de fecha sin costo.', 3, 2, '2026-11-12 11:00:00', '2026-11-12 15:30:00');

-- ---------- Historial de compras ----------
INSERT INTO compra_eventos (compra_id, usuario_id, accion, detalle, creado_en) VALUES
(1, 10, 'creada', 'Pago con Visa terminada en 4242 aprobado.', '2026-07-10 10:22:00'),
(2, 11, 'creada', 'Compra registrada. Pago por transferencia bancaria pendiente de verificación.', '2026-07-25 16:05:00'),
(2, 2, 'pago_confirmado', 'Pago verificado en Banco Pichincha.', '2026-07-26 12:05:00'),
(3, 12, 'creada', 'Pago con Visa terminada en 1111 aprobado.', '2026-08-06 11:40:00'),
(4, 13, 'creada', 'Compra registrada. Pago por depósito bancario pendiente de verificación.', '2026-08-25 19:12:00'),
(4, 2, 'pago_confirmado', 'Pago verificado en Produbanco.', '2026-08-26 15:12:00'),
(5, 10, 'creada', 'Pago con Visa terminada en 4242 aprobado.', '2026-09-02 09:31:00'),
(6, 14, 'creada', 'Pago con Mastercard terminada en 4444 aprobado.', '2026-09-09 14:50:00'),
(7, 15, 'creada', 'Compra registrada. Pago por transferencia bancaria pendiente de verificación.', '2026-10-01 12:15:00'),
(7, 2, 'pago_confirmado', 'Pago verificado en Banco Guayaquil.', '2026-10-02 08:15:00'),
(8, 16, 'creada', 'Pago con Mastercard terminada en 0005 aprobado.', '2026-10-12 17:44:00'),
(9, 17, 'creada', 'Pago con Visa terminada en 4242 aprobado.', '2026-10-28 08:58:00'),
(10, 18, 'creada', 'Compra registrada. Pago por depósito bancario pendiente de verificación.', '2026-11-08 20:03:00'),
(10, 2, 'pago_confirmado', 'Pago verificado en Banco Pichincha.', '2026-11-09 16:03:00'),
(11, 19, 'creada', 'Pago con Visa terminada en 1111 aprobado.', '2026-11-20 15:27:00'),
(12, 12, 'creada', 'Pago con Mastercard terminada en 0005 aprobado.', NOW() - INTERVAL 5 DAY),
(13, 20, 'creada', 'Compra registrada. Pago por transferencia bancaria pendiente de verificación.', NOW() - INTERVAL 2 DAY),
(14, 21, 'creada', 'Pago con Mastercard terminada en 4444 aprobado.', NOW() - INTERVAL 26 HOUR),
(15, 10, 'creada', 'Compra registrada. Pago por depósito bancario pendiente de verificación.', GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 200 MINUTE)),
(16, 13, 'creada', 'Pago con Mastercard terminada en 0005 aprobado.', GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 130 MINUTE)),
(17, 22, 'creada', 'Pago con Visa terminada en 4242 aprobado.', GREATEST(CURDATE() + INTERVAL 5 MINUTE, NOW() - INTERVAL 50 MINUTE)),
(7, 3, 'solicitud', 'Solicitud de cancelación por teléfono: Cambio de planes.', '2026-10-03 10:40:00'),
(7, 1, 'anulada', 'Solicitud aprobada. Reembolso del 100%: 3.323,50 USD.', '2026-10-03 16:05:00'),
(9, 3, 'solicitud', 'Solicitud de cancelación por correo: Encontró otra tarifa.', '2026-11-12 11:00:00'),
(9, 2, 'solicitud_rechazada', 'Fuera de plazo: faltaban menos de 7 días para el viaje.', '2026-11-12 15:30:00'),
(12, 12, 'solicitud', 'Solicitud de cancelación desde la web: Problemas de salud.', NOW() - INTERVAL 5 HOUR),
(14, 3, 'solicitud', 'Solicitud de cancelación por WhatsApp: Cambio de planes.', NOW() - INTERVAL 2 HOUR);

-- ---------- Mensajes de contacto ----------
INSERT INTO mensajes_contacto (usuario_id, nombre, email, telefono, asunto, mensaje, leido, creado_en) VALUES
(NULL, 'Patricia Loor', 'patricia.loor@correo.test', '0987654321', 'Viaje a medida', 'Hola, somos un grupo de 12 personas y queremos ir a Galápagos en febrero. ¿Tienen tarifa de grupo?', 0, NOW() - INTERVAL 1 DAY),
(11, 'Jorge Mendoza', 'jorge.mendoza@correo.test', NULL, 'Estado de mi compra', 'Buenas tardes, quisiera confirmar si mi transferencia para Cancún ya fue verificada.', 1, '2026-07-26 10:02:00'),
(NULL, 'Roberto Chiriboga', 'roberto.ch@correo.test', '0991237788', 'Información de un paquete', '¿El paquete Cusco y Machu Picchu incluye el tren de regreso? Gracias.', 0, NOW() - INTERVAL 4 HOUR),
(NULL, 'Andrea Suárez', 'andrea.suarez@correo.test', NULL, 'Pagos y comprobantes', 'Necesito que el comprobante salga a nombre de mi empresa, ¿es posible?', 1, '2026-11-15 12:30:00');

