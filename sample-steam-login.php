<?php

declare(strict_types=1);

/**
 * Steam login demo using SteamAuth (OpenID) and optional SteamAPI for profile details.
 * - Login does NOT require a Steam API key.
 * - To show name/avatar after login, set STEAM_API_KEY in include/steamconfig.php
 *   (get one at https://steamcommunity.com/dev/apikey).
 */

require_once __DIR__ . '/include/steamconfig.php';
require_once __DIR__ . '/SteamAuth/SteamAuth.class.php';
require_once __DIR__ . '/class/steamapi.class.php';

$openIdHost = (defined('STEAM_OPENID_REALM') && STEAM_OPENID_REALM !== '')
    ? STEAM_OPENID_REALM
    : ($_SERVER['HTTP_HOST'] ?? 'localhost');
$steamAuth = new SteamAuth($openIdHost);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout']) && $_POST['logout'] === '1') {
    $steamAuth->logout();
    exit;
}

$steamAuth->Init();

$loggedIn = $steamAuth->loggedIn();
$steamId  = $loggedIn ? $steamAuth->SteamID : null;

if ($loggedIn && isset($_GET['openid_mode'])) {
    if (defined('STEAM_OPENID_REALM') && STEAM_OPENID_REALM !== '') {
        $parsed = parse_url(STEAM_OPENID_REALM);
        $scheme = $parsed['scheme'] ?? 'https';
        $host   = $parsed['host'] ?? '';
        if ($host === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        }
    } else {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    }
    $host = str_replace(["\r", "\n"], '', $host);
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $path = str_replace(["\r", "\n"], '', $path);
    header('Location: ' . $scheme . '://' . $host . $path);
    exit;
}

