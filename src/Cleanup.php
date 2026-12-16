<?php
/**
 * Removing what a plugin left behind.
 *
 * @package   SugarCommerce\Support
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Support;

/**
 * Uninstalling means deleting every option and transient a plugin created, and
 * core gives you no way to ask for them: `delete_option()` takes one name, and
 * a plugin with forty settings does not know all forty by the time somebody
 * uninstalls it.
 *
 * So these query by prefix, which is the one thing that needs SQL. Everything
 * else in this library is a wrapper somebody else already wrote.
 *
 * @since 1.0.0
 */
final class Cleanup {

	/**
	 * Delete every option whose name begins with a prefix.
	 *
	 * @since 1.0.0
	 *
	 * @param string $prefix The prefix, e.g. `myplugin_`.
	 *
	 * @return int How many were deleted.
	 */
	public static function options( string $prefix ): int {
		global $wpdb;

		if ( '' === trim( $prefix ) ) {
			return 0;
		}

		// esc_like() first, so an underscore in the prefix is a literal
		// underscore rather than SQL's single-character wildcard. Almost
		// every plugin prefix ends in one, so getting this wrong deletes
		// `myplugin_x` when asked for `myplugin` -- and a good deal more.
		$like = $wpdb->esc_like( $prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding names by prefix has no API; nothing is cached because everything found is deleted next.
		$names = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
		);

		$deleted = 0;

		foreach ( (array) $names as $name ) {
			// Through delete_option() rather than a DELETE, so the option
			// cache is invalidated and the hooks other plugins rely on fire.
			if ( delete_option( (string) $name ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete every transient whose key begins with a prefix.
	 *
	 * Transients are stored as two options apiece -- the value and its expiry
	 * -- so the query looks for the value rows and hands the bare key to
	 * delete_transient(), which removes both.
	 *
	 * Sites with a persistent object cache keep transients out of the options
	 * table entirely, and there is no way to enumerate them. On those, this
	 * deletes whatever did land in the database and returns that count.
	 *
	 * @since 1.0.0
	 *
	 * @param string $prefix The prefix, e.g. `myplugin_`.
	 *
	 * @return int How many were deleted.
	 */
	public static function transients( string $prefix ): int {
		global $wpdb;

		if ( '' === trim( $prefix ) ) {
			return 0;
		}

		$like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding names by prefix has no API; nothing is cached because everything found is deleted next.
		$names = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
		);

		$deleted = 0;

		foreach ( (array) $names as $name ) {
			$key = substr( (string) $name, strlen( '_transient_' ) );

			if ( delete_transient( $key ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete every meta value on a post type whose key begins with a prefix.
	 *
	 * @since 1.0.0
	 *
	 * @param string $prefix The prefix, e.g. `_myplugin_`.
	 * @param string $type   'post', 'user', 'term' or 'comment'.
	 *
	 * @return int How many were deleted.
	 */
	public static function meta( string $prefix, string $type = 'post' ): int {
		global $wpdb;

		if ( '' === trim( $prefix ) ) {
			return 0;
		}

		// The four types this is documented for, and no others: 'site' meta
		// on a network, say, is not a cleanup a single plugin should make.
		if ( ! in_array( $type, array( 'post', 'user', 'term', 'comment' ), true ) ) {
			return 0;
		}

		$table = _get_meta_table( $type );

		if ( ! $table ) {
			return 0;
		}

		$like = $wpdb->esc_like( $prefix ) . '%';

		// delete_metadata() with $delete_all removes every row for the key
		// across every object, and invalidates the caches. The query is only
		// to find the keys.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding names by prefix has no API; nothing is cached because everything found is deleted next.
		$keys = $wpdb->get_col(
			// The table is bound with %i, as the prefix is with %s.
			$wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $table, $like )
		);

		$deleted = 0;

		foreach ( (array) $keys as $key ) {
			if ( delete_metadata( $type, 0, (string) $key, '', true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Remove named keys from an option that holds an array.
	 *
	 * For a plugin whose settings live inside another plugin's array -- an
	 * Easy Digital Downloads extension's keys in `edd_settings`, say. The
	 * option itself stays, with everything else in it; only the keys named
	 * go, in one `update_option()`. Nothing is written when none of them
	 * was there.
	 *
	 * `update_option()` is called without an autoload argument, which keeps
	 * whatever autoload the row already has: a settings array every page
	 * reads stays autoloaded.
	 *
	 * @since 1.1.0
	 *
	 * @param string            $option The option's name, e.g. `edd_settings`.
	 * @param array<int, mixed> $keys   The keys to remove. Non-scalar entries are passed over.
	 *
	 * @return int How many keys were removed. 0 when the option is missing or not an array.
	 */
	public static function option_keys( string $option, array $keys ): int {
		// Keyed by name, as strings: PHP stores the key '5' as the int 5, so
		// both spellings have to find it.
		$names = array();

		foreach ( $keys as $key ) {
			if ( is_string( $key ) || is_int( $key ) ) {
				$names[ (string) $key ] = true;
			}
		}

		if ( array() === $names ) {
			return 0;
		}

		return self::remove_from_option(
			$option,
			static fn( int|string $key ): bool => isset( $names[ (string) $key ] )
		);
	}

	/**
	 * Remove every key that begins with a prefix from an option that holds an
	 * array.
	 *
	 * The same as option_keys(), for a plugin that prefixes its settings and
	 * no longer knows every one it wrote. The prefix is matched as written,
	 * case and all; an empty one removes nothing.
	 *
	 * @since 1.1.0
	 *
	 * @param string $option The option's name, e.g. `edd_settings`.
	 * @param string $prefix The prefix, e.g. `myplugin_`.
	 *
	 * @return int How many keys were removed. 0 when the option is missing or not an array.
	 */
	public static function option_keys_by_prefix( string $option, string $prefix ): int {
		if ( '' === trim( $prefix ) ) {
			return 0;
		}

		return self::remove_from_option(
			$option,
			static fn( int|string $key ): bool => str_starts_with( (string) $key, $prefix )
		);
	}

	/**
	 * Drop the keys a test picks from an array option, and save it once.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $option The option's name.
	 * @param callable $remove Given a key, true when it goes.
	 *
	 * @return int How many keys were removed.
	 */
	private static function remove_from_option( string $option, callable $remove ): int {
		if ( '' === trim( $option ) ) {
			return 0;
		}

		$value = get_option( $option, null );

		if ( ! is_array( $value ) ) {
			return 0;
		}

		$kept = array();

		foreach ( $value as $key => $entry ) {
			if ( ! $remove( $key ) ) {
				$kept[ $key ] = $entry;
			}
		}

		$removed = count( $value ) - count( $kept );

		if ( $removed > 0 ) {
			self::write_option( $option, $kept );
		}

		return $removed;
	}

	/**
	 * Save an option exactly as given, whatever sanitizer it is registered with.
	 *
	 * On the plugins screen admin_init has run, so another plugin's settings
	 * carry the sanitizer it gave register_setting(). Easy Digital
	 * Downloads' begins with the settings it has in memory and lays what it
	 * is given over them: a key left out comes back, update_option() sees no
	 * change, and an API key outlives the plugin that stored it. What is
	 * written here was in the option already, so it has been through that
	 * sanitizer once.
	 *
	 * @since 1.1.0
	 *
	 * @param string                   $option The option's name.
	 * @param array<int|string, mixed> $value  What to store.
	 *
	 * @return void
	 */
	private static function write_option( string $option, array $value ): void {
		$exact = static fn(): array => $value;

		add_filter( "sanitize_option_{$option}", $exact, PHP_INT_MAX );

		try {
			update_option( $option, $value );
		} finally {
			remove_filter( "sanitize_option_{$option}", $exact, PHP_INT_MAX );
		}
	}
}
