<?php
/**
 * Tests for loading the plugin beside version 1.x.
 *
 * @package Automattic\LegacyRedirector\Tests\Unit
 */

declare( strict_types = 1 );

namespace Automattic\LegacyRedirector\Tests\Unit;

use Brain\Monkey\Functions;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * The plugin must do nothing where version 1.x is already running.
 *
 * On WordPress VIP, the platform can load this plugin on a site whose own
 * repository still holds 1.x. Each test loads the main file, which defines
 * constants, so each needs a process of its own.
 *
 * @coversNothing
 */
final class LegacyVersionLoadedTest extends TestCase {

	/**
	 * Test that the plugin leaves redirects to 1.x when 1.x loaded first.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_does_nothing_when_version_1_is_running(): void {
		require dirname( __DIR__ ) . '/Behat/fixtures/legacy-redirector-1.3.0/wpcom-legacy-redirector.php';

		$this->load_plugin();

		$this->assertFalse( defined( 'VIP_LEGACY_REDIRECTOR_LOADED' ) );
		$this->assertFalse( defined( 'WPCOM_LEGACY_REDIRECTOR_FILE' ) );
	}

	/**
	 * Test that a site's own class with the 1.x name does not stop the plugin.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_loads_beside_a_class_that_only_borrows_the_name(): void {
		class_alias( \stdClass::class, 'WPCOM_Legacy_Redirector' );

		$this->load_plugin();

		$this->assertTrue( defined( 'VIP_LEGACY_REDIRECTOR_LOADED' ) );
		$this->assertTrue( defined( 'WPCOM_LEGACY_REDIRECTOR_FILE' ) );
	}

	/**
	 * Load the main plugin file.
	 */
	private function load_plugin(): void {
		Functions\stubs( array( 'is_admin' => false ) );
		Functions\when( 'register_deactivation_hook' )->justReturn();

		require dirname( __DIR__, 2 ) . '/wpcom-legacy-redirector.php';
	}
}
