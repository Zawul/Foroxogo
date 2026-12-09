CREATE DATABASE IF NOT EXISTS `foroxogos`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `foroxogos`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- Tabla: usuarios
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario` varchar(50) NOT NULL,
  `correo` varchar(120) NOT NULL,
  `PASSWORD` varchar(255) NOT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `fecha_registro` timestamp NULL DEFAULT current_timestamp(),
  `mostrar_comunidades_perfil` tinyint(1) NOT NULL DEFAULT 1,
  `mostrar_insignias_perfil` tinyint(1) NOT NULL DEFAULT 1,
  `rol` enum('usuario','moderador','admin') NOT NULL DEFAULT 'usuario',
  `estado` enum('activo','silenciado','suspendido') NOT NULL DEFAULT 'activo',
  `silenciado_hasta` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `usuario` (`usuario`),
  UNIQUE KEY `correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: juegos
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `juegos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titulo` varchar(100) NOT NULL,
  `categoria` varchar(60) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `imagen` varchar(255) DEFAULT 'img/default-game.jpg',
  `fecha_lanzamiento` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: juegos_seguidos
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `juegos_seguidos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `juego_id` int(11) NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_juego` (`usuario_id`, `juego_id`),
  KEY `idx_js_usuario` (`usuario_id`),
  KEY `idx_js_juego` (`juego_id`),
  CONSTRAINT `fk_js_juego` FOREIGN KEY (`juego_id`) REFERENCES `juegos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_js_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: comunidades
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunidades` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `juego_id` int(11) DEFAULT NULL,
  `slug` varchar(60) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `etiqueta` varchar(40) NOT NULL DEFAULT 'General',
  `icono` varchar(10) NOT NULL DEFAULT 'FX',
  `icono_color` varchar(20) NOT NULL DEFAULT '#8B5CF6',
  `banner_color` varchar(20) NOT NULL DEFAULT '#0f3d44',
  `es_privada` tinyint(1) NOT NULL DEFAULT 0,
  `creador_id` int(11) NOT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `requiere_aprobacion_inicial` tinyint(1) NOT NULL DEFAULT 0,
  `icono_img` varchar(255) DEFAULT NULL,
  `portada_img` varchar(255) DEFAULT NULL,
  `privacidad` enum('publico','restringido','privado') NOT NULL DEFAULT 'publico',
  `revisar_primeros_posts` tinyint(1) NOT NULL DEFAULT 1,
  `permitir_media` tinyint(1) NOT NULL DEFAULT 1,
  `etiquetas_json` text DEFAULT NULL,
  `estado` enum('activo','en_revision','suspendido','cerrado') NOT NULL DEFAULT 'activo',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `fk_comunidades_creador` (`creador_id`),
  KEY `idx_com_juego` (`juego_id`),
  CONSTRAINT `fk_com_juego` FOREIGN KEY (`juego_id`) REFERENCES `juegos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comunidades_creador` FOREIGN KEY (`creador_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: comunidad_miembros
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunidad_miembros` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `comunidad_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `rol` enum('creador','moderador','miembro') NOT NULL DEFAULT 'miembro',
  `visible_en_perfil` tinyint(1) NOT NULL DEFAULT 1,
  `silenciado_hasta` datetime DEFAULT NULL,
  `expulsado` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_union` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comunidad_usuario` (`comunidad_id`, `usuario_id`),
  KEY `fk_miembros_usuario` (`usuario_id`),
  CONSTRAINT `fk_miembros_comunidad` FOREIGN KEY (`comunidad_id`) REFERENCES `comunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_miembros_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: comunidad_normas
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunidad_normas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `comunidad_id` int(11) NOT NULL,
  `orden_num` int(11) NOT NULL DEFAULT 1,
  `texto` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_normas_comunidad` (`comunidad_id`),
  CONSTRAINT `fk_normas_comunidad` FOREIGN KEY (`comunidad_id`) REFERENCES `comunidades` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: comunidad_solicitudes
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunidad_solicitudes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `comunidad_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `estado` enum('pendiente','aceptada','rechazada') NOT NULL DEFAULT 'pendiente',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_com_sol_usuario` (`comunidad_id`, `usuario_id`),
  KEY `idx_com_sol_estado` (`comunidad_id`, `estado`),
  KEY `fk_sol_usuario` (`usuario_id`),
  CONSTRAINT `fk_sol_comunidad` FOREIGN KEY (`comunidad_id`) REFERENCES `comunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sol_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: publicaciones
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `publicaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `juego_id` int(11) DEFAULT NULL,
  `comunidad_id` int(11) DEFAULT NULL,
  `tipo_contenido` varchar(30) DEFAULT 'Discusión',
  `etiqueta_foro` varchar(40) DEFAULT NULL,
  `titulo` varchar(180) NOT NULL,
  `contenido` text NOT NULL,
  `spoiler` tinyint(1) NOT NULL DEFAULT 0,
  `fecha` timestamp NULL DEFAULT current_timestamp(),
  `fijada` tinyint(1) NOT NULL DEFAULT 0,
  `comentarios_bloqueados` tinyint(1) NOT NULL DEFAULT 0,
  `estado_moderacion` varchar(30) NOT NULL DEFAULT 'aprobada',
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `juego_id` (`juego_id`),
  KEY `fk_publicaciones_comunidad` (`comunidad_id`),
  CONSTRAINT `fk_publicaciones_comunidad` FOREIGN KEY (`comunidad_id`) REFERENCES `comunidades` (`id`) ON DELETE SET NULL,
  CONSTRAINT `publicaciones_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `publicaciones_ibfk_2` FOREIGN KEY (`juego_id`) REFERENCES `juegos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: publicacion_media
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `publicacion_media` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `publicacion_id` int(11) NOT NULL,
  `ruta` varchar(255) NOT NULL,
  `nombre_original` varchar(255) NOT NULL,
  `tipo` enum('imagen','video') NOT NULL,
  `duracion_seg` int(11) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pub_media` (`publicacion_id`, `orden`),
  CONSTRAINT `fk_pub_media_post` FOREIGN KEY (`publicacion_id`) REFERENCES `publicaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: comentarios
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comentarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `publicacion_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `padre_id` int(11) DEFAULT NULL,
  `parent_comment_id` int(11) DEFAULT NULL,
  `contenido` text NOT NULL,
  `fecha` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `publicacion_id` (`publicacion_id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `parent_comment_id` (`parent_comment_id`),
  KEY `idx_com_padre` (`padre_id`),
  CONSTRAINT `comentarios_ibfk_1` FOREIGN KEY (`publicacion_id`) REFERENCES `publicaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comentarios_ibfk_2` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comentarios_ibfk_3` FOREIGN KEY (`parent_comment_id`) REFERENCES `comentarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_com_padre` FOREIGN KEY (`padre_id`) REFERENCES `comentarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: comentario_media
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comentario_media` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `comentario_id` int(11) NOT NULL,
  `ruta` varchar(255) NOT NULL,
  `tipo` enum('imagen','video') NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_com_media` (`comentario_id`),
  CONSTRAINT `fk_com_media_com` FOREIGN KEY (`comentario_id`) REFERENCES `comentarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: votos
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `votos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `publicacion_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `tipo` tinyint(4) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_voto` (`publicacion_id`, `usuario_id`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `votos_ibfk_1` FOREIGN KEY (`publicacion_id`) REFERENCES `publicaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `votos_ibfk_2` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: comunidad_reportes
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunidad_reportes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `publicacion_id` int(11) NOT NULL,
  `comunidad_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) NOT NULL,
  `motivo` varchar(255) NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'pendiente',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reporte_pub` (`publicacion_id`),
  KEY `idx_reporte_com` (`comunidad_id`),
  KEY `fk_rep_usr` (`usuario_id`),
  CONSTRAINT `fk_rep_pub` FOREIGN KEY (`publicacion_id`) REFERENCES `publicaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rep_usr` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: reportes
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reportes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `comunidad_id` int(11) NOT NULL,
  `publicacion_id` int(11) DEFAULT NULL,
  `comentario_id` int(11) DEFAULT NULL,
  `reportado_por` int(11) NOT NULL,
  `motivo` varchar(80) NOT NULL,
  `detalle` varchar(255) DEFAULT NULL,
  `estado` enum('pendiente','resuelto','descartado') NOT NULL DEFAULT 'pendiente',
  `fecha_reporte` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_reportes_comunidad` (`comunidad_id`),
  KEY `fk_reportes_publicacion` (`publicacion_id`),
  KEY `fk_reportes_comentario` (`comentario_id`),
  KEY `fk_reportes_usuario` (`reportado_por`),
  CONSTRAINT `fk_reportes_comentario` FOREIGN KEY (`comentario_id`) REFERENCES `comentarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reportes_comunidad` FOREIGN KEY (`comunidad_id`) REFERENCES `comunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reportes_publicacion` FOREIGN KEY (`publicacion_id`) REFERENCES `publicaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reportes_usuario` FOREIGN KEY (`reportado_por`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Tabla: admin_registro
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_registro` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL,
  `accion` varchar(80) NOT NULL,
  `tipo_objetivo` enum('usuario','foro','publicacion','reporte','sistema') NOT NULL DEFAULT 'sistema',
  `objetivo_id` int(11) DEFAULT NULL,
  `detalle` varchar(255) NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_admin_reg_fecha` (`creado_en`),
  KEY `idx_admin_reg_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Datos iniciales mínimos (Administrador + Juegos base)
-- Contraseña de ejemplo para admin: admin123 (hasheada con bcrypt)
-- --------------------------------------------------------
INSERT INTO `usuarios` (`id`, `usuario`, `correo`, `PASSWORD`, `bio`, `rol`, `estado`) VALUES
(1, 'admin', 'admin@foroxogos.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrador principal de ForoXogos.', 'admin', 'activo');

INSERT INTO `juegos` (`id`, `titulo`, `categoria`, `descripcion`, `imagen`, `fecha_lanzamiento`) VALUES
(1, 'Elden Ring', 'RPG', 'RPG de acción y fantasía oscura desarrollado por FromSoftware.', 'img/default-game.jpg', '2022-02-25'),
(2, 'Baldur''s Gate 3', 'RPG', 'RPG táctico basado en Dungeons & Dragons.', 'img/default-game.jpg', '2023-08-03'),
(3, 'Cyberpunk 2077', 'RPG', 'RPG de mundo abierto ambientado en Night City.', 'img/default-game.jpg', '2020-12-10'),
(4, 'Counter-Strike 2', 'Shooter', 'Shooter táctico competitivo por equipos.', 'img/default-game.jpg', '2023-09-27'),
(5, 'Minecraft', 'Sandbox', 'Juego sandbox de construcción, exploración y supervivencia.', 'img/default-game.jpg', '2011-11-18'),
(6, 'Hades', 'Roguelike', 'Roguelike de acción ambientado en el inframundo griego.', 'img/default-game.jpg', '2020-09-17');

SET FOREIGN_KEY_CHECKS = 1;