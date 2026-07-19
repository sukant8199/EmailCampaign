<?php

function redirect(string $url): never { header('Location: ' . $url); exit; }
function e(?string $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function dd($data): never { echo '<pre>'; print_r($data); echo '</pre>'; die(); }

function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    if (!hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419); exit('Invalid or expired form. Please try again.');
    }
}
function flash(string $key, ?string $value = null): ?string {
    if ($value !== null) { $_SESSION['_flash'][$key] = $value; return null; }
    $message = $_SESSION['_flash'][$key] ?? null; unset($_SESSION['_flash'][$key]); return $message;
}

function app_encryption_key(): string {
    $configured = $_ENV['APP_ENCRYPTION_KEY'] ?? '';
    if ($configured !== '') return hash('sha256', $configured, true);
    $path = dirname(__DIR__, 2) . '/storage/.app-encryption-key';
    if (!file_exists($path)) file_put_contents($path, base64_encode(random_bytes(32)), LOCK_EX);
    $key = trim((string) file_get_contents($path));
    if ($key === '') throw new RuntimeException('Unable to create the application encryption key.');
    return hash('sha256', $key, true);
}
function encrypt_secret(string $plain): string {
    $iv = random_bytes(16); $key = app_encryption_key();
    $ciphertext = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) throw new RuntimeException('Unable to encrypt sender credentials.');
    return base64_encode($iv . hash_hmac('sha256', $iv . $ciphertext, $key, true) . $ciphertext);
}
function decrypt_secret(string $encoded): string {
    $data = base64_decode($encoded, true); $key = app_encryption_key();
    if ($data === false || strlen($data) < 49) throw new RuntimeException('Invalid saved sender credentials.');
    $iv = substr($data, 0, 16); $mac = substr($data, 16, 32); $ciphertext = substr($data, 48);
    if (!hash_equals($mac, hash_hmac('sha256', $iv . $ciphertext, $key, true))) throw new RuntimeException('Saved sender credentials cannot be verified.');
    $plain = openssl_decrypt($ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($plain === false) throw new RuntimeException('Unable to decrypt saved sender credentials.');
    return $plain;
}
