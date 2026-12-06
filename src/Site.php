<?php
/**
 * The site, as words.
 *
 * @package   SugarCommerce\Support
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Support;

/**
 * Class Site
 *
 * WordPress keeps the site's title the way it keeps a post's title, ready
 * for a web page: "Tom & Jerry" is stored as `Tom &amp; Jerry`. That is
 * right in HTML and wrong everywhere else -- an email subject, a From
 * name, a CSV cell, a field handed to a payment provider -- where it reads
 * `&amp;`. Every one of those places used to decode it by hand, and the
 * ones that forgot sent the entity.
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
}
