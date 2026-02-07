# Steam Login Sample (PHP)

**Author:** Kaninen

A minimal PHP sample for **Steam login via OpenID** and optional **Steam Web API** integration. Users sign in with their Steam account; you can optionally display profile data (name, avatar, recent games) using a Steam API key.

## Features

- **Steam OpenID login** – No API key required. Users are redirected to Steam to sign in and return with a verified Steam ID.
- **Optional Steam Web API** – With an API key you can fetch profile summary (name, avatar, profile URL, last online, member since), recently played games, owned games, and friend list.
- **Session-based** – Logged-in state stored in PHP session; logout via POST to prevent CSRF.
- **Clean callback URL** – After Steam redirects back, the sample redirects again to strip `openid.*` query parameters from the URL.
- **Local dev support** – Use `STEAM_OPENID_REALM` (e.g. your ngrok URL) because Steam does not accept `localhost` as a return URL.

## Requirements

- **PHP 7.4+** (or 8.x) with:
  - Sessions enabled
  - **cURL** or **HTTP/HTTPS stream wrappers** (for OpenID and Steam API)
- A **public URL** for the OpenID return (Steam rejects `localhost`). For local development, use a tunnel (e.g. [ngrok](https://ngrok.com/)).

## Project structure

```
steamLoginSampleCode/
├── sample-steam-login.php   # Entry point: login UI, logout, profile display
├── include/
│   ├── steamconfig.php      # Loads config; defines STEAM_API_KEY, STEAM_OPENID_REALM
│   ├── steamconfig.local.php.example   # Example – copy to steamconfig.local.php
│   └── steamconfig.local.php           # Your keys (gitignored; create from example)
├── class/
│   └── steamapi.class.php   # Steam Web API wrapper (player summary, games, friends)
├── SteamAuth/
│   ├── SteamAuth.class.php  # Steam OpenID auth wrapper
│   └── openid.php           # LightOpenID library
├── README.md
├── LICENSE
└── .gitignore
```

- **`include/`** – Configuration. `steamconfig.php` loads `steamconfig.local.php` if present, then falls back to environment variables.
- **`class/`** – Project code. `SteamAPI` talks to the Steam Web API (requires `STEAM_API_KEY`).
- **`SteamAuth/`** – OpenID + Steam auth. Used only for login; no API key needed.

## Setup

1. **Clone or download** the repo into your web root (e.g. XAMPP `htdocs`).

2. **Create local config** (do not commit secrets):
   ```bash
   cp include/steamconfig.local.php.example include/steamconfig.local.php
   ```
   Edit `include/steamconfig.local.php`:
   - **`STEAM_API_KEY`** (optional) – Get a key at [steamcommunity.com/dev/apikey](https://steamcommunity.com/dev/apikey). Leave empty if you only need login (no profile/games).
   - **`STEAM_OPENID_REALM`** (required for local dev) – Your public URL with no trailing slash, e.g. `https://abc123.ngrok.io`. Steam does not accept `localhost` as the return URL.

3. **Run behind a public URL**  
   For local development, expose your app with a tunnel (e.g. ngrok) and set `STEAM_OPENID_REALM` to that URL.

4. **Open in browser**  
   Visit your site (e.g. `https://your-ngrok-url.ngrok.io/steamLoginSampleCode/sample-steam-login.php`). Click “Login with Steam”, sign in on Steam, and you’ll be redirected back. If `STEAM_API_KEY` is set, the page will show profile and recent games.

## Configuration

| Constant              | Source (priority)        | Description |
|-----------------------|---------------------------|-------------|
| `STEAM_API_KEY`       | `steamconfig.local.php` → env `STEAM_API_KEY` | Steam Web API key. Optional; needed only for profile/games/friends. |
| `STEAM_OPENID_REALM`  | `steamconfig.local.php` → env `STEAM_OPENID_REALM` | Public realm URL (no trailing slash). Required when not using a real domain (e.g. use ngrok URL for local dev). |

`include/steamconfig.local.php` is in `.gitignore`; never commit API keys.

## Usage in your own app

- **Login only**  
  Require `include/steamconfig.php` and `SteamAuth/SteamAuth.class.php`. Use `SteamAuth` to init and check `loggedIn()` / `SteamID`. No API key needed.

- **Login + profile data**  
  Also require `class/steamapi.class.php`, set `STEAM_API_KEY`, then use `SteamAPI::getPlayerSummary($steamId)`, `getRecentlyPlayedGames()`, `getOwnedGames()`, or `getFriendList()` as needed.

## License

MIT. See [LICENSE](LICENSE).
