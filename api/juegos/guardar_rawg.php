<?php
ob_start();
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

function responderJson(array $payload, int $status = 200): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJson(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

function httpGetRemoto(string $url, int $timeout = 6): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'ForoXogo/1.0',
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($res !== false && $code >= 200 && $code < 300) ? $res : null;
    }

    $ctx = stream_context_create([
        'http' => ['timeout' => $timeout, 'header' => "User-Agent: ForoXogo/1.0\r\n"],
        'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    return $res !== false ? $res : null;
}

function extraerBloqueEspanolRawg(string $texto): ?string {
    if (preg_match('/(?:^|\R)\s*Espa(?:ñ|n)ol\s*(?:\R|:)+\s*(.+)$/isu', $texto, $m)) {
        $es = trim($m[1]);
        if (mb_strlen($es, 'UTF-8') >= 40) {
            return $es;
        }
    }
    return null;
}

function traducirTextoAEspanol(string $texto): string {
    $texto = trim($texto);
    if ($texto === '') {
        return 'Descripción no disponible.';
    }

    $bloqueEs = extraerBloqueEspanolRawg($texto);
    if ($bloqueEs !== null) {
        return $bloqueEs;
    }

    $parrafos = preg_split('/\R+/', $texto) ?: [$texto];
    $bloques = [];
    $actual = '';

    foreach ($parrafos as $p) {
        $p = trim($p);
        if ($p === '') continue;

        if ($actual !== '' && (mb_strlen($actual, 'UTF-8') + mb_strlen($p, 'UTF-8') + 2) > 1200) {
            $bloques[] = $actual;
            $actual = $p;
        } else {
            $actual = $actual === '' ? $p : ($actual . "\n\n" . $p);
        }
    }
    if ($actual !== '') {
        $bloques[] = $actual;
    }

    $traducidos = [];
    foreach ($bloques as $bloque) {
        $url = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=auto&tl=es&dt=t&q=' . urlencode($bloque);
        $raw = httpGetRemoto($url, 6);
        if ($raw === null) {
            return $texto;
        }

        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json[0]) || !is_array($json[0])) {
            return $texto;
        }

        $parte = '';
        foreach ($json[0] as $segmento) {
            if (isset($segmento[0]) && is_string($segmento[0])) {
                $parte .= $segmento[0];
            }
        }
        $traducidos[] = trim($parte);
    }

    $resultado = trim(implode("\n\n", $traducidos));
    return $resultado !== '' ? $resultado : $texto;
}

function traducirCategoriaJuego(string $categoria): string {
    $mapa = [
        'action'                => 'Acción',
        'adventure'             => 'Aventura',
        'rpg'                   => 'RPG',
        'role-playing (rpg)'    => 'RPG',
        'strategy'              => 'Estrategia',
        'shooter'               => 'Shooter',
        'casual'                => 'Casual',
        'simulation'            => 'Simulación',
        'puzzle'                => 'Puzle',
        'arcade'                => 'Arcade',
        'platformer'            => 'Plataformas',
        'racing'                => 'Carreras',
        'massively multiplayer' => 'MMO',
        'sports'                => 'Deportes',
        'fighting'              => 'Lucha',
        'family'                => 'Familiar',
        'board games'           => 'Juegos de mesa',
        'educational'           => 'Educativo',
        'card'                  => 'Cartas',
        'indie'                 => 'Indie',
    ];

    $clave = mb_strtolower(trim($categoria), 'UTF-8');
    return $mapa[$clave] ?? ($categoria !== '' ? $categoria : 'General');
}

