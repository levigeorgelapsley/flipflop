<?php
declare(strict_types=1);

/*
 * Signed links for email confirmation and account setup: no token table is needed.
 * A link carries what it is for, the user, an expiry time and a fingerprint of the account's
 * current state, signed with the app secret (config/config.php). Once the account changes
 * (confirmed, or a password set) the fingerprint no longer matches, so each link works once.
 */

function account_fingerprint(array $user): string
{
    return substr(hash('sha256', $user['status'] . '|' . ($user['password'] ?? '') . '|' . $user['email']), 0, 16);
}

function sign_link_token(string $purpose, array $user, int $ttlSeconds): string
{
    $payload = rtrim(strtr(base64_encode(json_encode(['p' => $purpose, 'u' => (int) $user['user_id'], 'e' => time() + $ttlSeconds, 'f' => account_fingerprint($user)])), '+/', '-_'), '=');
    return $payload . '.' . link_signature($payload);
}

/** The user the token is for, or null if it is forged, expired, for another purpose, or already used. */
function read_link_token(string $purpose, string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 2 || !hash_equals(link_signature($parts[0]), $parts[1])) {
        return null;
    }
    $data = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/')), true);
    if (!is_array($data) || ($data['p'] ?? '') !== $purpose || (int) ($data['e'] ?? 0) < time()) {
        return null;
    }
    $user = q_row('SELECT * FROM users WHERE user_id = ?', [(int) ($data['u'] ?? 0)]);
    if (!$user || !hash_equals(account_fingerprint($user), (string) ($data['f'] ?? ''))) {
        return null;
    }
    return $user;
}

function link_signature(string $payload): string
{
    $secret = (string) (config('app')['secret'] ?? '');
    if (strlen($secret) < 32) {
        throw new RuntimeException('config/config.php has no app secret. Run: php bin/install.php');
    }
    return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '=');
}
