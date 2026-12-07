<?php

function aduin_auth_secret(): ?string {
    global $ADUIN;
    $secret = (string)($ADUIN['auth_secret'] ?? '');
    return strlen($secret) >= 32 ? $secret : null;
}

function aduin_base64url_encode(string $value): string {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function aduin_base64url_decode(string $value) {
    $value = strtr($value, '-_', '+/');
    $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
    return base64_decode($value, true);
}

function aduin_buat_access_token(int $idUser, string $role): ?string {
    $secret = aduin_auth_secret();
    if ($secret === null) {
        error_log('[ADUIN] ADUIN_AUTH_SECRET belum diatur; token notifikasi tidak diterbitkan.');
        return null;
    }

    $header = aduin_base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload = aduin_base64url_encode(json_encode([
        'sub' => $idUser,
        'role' => $role,
        'iat' => time(),
        'exp' => time() + (7 * 24 * 60 * 60),
    ]));
    $signingInput = $header . '.' . $payload;
    $signature = aduin_base64url_encode(hash_hmac('sha256', $signingInput, $secret, true));

    return $signingInput . '.' . $signature;
}

function aduin_user_dari_access_token(PDO $pdo): array {
    $secret = aduin_auth_secret();
    if ($secret === null) {
        json_response(null, 'Autentikasi notifikasi belum dikonfigurasi.', 503);
    }

    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($authorization === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        $authorization = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (!preg_match('/^Bearer\s+([A-Za-z0-9._-]+)$/i', $authorization, $matches)) {
        json_response(null, 'Sesi tidak valid. Silakan masuk kembali.', 401);
    }

    $parts = explode('.', $matches[1]);
    if (count($parts) !== 3) {
        json_response(null, 'Token akses tidak valid.', 401);
    }
    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $headerJson = aduin_base64url_decode($encodedHeader);
    $payloadJson = aduin_base64url_decode($encodedPayload);
    $signature = aduin_base64url_decode($encodedSignature);
    if ($headerJson === false || $payloadJson === false || $signature === false) {
        json_response(null, 'Token akses tidak valid.', 401);
    }

    $header = json_decode($headerJson, true);
    $payload = json_decode($payloadJson, true);
    $expected = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $secret, true);
    if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256'
        || !is_array($payload) || !hash_equals($expected, $signature)) {
        json_response(null, 'Token akses tidak valid.', 401);
    }

    $idUser = filter_var($payload['sub'] ?? null, FILTER_VALIDATE_INT);
    $waktuKedaluwarsa = filter_var($payload['exp'] ?? null, FILTER_VALIDATE_INT);
    $waktuTerbit = filter_var($payload['iat'] ?? null, FILTER_VALIDATE_INT);
    $role = $payload['role'] ?? null;
    if (!$idUser || $idUser <= 0 || !$waktuKedaluwarsa || !$waktuTerbit
        || $waktuKedaluwarsa <= time() || $waktuTerbit > time() + 60
        || !is_string($role) || !in_array($role, ['mahasiswa', 'dosen', 'sekjur', 'teknisi'], true)) {
        json_response(null, 'Token akses kedaluwarsa atau tidak valid.', 401);
    }

    $stmt = $pdo->prepare('SELECT role FROM users WHERE id_user = :id');
    $stmt->execute([':id' => $idUser]);
    $roleAktual = $stmt->fetchColumn();
    if ($roleAktual === false || $roleAktual !== $role) {
        json_response(null, 'Sesi tidak valid. Silakan masuk kembali.', 401);
    }

    return ['id_user' => (int)$idUser, 'role' => $role];
}
