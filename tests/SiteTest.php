<?php
/**
 * The site's title as plain text.
 *
 * @package SugarCommerce\Support\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Support\Tests;

use SugarCommerce\Support\Site;
use PHPUnit\Framework\TestCase;

/**
 * WordPress stores the title escaped for HTML; everything else wants it
 * as it was typed.
 */
final class SiteTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['ou_blogname'] );
	}

	public function test_the_title_comes_back_as_it_was_typed(): void {
		// As sanitize_option( 'blogname' ) stores `Tom & Jerry's <Shop> "Ltd"`.
		$GLOBALS['ou_blogname'] = 'Tom &amp; Jerry&#039;s &lt;Shop&gt; &quot;Ltd&quot;';

		$this->assertSame( 'Tom & Jerry\'s <Shop> "Ltd"', Site::name() );
	}

	public function test_space_around_it_goes(): void {
		$GLOBALS['ou_blogname'] = "  Acme &amp; Co \n";

		$this->assertSame( 'Acme & Co', Site::name() );
	}

	public function test_a_site_with_no_title_has_an_empty_name(): void {
		$GLOBALS['ou_blogname'] = '';

		$this->assertSame( '', Site::name() );
	}
}
