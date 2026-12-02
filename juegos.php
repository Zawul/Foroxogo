<?php
session_start();
require_once 'api/config/db.php';

$stmtJuegos = $pdo->query("
    SELECT j.id, j.titulo, j.categoria, j.descripcion, j.imagen, COUNT(p.id) AS total_publicaciones
    FROM juegos j
    LEFT JOIN publicaciones p ON p.juego_id = j.id
    GROUP BY j.id
    ORDER BY total_publicaciones DESC, j.titulo ASC
");
$juegos = $stmtJuegos->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Juegos - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 1100px; margin: 0 auto; padding: 30px 20px;">
        <h1 style="font-size: 1.8rem; margin: 0 0 24px 0;">🎮 Catálogo de Juegos</h1>

        <div class="games-grid" id="juegos-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 20px;">
            <?php foreach ($juegos as $juego): ?>
                <article class="game-card" onclick="window.location.href='juego.php?id=<?= (int)$juego['id'] ?>'" style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; overflow: hidden; cursor: pointer; transition: transform 0.15s ease;">
                    <div class="game-image" style="height: 165px; background-color: #141722;">
                        <img src="<?= htmlspecialchars($juego['imagen']) ?>" alt="<?= htmlspecialchars($juego['titulo']) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="game-info" style="padding: 15px;">
                        <span style="font-size: 0.8rem; color: #06B6D4; font-weight: 600;"><?= htmlspecialchars($juego['categoria']) ?></span>
                        <h3 style="margin: 6px 0; font-size: 1.1rem;"><?= htmlspecialchars($juego['titulo']) ?></h3>
                        <p style="font-size: 0.85rem; color: #94A3B8; margin-bottom: 10px; line-height: 1.4;"><?= htmlspecialchars($juego['descripcion']) ?></p>
                        <span style="font-size: 0.8rem; color: #8B5CF6; font-weight: 600;"><?= (int)$juego['total_publicaciones'] ?> publicaciones</span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <p id="no-games-msg" style="display: none; color: #94A3B8; text-align: center; padding: 30px;">
            No se encontraron juegos que coincidan con la búsqueda.
        </p>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
</body>
</html>