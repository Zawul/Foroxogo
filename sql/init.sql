CREATE DATABASE IF NOT EXISTS foroxogo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE foroxogo;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    correo VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    avatar VARCHAR(255) NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS juegos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(100) NOT NULL,
    categoria VARCHAR(60) NOT NULL,
    descripcion TEXT,
    imagen VARCHAR(255) DEFAULT 'img/default-game.jpg',
    fecha_lanzamiento DATE NULL
);

CREATE TABLE IF NOT EXISTS publicaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    juego_id INT NOT NULL,
    titulo VARCHAR(180) NOT NULL,
    contenido TEXT NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (juego_id) REFERENCES juegos(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS comentarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacion_id INT NOT NULL,
    usuario_id INT NOT NULL,
    parent_comment_id INT NULL,
    contenido TEXT NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publicacion_id) REFERENCES publicaciones(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_comment_id) REFERENCES comentarios(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS votos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacion_id INT NOT NULL,
    usuario_id INT NOT NULL,
    tipo TINYINT NOT NULL,
    UNIQUE KEY unique_voto (publicacion_id, usuario_id),
    FOREIGN KEY (publicacion_id) REFERENCES publicaciones(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

-- Usuarios de prueba (contraseña para ambos: 123456)
INSERT INTO usuarios (usuario, correo, password) VALUES
('BraisGamer', 'brais@foroxogo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
('ElenaRPG', 'elena@foroxogo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT INTO juegos (titulo, categoria, descripcion, imagen) VALUES
('Elden Ring', 'Action RPG', 'Explora las Tierras Intermedias en esta obra maestra de mundo abierto.', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co4jni.webp'),
('Baldur''s Gate 3', 'RPG / Estrategia', 'Reúne a tu grupo y regresa a los Reinos Olvidados.', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co670h.webp'),
('Hollow Knight', 'Metroidvania', 'Desciende a Hallownest, un vasto reino en ruinas de insectos y héroes.', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co1rgi.webp'),
('Cyberpunk 2077', 'Sci-Fi RPG', 'Adéntrate en Night City, una megalópolis obsesionada con el poder y el glamour.', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co7497.webp');

INSERT INTO publicaciones (usuario_id, juego_id, titulo, contenido) VALUES
(1, 1, '¿Mejor build de destreza/sangrado para Shadow of the Erdtree?', 'Estoy preparando mi personaje para entrar al DLC y dudo entre Ríos de Sangre o doble Uchigatana. ¿Qué recomendáis?'),
(2, 2, 'Mi primera partida en Modo Honor: consejos antes del Acto 2', 'Acabo de limpiar el campamento goblin sin perder a nadie. ¿Algún jefe opcional que deba evitar a toda costa en las Tierras Malditas?'),
(1, 1, 'El diseño de niveles de Leyndell sigue siendo insuperable', 'Después de más de 200 horas, sigo descubriendo atajos y tejados nuevos en la capital real.');

INSERT INTO comentarios (publicacion_id, usuario_id, parent_comment_id, contenido) VALUES
(1, 2, NULL, 'Doble Uchigatana con afinidad oculta escala brutal con Arcano.'),
(1, 1, 1, '¡Gracias! Probaré esa combinación antes de entrar al DLC.');

INSERT INTO votos (publicacion_id, usuario_id, tipo) VALUES
(1, 1, 1), (1, 2, 1),
(2, 2, 1),
(3, 1, 1);