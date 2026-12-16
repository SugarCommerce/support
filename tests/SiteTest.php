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
		unset( $GLOBALS['ou_blogname'], $GLOBALS['ou_home_url'] );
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

	public function test_the_host_is_the_home_address_s_in_lower_case(): void {
		$GLOBALS['ou_home_url'] = 'https://Shop.Example.com/store';

		$this->assertSame( 'shop.example.com', Site::host() );

		$GLOBALS['ou_home_url'] = 'https://www.example.com';

		$this->assertSame( 'www.example.com', Site::host(), 'Kept as the site has it.' );
	}

	public function test_an_address_on_the_site_is_its_own_www_or_not(): void {
		$GLOBALS['ou_home_url'] = 'https://example.com';

		$this->assertTrue( Site::is_own_url( 'https://example.com/kits/?a=1' ) );
		$this->assertTrue( Site::is_own_url( 'http://EXAMPLE.com' ) );
		$this->assertTrue( Site::is_own_url( 'https://www.example.com/kits/' ) );
		$this->assertTrue( Site::is_own_url( '//example.com/x' ) );

		$GLOBALS['ou_home_url'] = 'https://www.example.com';

		$this->assertTrue( Site::is_own_url( 'https://example.com/' ), 'Either way round.' );
	}

	public function test_another_host_is_not_the_site_s_however_it_mentions_it(): void {
		$GLOBALS['ou_home_url'] = 'https://example.com';

		$this->assertFalse( Site::is_own_url( 'https://shop.example.com/' ), 'A subdomain is another site.' );
		$this->assertFalse( Site::is_own_url( 'https://notexample.com/' ) );
		$this->assertFalse( Site::is_own_url( 'https://example.com.evil.test/' ) );
		$this->assertFalse( Site::is_own_url( 'https://evil.test/?next=example.com' ) );
		$this->assertFalse( Site::is_own_url( 'https://evil.test/example.com' ) );
		$this->assertFalse( Site::is_own_url( '/kits/' ), 'No host, no answer of yes.' );
		$this->assertFalse( Site::is_own_url( '' ) );

		// A browser reads the backslash as a slash and goes to evil.test; PHP
		// reads all before the @ as a user name.
		$this->assertFalse( Site::is_own_url( 'https://evil.test\\@example.com/' ) );
		$this->assertTrue( Site::is_own_url( 'https://example.com/?s=a\\b' ), 'In the query it is only a character.' );
	}

	public function test_same_host_sets_brackets_aside(): void {
		$this->assertTrue( Site::same_host( 'http://[::1]:8080/a', 'http://[::1]/' ) );
		$this->assertTrue( Site::same_host( 'https://cdn.example.com/a.png', 'https://CDN.example.com' ) );
		$this->assertFalse( Site::same_host( '', '' ), 'Two nothings are not one host.' );
	}
}
