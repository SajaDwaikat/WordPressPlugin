<?php
/**
 * Copy this file to config.php and fill in the values. Never commit config.php.
 */

return array(
	// From Google Cloud, Credentials, OAuth client ID of type "Web application".
	'client_id'     => '',
	'client_secret' => '',
	// The public address of this relay, no trailing slash. It must be listed as an
	// Authorized redirect URI in Google Cloud as: <public_url>/callback
	'public_url'    => 'https://relay.example.com',
	// A folder outside the web root where short lived values are kept.
	'storage'       => __DIR__ . '/../relay-data',
	// Only for tests: other Google addresses.
	'auth_url'      => 'https://accounts.google.com/o/oauth2/v2/auth',
	'token_url'     => 'https://oauth2.googleapis.com/token',
	'revoke_url'    => 'https://oauth2.googleapis.com/revoke',
	// Only for tests: allow plain http return addresses on localhost.
	'allow_local'   => false,
);
