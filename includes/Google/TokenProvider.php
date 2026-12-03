<?php
/**
 * A way to get permission to read the owner's Search Console data.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Every way of connecting to Google (a service account now, "Sign in with Google" later) ends in an access token.
 * The rest of the plugin only asks this interface, so a new way of connecting changes nothing else.
 */
interface TokenProvider {

	/**
	 * A valid access token, or an empty string when there is none.
	 *
	 * @param string $error Filled with a short reason when the token could not be obtained: auth or network.
	 * @return string
	 */
	public function token( string &$error ): string;
}
