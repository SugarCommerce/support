<?php
/**
 * Finding a user by whatever you were handed.
 *
 * @package   SugarCommerce\Support
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Support;

use WP_User;

/**
 * Class Users
 *
 * A user arrives as an id from a post, an email from a checkout, a login from
 * a form, and a WP_User from a hook. get_user_by() wants to be told which.
 *
 * The email case is the one worth having: an order or a subscription is keyed
 * by email far more often than by id, and asking get_user_by( 'login', … ) for
 * an email address quietly finds nothing.
 *
 * @since 1.0.0
 */
final class Users {

	/**
	 * Email, login and slug lookups already answered this request, as ids.
	 *
	 * @var array<string, int>
	 */
	private static array $memo = array();

	/**
	 * Find a user.
	 *
	 * Tried in order: an object as given, a numeric id, an email, a login, a
	 * nicename. Something shaped like an email is looked up as one and only
	 * as one. Zero is nobody, not the current user. An email, login or
	 * nicename that resolved is remembered for the rest of the request; one
	 * that missed is not.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $identifier A WP_User, an id, an email, a login or a slug.
	 *
	 * @return WP_User|null
	 */
	public static function find( mixed $identifier ): ?WP_User {
		if ( $identifier instanceof WP_User ) {
			return $identifier;
		}

		if ( is_object( $identifier ) && isset( $identifier->ID ) ) {
			return self::find( $identifier->ID );
		}

		if ( is_numeric( $identifier ) ) {
			// get_userdata( 0 ) returns false, and that is the honest answer
			// -- a caller who means "whoever is logged in" should say so
			// rather than pass a falsy id and hope.
			return self::clean( get_userdata( (int) $identifier ) );
		}

		if ( ! is_string( $identifier ) || '' === trim( $identifier ) ) {
			return null;
		}

		$identifier = trim( $identifier );

		if ( isset( self::$memo[ $identifier ] ) ) {
			$user = self::clean( get_userdata( self::$memo[ $identifier ] ) );

			if ( null !== $user ) {
				return $user;
			}

			unset( self::$memo[ $identifier ] );
		}

		$user = is_email( $identifier )
			? self::clean( get_user_by( 'email', $identifier ) )
			: ( self::clean( get_user_by( 'login', $identifier ) ) ?? self::clean( get_user_by( 'slug', $identifier ) ) );

		if ( null !== $user ) {
			self::$memo[ $identifier ] = (int) $user->ID;
		}

		return $user;
	}

	/**
	 * Find several, dropping what does not resolve.
	 *
	 * Keyed on the id as it goes, so a user named twice -- by id and by
	 * email -- comes back once, where they were first named.
	 *
	 * @since 1.0.0
	 *
	 * @param array $identifiers  Ids, emails, logins or objects.
	 * @param bool  $with_objects Return WP_User objects rather than ids.
	 *
	 * @return array<int, int|WP_User>
	 */
	public static function find_many( array $identifiers, bool $with_objects = false ): array {
		$found = array();

		foreach ( $identifiers as $identifier ) {
			$user = self::find( $identifier );

			if ( null !== $user && ! isset( $found[ $user->ID ] ) ) {
				$found[ $user->ID ] = $user;
			}
		}

		return $with_objects ? array_values( $found ) : array_map( 'intval', array_keys( $found ) );
	}

	/**
	 * Does this resolve to a user?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $identifier A WP_User, an id, an email, a login or a slug.
	 *
	 * @return bool
	 */
	public static function exists( mixed $identifier ): bool {
		return null !== self::find( $identifier );
	}

	/**
	 * The id, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $identifier A WP_User, an id, an email, a login or a slug.
	 *
	 * @return int|null
	 */
	public static function id( mixed $identifier ): ?int {
		return self::find( $identifier )?->ID;
	}

