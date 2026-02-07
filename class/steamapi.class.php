<?php

if (!defined('STEAM_API_KEY')) {
    require_once __DIR__ . '/../include/steamconfig.php';
}

/**
 * Steam Web API wrapper. Requires STEAM_API_KEY.
 *
 * User info (one call):
 *   getPlayerSummary($steamid)  – name, avatar, url, realname, status, last online, member since, visibility
 *
 * Extra data (each is one API call; depends on profile visibility):
 *   getOwnedGames($steamid)           – all games owned + playtime
 *   getRecentlyPlayedGames($steamid)  – recently played (last 2 weeks)
 *   getFriendList($steamid)           – list of friend Steam IDs
 *
 * Single field (legacy):
 *   getUserInfo($steamid, 'personaname'|'avatarfull'|'profileurl'|…)  – one field from GetPlayerSummaries
 */
class SteamAPI
{
    /** @var int HTTP timeout in seconds for Steam API calls */
    private const API_TIMEOUT = 10;

    /** Allowed fields for GetPlayerSummaries (whitelist to avoid injection) */
    private const ALLOWED_FIELDS = [
        'steamid', 'communityvisibilitystate', 'profilestate', 'personaname',
        'lastlogoff', 'profileurl', 'avatar', 'avatarmedium', 'avatarfull',
        'personastate', 'realname', 'primaryclanid', 'timecreated', 'personastateflags',
    ];

    /**
     * Validate Steam ID (64-bit, 17 digits, starts with 7656).
     */
    public static function isValidSteamId(?string $steamid): bool
    {
        return $steamid !== null
            && $steamid !== ''
            && preg_match('/^7656\d{13}$/', $steamid) === 1;
    }

    /**
     * Fetch one profile field. Prefer getPlayerSummary() to avoid multiple API calls.
     */
    public function getUserInfo($steamid = null, $userdetails = null)
    {
        $apiKey = defined('STEAM_API_KEY') ? STEAM_API_KEY : '';
        if ($apiKey === '' || !self::isValidSteamId($steamid) || !in_array($userdetails, self::ALLOWED_FIELDS, true)) {
            return '';
        }

        $url = 'https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2/?key=' . rawurlencode($apiKey) . '&format=json&steamids=' . rawurlencode($steamid);
        $jsondata = $this->fetchUrl($url);
        if ($jsondata === null) {
            return '';
        }

        $result = json_decode($jsondata);
        if ($result === null || empty($result->response->players[0])) {
            return '';
        }
        $player = $result->response->players[0];
        return $player->$userdetails ?? '';
    }

    /** Persona state: 0 Offline, 1 Online, 2 Busy, 3 Away, 4 Snooze, 5 Looking to trade, 6 Looking to play */
    private const PERSONA_STATE_LABELS = [
        0 => 'Offline',
        1 => 'Online',
        2 => 'Busy',
        3 => 'Away',
        4 => 'Snooze',
        5 => 'Looking to trade',
        6 => 'Looking to play',
    ];

    /** Profile visibility: 1 Private, 2 Friends only, 3 Friends of Friends, 4 Users Only, 5 Public */
    private const VISIBILITY_LABELS = [
        1 => 'Private',
        2 => 'Friends only',
        3 => 'Friends of Friends',
        4 => 'Users only',
        5 => 'Public',
    ];

    /**
     * Fetch full profile summary in one API call.
     * Returns array with: name, avatar, url, realname, personastate, personastate_label,
     * lastlogoff, timecreated, visibility, visibility_label, avatarmedium, avatar (small).
     * Any field may be null if not provided by Steam.
     */
    public function getPlayerSummary(?string $steamid): ?array
    {
        $apiKey = defined('STEAM_API_KEY') ? STEAM_API_KEY : '';
        if ($apiKey === '' || !self::isValidSteamId($steamid)) {
            return null;
        }

        $url = 'https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2/?key=' . rawurlencode($apiKey) . '&format=json&steamids=' . rawurlencode($steamid);
        $jsondata = $this->fetchUrl($url);
        if ($jsondata === null) {
            return null;
        }

        $result = json_decode($jsondata);
        if ($result === null || empty($result->response->players[0])) {
            return null;
        }

        $p   = $result->response->players[0];
        $state = isset($p->personastate) ? (int) $p->personastate : null;
        $vis   = isset($p->communityvisibilitystate) ? (int) $p->communityvisibilitystate : null;

        return [
            'name'               => $p->personaname ?? null,
            'realname'           => $p->realname ?? null,
            'avatar'             => $p->avatarfull ?? null,
            'avatarmedium'       => $p->avatarmedium ?? null,
            'avatarsmall'        => $p->avatar ?? null,
            'url'                => $p->profileurl ?? null,
            'personastate'       => $state,
            'personastate_label' => $state !== null ? (self::PERSONA_STATE_LABELS[$state] ?? 'Unknown') : null,
            'lastlogoff'         => isset($p->lastlogoff) ? (int) $p->lastlogoff : null,
            'timecreated'        => isset($p->timecreated) ? (int) $p->timecreated : null,
            'visibility'         => $vis,
            'visibility_label'   => $vis !== null ? (self::VISIBILITY_LABELS[$vis] ?? 'Unknown') : null,
            'profilestate'       => isset($p->profilestate) ? (int) $p->profilestate : null,
        ];
    }

