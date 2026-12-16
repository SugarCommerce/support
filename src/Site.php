<?php
/**
 * The site, as words, and where it is.
 *
 * @package   SugarCommerce\Support
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Support;

/**
 * WordPress keeps the site's title the way it keeps a post's title, ready
 * for a web page: "Tom & Jerry" is stored as `Tom &amp; Jerry`. That is
 * right in HTML and wrong everywhere else -- an email subject, a From
 * name, a CSV cell, a field handed to a payment provider -- where it reads
 * `&amp;`. Every one of those places used to decode it by hand, and the
 * ones that forgot sent the entity.
 *
 * And its host, read off `home_url()` in one place, with one rule for
 * whether an address is the site's own.
 *
 * @since 1.0.0
 */
final class Site {

	/**
	 * The site's title as plain text: decoded, trimmed.
	 *
	 * For HTML, escape it as any other text (`esc_html()`, `esc_attr()`):
	 * they encode it once again, as it was stored.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty for a site with no title.
	 */
	public static function name(): string {
		return trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	/**
	 * The site's host, lower case: `shop.example.com`.
	 *
	 * As `home_url()` has it, `www.` and all -- for a footer, a file name,
	 * a note to a payment provider of which site sent it.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty when the home address has no host.
	 */
	public static function host(): string {
		return self::host_of( home_url() );
	}

	/**
	 * Whether an address is on this site.
	 *
	 * Its host is the site's, by same_host()'s rule: case and a leading
	 * `www.` aside. An address with no host -- a path, an empty string --
	 * is not called the site's: this answers for a whole address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url The address.
	 *
	 * @return bool
	 */
	public static function is_own_url( string $url ): bool {
		return self::same_host( $url, home_url() );
	}

	/**
	 * Whether two addresses are on the same host.
	 *
	 * Case aside, the brackets round an IPv6 address aside, and a leading
	 * `www.` aside: `https://www.example.com/kits/` and `http://EXAMPLE.com`
	 * are the same site, as one served at both, the one sending visitors to
	 * the other, is. A subdomain is not: `shop.example.com` is not
	 * `example.com`.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url   One address.
	 * @param string $other The other.
	 *
	 * @return bool False when either has no host.
	 */
	public static function same_host( string $url, string $other ): bool {
		$one = self::bare( self::host_of( $url ) );

		return '' !== $one && self::bare( self::host_of( $other ) ) === $one;
	}

	/**
	 * An address's host, lower case.
	 *
	 * None for an address with a backslash before its query: a browser
	 * reads one as a slash and PHP does not, so in
	 * `https://evil.test\@example.com/` they see two different hosts.
	 *
	 * @param string $url The address.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function host_of( string $url ): string {
		if ( str_contains( substr( $url, 0, strcspn( $url, '?#' ) ), '\\' ) ) {
			return '';
		}

		return strtolower( (string) wp_parse_url( trim( $url ), PHP_URL_HOST ) );
	}

	/**
	 * A host without its brackets or a leading `www.`.
	 *
	 * @param string $host A lower-case host.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function bare( string $host ): string {
		$host = trim( $host, '[]' );

		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}
