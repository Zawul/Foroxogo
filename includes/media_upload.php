<?php

define('FOROXOGO_MAX_IMG_BYTES', 5 * 1024 * 1024);   // 5 MB
define('FOROXOGO_MAX_VID_BYTES', 50 * 1024 * 1024);  // 50 MB

function normalizarListaArchivos(array $fileInput): array {
    if (!isset($fileInput['name'])) {
        return [];
    }

    if (!is_array($fileInput['name'])) {
        return [$fileInput];
    }

    $lista = [];
    $total = count($fileInput['name']);
    for ($i = 0; $i < $total; $i++) {
        $lista[] = [
            'name'     => $fileInput['name'][$i] ?? '',
            'type'     => $fileInput['type'][$i] ?? '',
            'tmp_name' => $fileInput['tmp_name'][$i] ?? '',
            'error'    => $fileInput['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $fileInput['size'][$i] ?? 0,
        ];
    }
    return $lista;
}

function procesarSubidaMultimedia(array $fileInput, string $subcarpeta = 'publicaciones', int $maxArchivos = 6): array {
    $subcarpeta = preg_replace('/[^a-zA-Z0-9_-]/', '', $subcarpeta) ?: 'publicaciones';
    $archivosRaw = normalizarListaArchivos($fileInput);

    $archivosActivos = [];
    foreach ($archivosRaw as $f) {
        $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        $nombre = trim((string)($f['name'] ?? ''));
        if ($err === UPLOAD_ERR_NO_FILE && $nombre === '') {
            continue;
        }
        $archivosActivos[] = $f;
    }

    if (empty($archivosActivos)) {
        return ['ok' => true, 'archivos' => []];
    }

    if (count($archivosActivos) > $maxArchivos) {
        return [
            'ok'    => false,
            'error' => "Solo puedes adjuntar un máximo de {$maxArchivos} archivo(s).",
        ];
    }

    $mimeImagen = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mimeVideo = [
        'video/mp4'  => 'mp4',
        'video/webm' => 'webm',
    ];

    $dirBaseRel = 'img/' . $subcarpeta;
    $dirBaseAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . $subcarpeta;

    if (!is_dir($dirBaseAbs) && !mkdir($dirBaseAbs, 0775, true) && !is_dir($dirBaseAbs)) {
        return [
            'ok'    => false,
            'error' => 'No se pudo crear la carpeta de subida en el servidor.',
        ];
    }

    $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
    $guardados = [];

    foreach ($archivosActivos as $f) {
        $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        $nombreOrig = (string)($f['name'] ?? 'archivo');

        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return [
                'ok'    => false,
                'error' => "El archivo \"{$nombreOrig}\" supera el peso máximo permitido por el servidor.",
            ];
        }

        if ($err !== UPLOAD_ERR_OK) {
            return [
                'ok'    => false,
                'error' => "Error al subir \"{$nombreOrig}\" (código {$err}).",
            ];
        }

        $tmpName = (string)($f['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return [
                'ok'    => false,
                'error' => "No se recibió correctamente el archivo \"{$nombreOrig}\".",
            ];
        }

        $size = (int)($f['size'] ?? 0);
        if ($size <= 0) {
            return [
                'ok'    => false,
                'error' => "El archivo \"{$nombreOrig}\" está vacío.",
            ];
        }

        $mimeDetectado = $finfo ? (string)$finfo->file($tmpName) : (string)($f['type'] ?? '');
        $tipoMedia = null;
        $ext = null;

        if (isset($mimeImagen[$mimeDetectado])) {
            $tipoMedia = 'imagen';
            $ext = $mimeImagen[$mimeDetectado];
        } elseif (isset($mimeVideo[$mimeDetectado])) {
            $tipoMedia = 'video';
            $ext = $mimeVideo[$mimeDetectado];
        } else {
            return [
                'ok'    => false,
                'error' => "Formato no permitido en \"{$nombreOrig}\". Solo se admiten imágenes (JPG, PNG, WEBP, GIF) y vídeos (MP4, WEBM).",
            ];
        }

        if ($tipoMedia === 'imagen' && $size > FOROXOGO_MAX_IMG_BYTES) {
            $mb = number_format($size / (1024 * 1024), 2);
            return [
                'ok'    => false,
                'error' => "La imagen \"{$nombreOrig}\" pesa {$mb} MB y supera el límite máximo de 5 MB.",
            ];
        }

        if ($tipoMedia === 'video' && $size > FOROXOGO_MAX_VID_BYTES) {
            $mb = number_format($size / (1024 * 1024), 2);
            return [
                'ok'    => false,
                'error' => "El vídeo \"{$nombreOrig}\" pesa {$mb} MB y supera el límite máximo de 50 MB.",
            ];
        }

        $nombreUnico = bin2hex(random_bytes(10)) . '_' . time() . '.' . $ext;
        $rutaRel = $dirBaseRel . '/' . $nombreUnico;
        $rutaAbs = $dirBaseAbs . DIRECTORY_SEPARATOR . $nombreUnico;

        if (!move_uploaded_file($tmpName, $rutaAbs)) {
            return [
                'ok'    => false,
                'error' => "No se pudo guardar \"{$nombreOrig}\" en el servidor.",
            ];
        }

        $guardados[] = [
            'ruta'            => $rutaRel,
            'nombre_original' => $nombreOrig,
            'tipo'            => $tipoMedia,
            'duracion_seg'    => $tipoMedia === 'video' ? 42 : null,
            'orden'           => count($guardados) + 1,
        ];
    }

    return ['ok' => true, 'archivos' => $guardados];
}