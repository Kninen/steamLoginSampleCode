<?php

declare(strict_types=1);

/**
 * Steam configuration.
 *
 * STEAM_API_KEY (optional)
 * - From env STEAM_API_KEY, or from include/steamconfig.local.php (add to .gitignore), or empty.
 * - Get a key at https://steamcommunity.com/dev/apikey. Do not commit keys to version control.
 *
 * STEAM_OPENID_REALM (required for localhost)
 * - From env STEAM_OPENID_REALM, or from steamconfig.local.php, or empty.
 * - For local dev with a tunnel (e.g. ngrok), set to your public URL with no trailing slash.
 */
$local = __DIR__ . '/steamconfig.local.php';
if (file_exists($local)) {
    require $local;
}
if (!defined('STEAM_API_KEY')) {
    define('STEAM_API_KEY', getenv('STEAM_API_KEY') !== false ? getenv('STEAM_API_KEY') : '');
}
if (!defined('STEAM_OPENID_REALM')) {
    define('STEAM_OPENID_REALM', getenv('STEAM_OPENID_REALM') !== false ? getenv('STEAM_OPENID_REALM') : '');
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax',
    ]);
}