	/**
	 * Search, for an autocomplete.
	 *
	 * Across login, nicename, email and display name, because which of them a
	 * person is typing is not knowable.
	 *
	 * @since 1.0.0
	 *
	 * @param string $search What was typed.
	 * @param int    $limit  How many at most.
	 *
	 * @return WP_User[]
	 */
	public static function search( string $search, int $limit = 20 ): array {
		$search = trim( $search );

		if ( '' === $search ) {
			return array();
		}

		return get_users(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
				'number'         => max( 1, $limit ),
				'orderby'        => 'display_name',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Search, shaped for a select control.
	 *
	 * The label carries the email as well as the name: two customers called
	 * "John Smith" are indistinguishable otherwise, and picking the wrong one
	 * attaches an order to a stranger.
	 *
	 * @since 1.0.0
	 *
	 * @param string $search What was typed.
	 * @param int    $limit  How many at most.
	 *
	 * @return array<int, array{value: int, label: string}>
	 */
	public static function search_options( string $search, int $limit = 20 ): array {
		return array_map(
			static function ( WP_User $user ): array {
				$name = trim( (string) ( $user->display_name ?? '' ) ) ?: $user->user_login;

				return array(
					'value' => (int) $user->ID,
					'label' => '' !== trim( (string) $user->user_email )
						? sprintf( '%s (%s)', $name, $user->user_email )
						: $name,
				);
			},
			self::search( $search, $limit )
		);
	}

	/**
	 * The role an account is known by: its first, as core lists them first
	 * on Users.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User|null $user The account.
	 *
	 * @return string The role's key, such as `editor`; '' for none.
	 */
	public static function primary_role( ?WP_User $user ): string {
		$roles = null !== $user ? array_values( array_filter( array_map( 'strval', (array) $user->roles ) ) ) : array();

		return $roles[0] ?? '';
	}

	/**
	 * The site's roles, by key, in the site's language and in alphabetical
	 * order: what a filter or a select offers.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function role_options(): array {
		$names = array_map( 'translate_user_role', wp_roles()->get_names() );

		asort( $names );

		return $names;
	}

	/**
	 * Roles kept as keys -- `editor,author`, or a list -- in words, joined:
	 * "Editor, Author". A key no longer on the site is said as it is.
	 *
	 * @since 1.0.0
	 *
	 * @param string|string[] $roles The keys.
	 *
	 * @return string '' for none.
	 */
	public static function role_names( string|array $roles ): string {
		$names = wp_roles()->get_names();
		$keys  = is_array( $roles ) ? $roles : explode( ',', $roles );

		return implode(
			', ',
			array_map(
				static fn( string $key ): string => isset( $names[ $key ] ) ? translate_user_role( $names[ $key ] ) : $key,
				array_values( array_filter( array_map( static fn( $key ): string => trim( (string) $key ), $keys ) ) )
			)
		);
	}

	/**
	 * Where an account is edited: their own profile for whoever is signed
	 * in as them, or for nobody signed in (an email to the account's
	 * owner); the user editor for anybody else looking.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id The account; the current user when 0.
	 * @param string $anchor  Where on the page to land, without `#`; '' for the top.
	 *
	 * @return string
	 */
	public static function profile_url( int $user_id = 0, string $anchor = '' ): string {
		$current = get_current_user_id();
		$user_id = $user_id > 0 ? $user_id : $current;

		$url = 0 === $current || $current === $user_id
			? get_edit_profile_url( $user_id )
			: add_query_arg( 'user_id', $user_id, self_admin_url( 'user-edit.php' ) );

		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/**
	 * An account's name, for a sentence: its display name, its login when
	 * it has none, or "a deleted account" for one that is gone.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $identifier Anything find() takes.
	 *
	 * @return string '' for no account asked about at all.
	 */
	public static function name( mixed $identifier ): string {
		if ( in_array( $identifier, array( null, '', 0, '0' ), true ) ) {
			return '';
		}

		$user = self::find( $identifier );

		if ( null === $user ) {
			return __( 'a deleted account', 'sugarcommerce' );
		}

		$name = trim( (string) $user->display_name );

		return '' !== $name ? $name : (string) $user->user_login;
	}

	/**
	 * Forget the lookups remembered this request.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$memo = array();
	}

	/**
	 * One kind of nothing.
	 *
	 * @param mixed $user Whatever came back.
	 *
	 * @return WP_User|null
	 * @since 1.0.0
	 */
	private static function clean( mixed $user ): ?WP_User {
		return $user instanceof WP_User ? $user : null;
	}
}