$profile   = null;
$recentGames = [];
if ($loggedIn && $steamId && defined('STEAM_API_KEY') && STEAM_API_KEY !== '') {
    try {
        $api          = new SteamAPI();
        $profile      = $api->getPlayerSummary($steamId);
        $recentGames  = $api->getRecentlyPlayedGames($steamId) ?? [];
    } catch (Throwable $e) {
        $profile = ['error' => 'Unable to load profile.'];
    }
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format Unix timestamp as "Member since Month YYYY" or "Last online X ago" */
function formatSteamDate(?int $ts, bool $memberSince = false): string
{
    if ($ts === null || $ts <= 0) {
        return '';
    }
    if ($memberSince) {
        return 'Member since ' . date('M Y', $ts);
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Last online just now';
    }
    if ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return 'Last online ' . $m . ' min' . ($m !== 1 ? 's' : '') . ' ago';
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return 'Last online ' . $h . ' hour' . ($h !== 1 ? 's' : '') . ' ago';
    }
    if ($diff < 604800) {
        $d = (int) floor($diff / 86400);
        return 'Last online ' . $d . ' day' . ($d !== 1 ? 's' : '') . ' ago';
    }
    return 'Last online ' . date('M j, Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Steam Login Demo</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            margin: 0;
            padding: 2rem;
            background: #1b2838;
            color: #c7d5e0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .card {
            background: #2a475e;
            border-radius: 8px;
            padding: 2rem;
            max-width: 420px;
            width: 100%;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }
        .meta {
            font-size: 0.85rem;
            color: #8f98a0;
            margin: 0.25rem 0;
        }
        .meta span { margin: 0 0.5rem; }
        .status-badge {
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        .status-online { background: #4e7c2c; color: #b0e36c; }
        .status-offline { background: #5c5c5c; color: #c7d5e0; }
        .status-away { background: #7c6c2c; color: #e6d68a; }
        .recent-section { text-align: left; margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #1b2838; }
        .recent-section h3 { font-size: 0.95rem; color: #66c0f4; margin: 0 0 0.5rem 0; }
        .recent-games { list-style: none; padding: 0; margin: 0; font-size: 0.85rem; }
        .recent-games li { padding: 0.35rem 0; border-bottom: 1px solid rgba(0,0,0,0.2); display: flex; align-items: center; gap: 0.5rem; }
        .recent-games li:last-child { border-bottom: none; }
        .recent-games .playtime { color: #8f98a0; margin-left: auto; }
        h1 {
            margin: 0 0 1rem 0;
            font-size: 1.5rem;
            color: #66c0f4;
        }
        .avatar {
            width: 184px;
            height: 184px;
            border-radius: 8px;
            margin: 0 auto 1rem auto;
            display: block;
            background: #1b2838;
        }
        .steam-id {
            font-family: ui-monospace, monospace;
            font-size: 0.9rem;
            color: #8f98a0;
            margin-bottom: 1rem;
            word-break: break-all;
        }
        .name {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #fff;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: linear-gradient(180deg, #75b022 5%, #588a1b 95%);
            color: #fff;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            margin: 0.25rem;
        }
        .btn:hover {
            background: linear-gradient(180deg, #8ed629 5%, #6aa621 95%);
        }
        .btn.outline {
            background: transparent;
            border: 2px solid #66c0f4;
            color: #66c0f4;
        }
        .btn.outline:hover {
            background: rgba(102, 192, 244, 0.2);
        }
        .note {
            font-size: 0.85rem;
            color: #8f98a0;
            margin-top: 1.5rem;
        }
        .note a { color: #66c0f4; }
        .error { color: #a34f4f; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Steam Login Demo</h1>

        <?php if ($loggedIn && $steamId): ?>
            <?php if ($profile && isset($profile['error'])): ?>
                <p class="error">Profile error: <?php echo h($profile['error']); ?></p>
            <?php endif; ?>

            <?php if ($profile && !empty($profile['avatar'])): ?>
                <img class="avatar" src="<?php echo h($profile['avatar']); ?>" alt="Avatar">
            <?php endif; ?>

            <?php if ($profile && !empty($profile['name'])): ?>
                <p class="name"><?php echo h($profile['name']); ?></p>
            <?php endif; ?>

            <?php if ($profile && !empty($profile['realname']) && $profile['realname'] !== ($profile['name'] ?? '')): ?>
                <p class="meta"><?php echo h($profile['realname']); ?></p>
            <?php endif; ?>

            <?php if ($profile && isset($profile['personastate_label'])): ?>
                <?php
                $state = $profile['personastate'] ?? 0;
                $class = $state === 1 ? 'status-online' : ($state >= 2 && $state <= 6 ? 'status-away' : 'status-offline');
                ?>
                <p><span class="status-badge <?php echo h($class); ?>"><?php echo h($profile['personastate_label']); ?></span></p>
            <?php endif; ?>

            <?php if ($profile && !empty($profile['timecreated'])): ?>
                <p class="meta"><?php echo h(formatSteamDate($profile['timecreated'], true)); ?></p>
            <?php endif; ?>

            <?php if ($profile && !empty($profile['lastlogoff'])): ?>
                <p class="meta"><?php echo h(formatSteamDate($profile['lastlogoff'], false)); ?></p>
            <?php endif; ?>

            <?php if ($profile && isset($profile['visibility_label'])): ?>
                <p class="meta">Profile: <?php echo h($profile['visibility_label']); ?></p>
            <?php endif; ?>

            <p class="steam-id">Steam ID: <?php echo h($steamId); ?></p>

            <?php if ($profile && !empty($profile['url'])): ?>
                <p><a href="<?php echo h($profile['url']); ?>" class="btn" target="_blank" rel="noopener">View profile</a></p>
            <?php endif; ?>

            <?php if (!empty($recentGames)): ?>
                <div class="recent-section">
                    <h3>Recently played</h3>
                    <ul class="recent-games">
                        <?php foreach (array_slice($recentGames, 0, 5) as $game): ?>
                            <li>
                                <?php if (!empty($game['img_icon_url'])): ?>
                                    <img src="https://media.steampowered.com/steamcommunity/public/images/apps/<?php echo (int)$game['appid']; ?>/<?php echo h($game['img_icon_url'] ?? ''); ?>.jpg" alt="" width="32" height="32" style="border-radius:4px;">
                                <?php endif; ?>
                                <span><?php echo h($game['name'] ?? 'Unknown'); ?></span>
                                <span class="playtime"><?php echo (int)($game['playtime_2weeks'] ?? 0); ?> min</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <p>
                <form method="post" action="" style="display:inline">
                    <input type="hidden" name="logout" value="1">
                    <button type="submit" class="btn outline">Log out</button>
                </form>
            </p>

        <?php else: ?>
            <p>Sign in with your Steam account.</p>
            <p>
                <a href="<?php echo h($steamAuth->GetLoginURL()); ?>" class="btn">Login with Steam</a>
            </p>
        <?php endif; ?>

        <p class="note">
            Login uses Steam OpenID (no API key required). To show name and avatar, add a Steam Web API key in <code>include/steamconfig.php</code> — get one at <a href="https://steamcommunity.com/dev/apikey" target="_blank" rel="noopener">steamcommunity.com/dev/apikey</a>.
        </p>
    </div>
</body>
</html>
