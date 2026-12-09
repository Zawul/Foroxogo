<?php
function fxObtenerEstadoUsuario(PDO $pdo, int $uid): array {
    $res = [
        'rol'              => 'usuario',
        'estado'           => 'activo',
        'silenciado_hasta' => null,
        'esta_suspendido'  => false,
        'esta_silenciado'  => false,
    ];

    if ($uid <= 0) {
        return $res;
    }

    try {
        $colsU = [];
        foreach ($pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll() as $c) {
            $colsU[$c['Field']] = true;
        }

        $campos = ['id'];
        if (isset($colsU['rol'])) $campos[] = 'rol';
        if (isset($colsU['estado'])) $campos[] = 'estado';
        if (isset($colsU['silenciado_hasta'])) $campos[] = 'silenciado_hasta';

        $stmt = $pdo->prepare("SELECT " . implode(', ', $campos) . " FROM usuarios WHERE id = :uid LIMIT 1");
        $stmt->execute(['uid' => $uid]);
        $row = $stmt->fetch();

        if ($row) {
            $res['rol'] = strtolower((string)($row['rol'] ?? 'usuario'));
            $estado = strtolower((string)($row['estado'] ?? 'activo'));
            $hasta = $row['silenciado_hasta'] ?? null;

            if ($estado === 'silenciado' && !empty($hasta) && strtotime((string)$hasta) <= time()) {
                $estado = 'activo';
                $hasta = null;
                $pdo->prepare("UPDATE usuarios SET estado = 'activo', silenciado_hasta = NULL WHERE id = :uid LIMIT 1")
                    ->execute(['uid' => $uid]);
            }

            $res['estado'] = $estado;
            $res['silenciado_hasta'] = $hasta;
            $res['esta_suspendido'] = ($estado === 'suspendido');
            $res['esta_silenciado'] = ($estado === 'silenciado');

            if (isset($_SESSION['usuario_activo']) && is_array($_SESSION['usuario_activo'])) {
                $_SESSION['usuario_activo']['rol'] = $res['rol'];
                $_SESSION['usuario_activo']['estado'] = $res['estado'];
            }
        }
    } catch (Throwable $e) {}

    return $res;
}

function fxForoEstaSuspendido(?array $foro): bool {
    if (!$foro) return false;
    $estado = strtolower(trim((string)($foro['estado'] ?? 'activo')));
    return in_array($estado, ['suspendido', 'cerrado'], true);
}

function fxForoIdEstaSuspendido(PDO $pdo, int $comunidadId): bool {
    if ($comunidadId <= 0) return false;
    try {
        $tieneEstado = (bool)$pdo->query("SHOW COLUMNS FROM comunidades LIKE 'estado'")->fetch();
        if (!$tieneEstado) return false;

        $stmt = $pdo->prepare("SELECT COALESCE(estado, 'activo') FROM comunidades WHERE id = :cid LIMIT 1");
        $stmt->execute(['cid' => $comunidadId]);
        $est = strtolower((string)$stmt->fetchColumn());
        return in_array($est, ['suspendido', 'cerrado'], true);
    } catch (Throwable $e) {
        return false;
    }
}

function fxCondicionForoVisible(PDO $pdo, string $alias = 'c'): string {
    try {
        $tieneEstado = (bool)$pdo->query("SHOW COLUMNS FROM comunidades LIKE 'estado'")->fetch();
        if ($tieneEstado) {
            return "COALESCE({$alias}.estado, 'activo') NOT IN ('suspendido', 'cerrado')";
        }
    } catch (Throwable $e) {}
    return "1 = 1";
}