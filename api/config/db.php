<?php
$host = 'localhost';
$db   = 'foroxogo';
$user = 'root';
$pass = '';

$dsn = "mysql:host={$host};dbname={$db};charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Error de conexión con la base de datos: " . htmlspecialchars($e->getMessage()));
}

if (!function_exists('tiempoRelativo')) {
    function tiempoRelativo(string $fechaSql): string {
        $timestamp = strtotime($fechaSql);
        $diferencia = time() - $timestamp;

        if ($diferencia < 60) return "hace un momento";
        if ($diferencia < 3600) return "hace " . floor($diferencia / 60) . " min";
        if ($diferencia < 86400) return "hace " . floor($diferencia / 3600) . " h";
        if ($diferencia < 604800) return "hace " . floor($diferencia / 86400) . " días";
        return date("d/m/Y", $timestamp);
    }
}