try {
    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $titulo = trim((string)($input['titulo'] ?? ''));
    $categoria = traducirCategoriaJuego((string)($input['categoria'] ?? 'General'));
    $descripcion = trim((string)($input['descripcion'] ?? ''));
    $imagen = trim((string)($input['imagen'] ?? ''));
    $fechaLanzamiento = trim((string)($input['fecha_lanzamiento'] ?? ''));

    if ($titulo === '') {
        responderJson(['ok' => false, 'error' => 'El título del juego es obligatorio.'], 400);
    }

    // 1. Comprobar si ya existe el juego en la BD
    $stmtCheck = $pdo->prepare("SELECT * FROM juegos WHERE LOWER(titulo) = LOWER(:t) LIMIT 1");
    $stmtCheck->execute(['t' => $titulo]);
    $existente = $stmtCheck->fetch();

    if ($existente) {
        responderJson([
            'ok'         => true,
            'ya_existia' => true,
            'juego'      => $existente,
        ]);
    }

    // 2. Inspeccionar columnas reales de la tabla juegos
    $colsInfo = [];
    foreach ($pdo->query("SHOW COLUMNS FROM juegos")->fetchAll() as $col) {
        $colsInfo[$col['Field']] = $col;
    }

    $categoria = mb_substr($categoria, 0, 60, 'UTF-8');
    $descripcion = traducirTextoAEspanol($descripcion);

    // 3. Descargar portada a local si es posible (sin bloquear el guardado si falla)
    $imagenFinal = 'img/default-game.jpg';
    if ($imagen !== '' && filter_var($imagen, FILTER_VALIDATE_URL)) {
        $dirAbs = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'juegos';
        if (!is_dir($dirAbs)) {
            @mkdir($dirAbs, 0775, true);
        }

        $ext = strtolower(pathinfo((string)parse_url($imagen, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $slugImg = preg_replace('/[^a-z0-9_-]/', '', strtolower(str_replace(' ', '-', $titulo)));
        $nombreArchivo = ($slugImg ?: 'juego') . '_' . uniqid() . '.' . $ext;
        $rutaAbs = $dirAbs . DIRECTORY_SEPARATOR . $nombreArchivo;

        $bytes = httpGetRemoto($imagen, 8);
        if ($bytes !== null && strlen($bytes) > 500 && @file_put_contents($rutaAbs, $bytes) !== false) {
            $imagenFinal = 'img/juegos/' . $nombreArchivo;
        } else {
            $imagenFinal = mb_substr($imagen, 0, 255, 'UTF-8');
        }
    }

    $fechaSql = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaLanzamiento) ? $fechaLanzamiento : null;

    // 4. Montar el INSERT solo con las columnas existentes
    $datosInsert = [];
    if (isset($colsInfo['titulo'])) {
        $datosInsert['titulo'] = mb_substr($titulo, 0, 100, 'UTF-8');
    }
    if (isset($colsInfo['categoria'])) {
        $datosInsert['categoria'] = $categoria;
    }
    if (isset($colsInfo['descripcion'])) {
        $datosInsert['descripcion'] = $descripcion;
    }
    if (isset($colsInfo['imagen'])) {
        $datosInsert['imagen'] = $imagenFinal;
    }
    if (isset($colsInfo['fecha_lanzamiento'])) {
        if ($fechaSql !== null) {
            $datosInsert['fecha_lanzamiento'] = $fechaSql;
        } elseif (($colsInfo['fecha_lanzamiento']['Null'] ?? 'YES') === 'YES') {
            $datosInsert['fecha_lanzamiento'] = null;
        } elseif ($colsInfo['fecha_lanzamiento']['Default'] === null) {
            $datosInsert['fecha_lanzamiento'] = date('Y-m-d');
        }
    }
    if (isset($colsInfo['slug'])) {
        $slugBase = trim((string)preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($titulo, 'UTF-8')), '-');
        $datosInsert['slug'] = ($slugBase ?: 'juego') . '-' . substr(uniqid(), -4);
    }

    // Rellenar cualquier otra columna NOT NULL sin valor por defecto
    foreach ($colsInfo as $campo => $meta) {
        if (array_key_exists($campo, $datosInsert)) continue;
        if (str_contains(strtolower((string)$meta['Extra']), 'auto_increment')) continue;
        if (($meta['Null'] ?? 'YES') === 'NO' && $meta['Default'] === null) {
            $tipo = strtolower((string)$meta['Type']);
            if (preg_match('/int|decimal|float|double/', $tipo)) {
                $datosInsert[$campo] = 0;
            } elseif (str_contains($tipo, 'datetime') || str_contains($tipo, 'timestamp')) {
                $datosInsert[$campo] = date('Y-m-d H:i:s');
            } elseif (str_contains($tipo, 'date')) {
                $datosInsert[$campo] = date('Y-m-d');
            } else {
                $datosInsert[$campo] = '';
            }
        }
    }

    $columnasSql = implode(', ', array_keys($datosInsert));
    $placeholdersSql = implode(', ', array_map(fn($c) => ':' . $c, array_keys($datosInsert)));

    $stmtIns = $pdo->prepare("INSERT INTO juegos ({$columnasSql}) VALUES ({$placeholdersSql})");
    $stmtIns->execute($datosInsert);

    $nuevoId = (int)$pdo->lastInsertId();

    $stmtNuevo = $pdo->prepare("SELECT * FROM juegos WHERE id = :id LIMIT 1");
    $stmtNuevo->execute(['id' => $nuevoId]);
    $juegoGuardado = $stmtNuevo->fetch() ?: array_merge(['id' => $nuevoId], $datosInsert);

    responderJson([
        'ok'         => true,
        'ya_existia' => false,
        'juego'      => $juegoGuardado,
    ]);
} catch (Throwable $e) {
    responderJson([
        'ok'    => false,
        'error' => 'Error al guardar el juego en la BD: ' . $e->getMessage(),
    ], 500);
}