<?php
/**
 * An account in words: its role, its name, where it is edited.
 *
 * @package SugarCommerce\Support\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Support\Tests;

use SugarCommerce\Support\Users;
use PHPUnit\Framework\TestCase;

/**
 * The small questions every plugin with a list of people asks.
 */
final class UserWordsTest extends TestCase {

	protected function setUp(): void {
		ou_reset();

		ou_add_user( [ 'ID' => 30, 'user_login' => 'ada', 'display_name' => 'Ada Lovelace', 'roles' => [ 'editor', 'author' ] ] );
		ou_add_user( [ 'ID' => 31, 'user_login' => 'grace', 'display_name' => '', 'roles' => [] ] );
	}

	public function test_the_first_role_is_the_one_an_account_is_known_by(): void {
		$this->assertSame( 'editor', Users::primary_role( Users::find( 30 ) ) );
		$this->assertSame( '', Users::primary_role( Users::find( 31 ) ), 'None.' );
		$this->assertSame( '', Users::primary_role( null ) );
	}

	public function test_roles_are_offered_by_name_in_order(): void {
		$this->assertSame( [ 'administrator', 'author', 'editor', 'subscriber' ], array_keys( Users::role_options() ) );
	}

	public function test_roles_kept_as_keys_are_said_in_words(): void {
		$this->assertSame( 'Editor, Author', Users::role_names( 'editor, author' ) );
		$this->assertSame( 'Editor, gone_role', Users::role_names( [ 'editor', 'gone_role' ] ), 'One no longer on the site, as it is.' );
		$this->assertSame( '', Users::role_names( '' ) );
	}

	public function test_a_name_for_a_sentence(): void {
		$this->assertSame( 'Ada Lovelace', Users::name( 30 ) );
		$this->assertSame( 'grace', Users::name( 31 ), 'No display name: the login.' );
		$this->assertSame( 'a deleted account', Users::name( 99 ) );
		$this->assertSame( '', Users::name( 0 ), 'Nobody asked about.' );
	}

	public function test_your_own_profile_or_the_user_editor(): void {
		$this->assertSame( 'https://example.test/wp-admin/profile.php#activity', Users::profile_url( 30, 'activity' ), 'Nobody signed in: an email to the owner.' );

		$GLOBALS['ou_current_user'] = 30;
		$this->assertSame( 'https://example.test/wp-admin/profile.php', Users::profile_url( 30 ) );
		$this->assertSame( 'https://example.test/wp-admin/profile.php', Users::profile_url(), 'The current user when none is named.' );

		$GLOBALS['ou_current_user'] = 31;
		$this->assertSame( 'https://example.test/wp-admin/user-edit.php?user_id=30', Users::profile_url( 30 ) );
	}
}
