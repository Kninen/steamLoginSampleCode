<?php

if(session_id() == '') {
	session_start();
}

include(__DIR__ . '/openid.php');

class SteamAuth
{

	private $OpenID;
	private $OnLoginCallback;
	private $OnLoginFailedCallback;
	private $OnLogoutCallback;

	public $SteamID;

	public function __construct($Server = 'DEFAULT')
	{
		if ($Server === 'DEFAULT') {
			$Server = $_SERVER['SERVER_NAME'] ?? 'localhost';
		}
		$this->OpenID = new LightOpenID($Server);
		$this->OpenID->identity = 'http://steamcommunity.com/openid';
		$this->OpenID->verify_peer = true;

		$this->OnLoginCallback = function(){};
		$this->OnLoginFailedCallback = function(){};
		$this->OnLogoutCallback = function(){};
	}

	public function __call($closure, $args)
	{
	        return call_user_func_array($this->$closure, $args);
	}

	public function Init()
	{
		if($this->loggedIn())
		{
			$this->SteamID = $_SESSION['steamid'];
			return;
		}

		if($this->OpenID->mode == 'cancel')
		{

			$this->OnLoginFailedCallback();

		}
		else if($this->OpenID->mode)
		{
			if($this->OpenID->validate())
			{
				$this->SteamID = basename($this->OpenID->identity);
				session_regenerate_id(true);
				$_SESSION['steamid'] = $this->SteamID;
				$this->OnLoginCallback($this->SteamID);
			}
			else
			{
				$this->OnLoginFailedCallback();
			}
		}
	}

	public function loggedIn()
	{
		return isset($_SESSION['steamid']) && preg_match('/^7656\d{13}$/', (string) $_SESSION['steamid']) === 1;
	}

	public function RedirectLogin()
	{
		header("Location: " . $this->GetLoginURL());
	}

	public function GetLoginURL()
	{
		return $this->OpenID->authUrl();
	}

	public function logout()
	{
		$this->OnLogoutCallback($this->SteamID);

		$_SESSION = [];
		if (ini_get('session.use_cookies')) {
			$p = session_get_cookie_params();
			setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], (bool) $p['secure'], $p['httponly']);
		}
		session_destroy();

		$path = isset($_SERVER['REQUEST_URI']) ? strtok($_SERVER['REQUEST_URI'], '?') : '/';
		$path = str_replace(["\r", "\n"], '', $path);
		if (defined('STEAM_OPENID_REALM') && STEAM_OPENID_REALM !== '') {
			$parsed = parse_url(STEAM_OPENID_REALM);
			$scheme = $parsed['scheme'] ?? 'https';
			$host   = isset($parsed['host']) ? $parsed['host'] : '';
			if ($host !== '') {
				$host = str_replace(["\r", "\n"], '', $host);
				$url = rtrim(STEAM_OPENID_REALM, '/') . $path;
				header('Location: ' . $url);
				exit;
			}
		}
		$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
		$host   = str_replace(["\r", "\n"], '', $_SERVER['HTTP_HOST'] ?? 'localhost');
		header('Location: ' . $scheme . '://' . $host . $path);
		exit;
	}

	public function SetOnLoginCallback($OnLoginCallback)
	{
		$this->OnLoginCallback = $OnLoginCallback;
	}

	public function SetOnLogoutCallback($OnLogoutCallback)
	{
		$this->OnLogoutCallback = $OnLogoutCallback;
	}

	public function SetOnLoginFailedCallback($OnLoginFailedCallback)
	{	
		$this->OnLoginFailedCallback = $OnLoginFailedCallback;
	}
}

?>
