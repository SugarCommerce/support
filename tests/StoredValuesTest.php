<?php
/**
 * Cache and Cleanup tests.
 *
 * @package SugarCommerce\Support
 */

declare( strict_types=1 );

namespace SugarCommerce\Support\Tests;

use SugarCommerce\Support\Cache;
use SugarCommerce\Support\Cleanup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two operations, because two is what WordPress does not already have.
 *
 * This library replaces wp-option-utils, wp-transient-utils and
 * wp-meta-utils -- 2,781 lines between them, most of it get_option() with a
 * default and update_option() with a check core already performs.
 */
final class StoredValuesTest extends TestCase {

	/**
	 * Empty the stubbed store.
	 */
	protected function setUp(): void {
		wp_test_reset();
	}

	/**
	 * A value is computed once and kept.
	 */
	public function test_a_value_is_computed_once(): void {
		$calls = 0;

		$compute = function () use ( &$calls ) {
			++$calls;

			return 'expensive';
		};

		$this->assertSame( 'expensive', Cache::remember( 'k', $compute ) );
		$this->assertSame( 'expensive', Cache::remember( 'k', $compute ) );
		$this->assertSame( 1, $calls );
	}

	/**
	 * A cached false is a hit, not a miss.
	 *
	 * The reason this class exists. get_transient() returns false both for
	 * "no such transient" and for "the transient holds false", so the obvious
	 * three-line version recomputes a legitimate "no" on every request, for
	 * ever -- which is exactly the call somebody wrapped in a cache to avoid.
	 *
	 * @param mixed $value What the callback returns.
	 */
	#[DataProvider( 'falsyProvider' )]
	public function test_a_falsy_value_is_still_cached( mixed $value ): void {
		$calls = 0;

		$compute = function () use ( &$calls, $value ) {
			++$calls;

			return $value;
		};

		$this->assertSame( $value, Cache::remember( 'k', $compute ) );
		$this->assertSame( $value, Cache::remember( 'k', $compute ) );
		$this->assertSame( 1, $calls, 'The value was recomputed, so it was never a hit.' );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function falsyProvider(): array {
		return array(
			'false'          => array( false ),
			'null'           => array( null ),
			'nought'         => array( 0 ),
			'an empty string'=> array( '' ),
			'an empty array' => array( array() ),
		);
	}

	/**
	 * Whether a key holds something is a different question from what it
	 * holds.
	 */
	public function test_presence_is_distinct_from_value(): void {
		$this->assertFalse( Cache::has( 'k' ) );

		Cache::remember( 'k', static fn() => false );

		$this->assertTrue( Cache::has( 'k' ), 'A cached false reads as absent.' );

		Cache::forget( 'k' );

		$this->assertFalse( Cache::has( 'k' ) );
	}

	/**
	 * Options are deleted by prefix, which is what uninstalling needs.
	 */
	public function test_options_are_deleted_by_prefix(): void {
		update_option( 'myplugin_one', 1 );
		update_option( 'myplugin_two', 2 );
		update_option( 'otherplugin_one', 3 );

		$this->assertSame( 2, Cleanup::options( 'myplugin_' ) );
		$this->assertFalse( get_option( 'myplugin_one' ) );
		$this->assertSame( 3, get_option( 'otherplugin_one' ), 'Another plugin lost an option.' );
	}

	/**
	 * An underscore in a prefix is a literal underscore.
	 *
	 * SQL's LIKE reads `_` as "any single character", so an unescaped
	 * `myplugin_` also matches `mypluginX`. Almost every plugin prefix ends
	 * in an underscore, so getting this wrong deletes other people's options
	 * during your uninstall.
	 */
	public function test_an_underscore_in_a_prefix_is_literal(): void {
		update_option( 'myplugin_one', 1 );
		update_option( 'mypluginXone', 2 );

		Cleanup::options( 'myplugin_' );

		$this->assertSame( 2, get_option( 'mypluginXone' ), 'The underscore matched as a wildcard.' );
	}

	/**
	 * An empty prefix deletes nothing.
	 *
	 * The guard that matters most in this file: without it, `LIKE '%'`
	 * matches every option on the site and the uninstall takes the whole
	 * installation with it.
	 */
	public function test_an_empty_prefix_deletes_nothing(): void {
		update_option( 'anything', 1 );

		$this->assertSame( 0, Cleanup::options( '' ) );
		$this->assertSame( 0, Cleanup::options( '   ' ) );
		$this->assertSame( 0, Cleanup::transients( '' ) );
		$this->assertSame( 0, Cleanup::meta( '' ) );

		$this->assertSame( 1, get_option( 'anything' ) );
	}

	/**
	 * Transients are deleted by prefix, both halves of each.
	 */
	public function test_transients_are_deleted_by_prefix(): void {
		set_transient( 'myplugin_a', 'x' );
		set_transient( 'myplugin_b', 'y' );
		set_transient( 'other_c', 'z' );

		$this->assertSame( 2, Cleanup::transients( 'myplugin_' ) );
		$this->assertFalse( get_transient( 'myplugin_a' ) );
		$this->assertSame( 'z', get_transient( 'other_c' ) );
	}

	/**
	 * A meta type outside the four documented deletes nothing.
	 */
	public function test_an_unknown_meta_type_deletes_nothing(): void {
		$GLOBALS['wp_test_meta']['_myplugin_a'] = 'x';

		$this->assertSame( 0, Cleanup::meta( '_myplugin_', 'wp_users; DROP TABLE' ) );
		$this->assertSame( 0, Cleanup::meta( '_myplugin_', 'nonsense' ) );
		$this->assertArrayHasKey( '_myplugin_a', $GLOBALS['wp_test_meta'] );

		// And the known one works.
		$this->assertSame( 1, Cleanup::meta( '_myplugin_', 'post' ) );
	}

	/**
	 * The meta table is bound with %i, never written into the SQL.
	 */
	public function test_the_meta_table_is_bound_as_a_name(): void {
		$GLOBALS['wp_test_meta']['_myplugin_a'] = 'x';

		Cleanup::meta( '_myplugin_', 'user' );

		$this->assertStringStartsWith( 'SELECT DISTINCT meta_key FROM `wp_usermeta` WHERE', $GLOBALS['wpdb']->queries[0] );
	}

	/**
	 * A transient something else wrote under the same key is a miss, not a
	 * value: only what remember() wrapped is read back.
	 */
	public function test_an_unwrapped_transient_is_recomputed(): void {
		set_transient( 'shared', 'written by somebody else' );

		$this->assertFalse( Cache::has( 'shared' ) );
		$this->assertSame( 'fresh', Cache::remember( 'shared', static fn(): string => 'fresh' ) );
		$this->assertTrue( Cache::has( 'shared' ) );
	}

	/**
	 * get() and set() read and write the same wrapper remember() does, so a
	 * kept false is false and nothing kept is the default.
	 */
	public function test_get_and_set_tell_a_kept_false_from_nothing(): void {
		$this->assertSame( 'none', Cache::get( 'k', 'none' ) );

		$this->assertTrue( Cache::set( 'k', false ) );
		$this->assertFalse( Cache::get( 'k', 'none' ) );
		$this->assertFalse( Cache::remember( 'k', static fn(): string => 'recomputed' ) );

		set_transient( 'raw', 'not wrapped' );
		$this->assertSame( 'none', Cache::get( 'raw', 'none' ), 'A value somebody else wrote is not ours.' );
	}

	/**
	 * once() is true the first time in the period and false after, and
	 * true again once the period has gone.
	 */
	public function test_once_is_true_the_first_time_in_the_period(): void {
		$this->assertTrue( Cache::once( 'told', HOUR_IN_SECONDS ) );
		$this->assertFalse( Cache::once( 'told', HOUR_IN_SECONDS ) );
		$this->assertFalse( Cache::once( 'told', HOUR_IN_SECONDS ) );
		$this->assertTrue( Cache::once( 'other', HOUR_IN_SECONDS ), 'Each key has a period of its own.' );

		$this->assertSame( time() + HOUR_IN_SECONDS, $GLOBALS['wp_test_options']['_transient_timeout_told'] ?? null );

		Cache::forget( 'told' );

		$this->assertTrue( Cache::once( 'told', HOUR_IN_SECONDS ), 'The period over, it is first again.' );
	}

	/**
	 * increment() counts from one, keeps the count readable through get(),
	 * and starts again when what is kept is not a count of ours.
	 */
	public function test_increment_counts_and_is_read_with_get(): void {
		$this->assertSame( 0, Cache::get( 'refused', 0 ) );
		$this->assertSame( 1, Cache::increment( 'refused', HOUR_IN_SECONDS ) );
		$this->assertSame( 2, Cache::increment( 'refused', HOUR_IN_SECONDS ) );
		$this->assertSame( 3, Cache::increment( 'refused', HOUR_IN_SECONDS ) );
		$this->assertSame( 3, Cache::get( 'refused', 0 ) );

		set_transient( 'raw', 7 );
		$this->assertSame( 1, Cache::increment( 'raw', HOUR_IN_SECONDS ), 'A value somebody else wrote is not counted on.' );
	}

	/**
	 * Named keys leave an array option; the rest of it stays.
	 */
	public function test_named_keys_leave_an_array_option(): void {
		update_option(
			'edd_settings',
			array(
				'currency'      => 'GBP',
				'myplugin_mode' => 'live',
				'myplugin_days' => 7,
				5               => 'five',
			)
		);

		$this->assertSame( 3, Cleanup::option_keys( 'edd_settings', array( 'myplugin_mode', 'myplugin_days', '5', 'not_there' ) ) );
		$this->assertSame( array( 'currency' => 'GBP' ), get_option( 'edd_settings' ) );
	}

	/**
	 * Keys by prefix leave, the underscore literal and the case as written.
	 */
	public function test_keys_by_prefix_leave_an_array_option(): void {
		update_option(
			'edd_settings',
			array(
				'currency'      => 'GBP',
				'myplugin_mode' => 'live',
				'mypluginXmode' => 'kept',
				'MYPLUGIN_mode' => 'kept',
			)
		);

		$this->assertSame( 1, Cleanup::option_keys_by_prefix( 'edd_settings', 'myplugin_' ) );
		$this->assertSame(
			array(
				'currency'      => 'GBP',
				'mypluginXmode' => 'kept',
				'MYPLUGIN_mode' => 'kept',
			),
			get_option( 'edd_settings' )
		);
	}

	/**
	 * A missing option, one that is not an array, an empty prefix or an
	 * empty list changes nothing and writes nothing.
	 */
	public function test_option_keys_without_anything_to_remove_write_nothing(): void {
		$this->assertSame( 0, Cleanup::option_keys( 'missing', array( 'a' ) ) );
		$this->assertFalse( get_option( 'missing' ), 'A missing option was created.' );

		update_option( 'scalar', 'text' );
		$this->assertSame( 0, Cleanup::option_keys( 'scalar', array( 'a' ) ) );
		$this->assertSame( 0, Cleanup::option_keys_by_prefix( 'scalar', 't' ) );
		$this->assertSame( 'text', get_option( 'scalar' ) );

		update_option( 'settings', array( 'a' => 1 ) );
		$this->assertSame( 0, Cleanup::option_keys( 'settings', array() ) );
		$this->assertSame( 0, Cleanup::option_keys( 'settings', array( array( 'a' ), null ) ) );
		$this->assertSame( 0, Cleanup::option_keys_by_prefix( 'settings', '' ) );
		$this->assertSame( 0, Cleanup::option_keys_by_prefix( 'settings', '  ' ) );
		$this->assertSame( 0, Cleanup::option_keys( '', array( 'a' ) ) );
		$this->assertSame( array( 'a' => 1 ), get_option( 'settings' ) );
	}

	/**
	 * Removing the last key leaves an empty array, not a deleted option:
	 * the plugin that owns the option still reads an array.
	 */
	public function test_removing_the_last_key_keeps_the_option(): void {
		update_option( 'settings', array( 'a' => 1 ) );

		$this->assertSame( 1, Cleanup::option_keys( 'settings', array( 'a' ) ) );
		$this->assertSame( array(), get_option( 'settings' ) );
	}

	/**
	 * EDD registers edd_settings with a sanitizer that starts from the
	 * settings it already holds and lays the posted ones over them, so a key
	 * left out came straight back -- and a deleted plugin's API keys stayed
	 * in the database while option_keys() said they had gone.
	 */
	public function test_a_sanitizer_that_merges_the_old_settings_cannot_put_the_keys_back(): void {
		$stored = array(
			'currency'        => 'GBP',
			'myplugin_secret' => 'sk_123',
		);

		update_option( 'edd_settings', $stored );

		$merge = static fn( mixed $value ): array => array_merge( $stored, (array) $value );
		add_filter( 'sanitize_option_edd_settings', $merge );

		$this->assertSame( 1, Cleanup::option_keys( 'edd_settings', array( 'myplugin_secret' ) ) );
		$this->assertSame( array( 'currency' => 'GBP' ), get_option( 'edd_settings' ) );

		// The sanitizer is back in charge of the next write.
		update_option( 'edd_settings', array() );
		$this->assertSame( $stored, get_option( 'edd_settings' ) );

		$this->assertSame( 1, Cleanup::option_keys_by_prefix( 'edd_settings', 'myplugin_' ) );
		$this->assertSame( array( 'currency' => 'GBP' ), get_option( 'edd_settings' ) );
	}
}