    /**
     * Get games owned by the user (requires public profile / owned games visible).
     * Returns array of ['appid' => int, 'name' => string, 'playtime_forever' => minutes] or null.
     */
    public function getOwnedGames(?string $steamid, bool $includeFree = true): ?array
    {
        $apiKey = defined('STEAM_API_KEY') ? STEAM_API_KEY : '';
        if ($apiKey === '' || !self::isValidSteamId($steamid)) {
            return null;
        }

        $url = 'https://api.steampowered.com/IPlayerService/GetOwnedGames/v1/?key=' . rawurlencode($apiKey)
            . '&steamid=' . rawurlencode($steamid)
            . '&include_played_free_games=' . ($includeFree ? '1' : '0')
            . '&format=json';
        $jsondata = $this->fetchUrl($url);
        if ($jsondata === null) {
            return null;
        }

        $result = json_decode($jsondata);
        if ($result === null || empty($result->response->games)) {
            return [];
        }

        $out = [];
        foreach ($result->response->games as $g) {
            $out[] = [
                'appid'            => (int) $g->appid,
                'name'             => $g->name ?? null,
                'playtime_forever'  => isset($g->playtime_forever) ? (int) $g->playtime_forever : 0,
                'playtime_2weeks'   => isset($g->playtime_2weeks) ? (int) $g->playtime_2weeks : null,
                'img_icon_url'      => $g->img_icon_url ?? null,
                'img_logo_url'      => $g->img_logo_url ?? null,
            ];
        }
        return $out;
    }

    /**
     * Get recently played games (last 2 weeks).
     * Returns array of ['appid', 'name', 'playtime_2weeks', 'playtime_forever'] or null.
     */
    public function getRecentlyPlayedGames(?string $steamid): ?array
    {
        $apiKey = defined('STEAM_API_KEY') ? STEAM_API_KEY : '';
        if ($apiKey === '' || !self::isValidSteamId($steamid)) {
            return null;
        }

        $url = 'https://api.steampowered.com/IPlayerService/GetRecentlyPlayedGames/v1/?key=' . rawurlencode($apiKey)
            . '&steamid=' . rawurlencode($steamid) . '&format=json';
        $jsondata = $this->fetchUrl($url);
        if ($jsondata === null) {
            return null;
        }

        $result = json_decode($jsondata);
        if ($result === null || empty($result->response->games)) {
            return [];
        }

        $out = [];
        foreach ($result->response->games as $g) {
            $out[] = [
                'appid'             => (int) $g->appid,
                'name'              => $g->name ?? null,
                'playtime_2weeks'   => isset($g->playtime_2weeks) ? (int) $g->playtime_2weeks : 0,
                'playtime_forever'  => isset($g->playtime_forever) ? (int) $g->playtime_forever : 0,
                'img_icon_url'      => $g->img_icon_url ?? null,
                'img_logo_url'      => $g->img_logo_url ?? null,
            ];
        }
        return $out;
    }

    /**
     * Get friend list (requires public profile). Returns array of Steam IDs or null.
     */
    public function getFriendList(?string $steamid): ?array
    {
        $apiKey = defined('STEAM_API_KEY') ? STEAM_API_KEY : '';
        if ($apiKey === '' || !self::isValidSteamId($steamid)) {
            return null;
        }

        $url = 'https://api.steampowered.com/ISteamUser/GetFriendList/v1/?key=' . rawurlencode($apiKey)
            . '&steamid=' . rawurlencode($steamid) . '&relationship=friend&format=json';
        $jsondata = $this->fetchUrl($url);
        if ($jsondata === null) {
            return null;
        }

        $result = json_decode($jsondata);
        if ($result === null || !isset($result->friendslist, $result->friendslist->friends) || empty($result->friendslist->friends)) {
            return [];
        }

        $out = [];
        foreach ($result->friendslist->friends as $f) {
            $out[] = $f->steamid;
        }
        return $out;
    }

    /**
     * HTTP GET with timeout (avoids hanging if Steam is slow).
     */
    private function fetchUrl(string $url): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => self::API_TIMEOUT,
                'ignore_errors' => true,
            ],
        ]);
        $data = @file_get_contents($url, false, $ctx);
        return $data !== false ? $data : null;
    }
}
