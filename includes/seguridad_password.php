<?php
/**
 * =========================================================================
 * 1. CONTRASEÑAS (Hash unidireccional con sal aleatoria)
 * =========================================================================
 */

function fxHashearPassword(string $passwordPlano): string {
    return password_hash($passwordPlano, PASSWORD_DEFAULT);
}

function fxVerificarPassword(string $passwordPlano, string $hashAlmacenado): bool {
    if ($passwordPlano === '' || $hashAlmacenado === '') {
        return false;
    }
    return password_verify($passwordPlano, $hashAlmacenado);
}

function fxPasswordNecesitaRehash(string $hashAlmacenado): bool {
    return password_needs_rehash($hashAlmacenado, PASSWORD_DEFAULT);
}

/**
 * =========================================================================
 * 2. OTROS DATOS SENSIBLES (Cifrado reversible autenticado AES-256-GCM)
 * =========================================================================
 * Configura FX_CLAVE_CIFRADO en variables de entorno o en un archivo privado
 * fuera del acceso web (ej. 32+ bytes aleatorios en base64 o hex).
 */
function fxObtenerClaveCifrado(): string {
    $raw = getenv('FX_CLAVE_CIFRADO') ?: '';
    if ($raw === '' && defined('FX_CLAVE_CIFRADO')) {
        $raw = (string)FX_CLAVE_CIFRADO;
    }

    if ($raw !== '') {
        if (str_starts_with($raw, 'base64:')) {
            $dec = base64_decode(substr($raw, 7), true);
            if ($dec !== false && strlen($dec) >= 16) {
                return hash('sha256', $dec, true);
            }
        }
        return hash('sha256', $raw, true);
    }

    // Respaldo de desarrollo local si aún no definiste FX_CLAVE_CIFRADO
    $fallback = __DIR__ . '|' . php_uname('n') . '|foroxogo_dev_key';
    return hash('sha256', $fallback, true);
}

/**
 * Cifra un dato sensible (ej. token o dato privado) y devuelve un texto seguro para BD.
 */
function fxCifrarDatoSensible(string $textoPlano): string {
    if ($textoPlano === '') {
        return '';
    }

    $clave = fxObtenerClaveCifrado();
    $ivLen = openssl_cipher_iv_length('aes-256-gcm');
    $iv = random_bytes($ivLen);
    $tag = '';

    $cifrado = openssl_encrypt(
        $textoPlano,
        'aes-256-gcm',
        $clave,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($cifrado === false) {
        throw new RuntimeException('No se pudo cifrar el dato sensible.');
    }

    return 'enc1:' . base64_encode($iv . $tag . $cifrado);
}

/**
 * Descifra un valor generado por fxCifrarDatoSensible().
 */
function fxDescifrarDatoSensible(string $payload): string {
    if ($payload === '') {
        return '';
    }

    if (!str_starts_with($payload, 'enc1:')) {
        return $payload;
    }

    $raw = base64_decode(substr($payload, 5), true);
    if ($raw === false) {
        return '';
    }

    $clave = fxObtenerClaveCifrado();
    $ivLen = openssl_cipher_iv_length('aes-256-gcm');
    $tagLen = 16;

    if (strlen($raw) <= ($ivLen + $tagLen)) {
        return '';
    }

    $iv = substr($raw, 0, $ivLen);
    $tag = substr($raw, $ivLen, $tagLen);
    $cifrado = substr($raw, $ivLen + $tagLen);

    $descifrado = openssl_decrypt(
        $cifrado,
        'aes-256-gcm',
        $clave,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $descifrado === false ? '' : $descifrado;
}