<?php
/**
 * Code that deletes data: uninstall.php and the inline_featured_image meta
 * cleanup that runs when upgrading from before 2.5.14. Both must delete only
 * what they own.
 *
 * @group data
 */
class Test_Uninstall_And_Cleanup extends WP_UnitTestCase {

	/** @var int[] */
	private $posts = array();

	public function set_up() {
		parent::set_up();
		$this->posts = self::factory()->post->create_many( 3 );
		foreach ( $this->posts as $id ) {
			add_post_meta( $id, 'unrelated_meta', 'keep' );
		}
	}

	private function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'svg-support/svg-support.php' );
		}
		include dirname( BODHI_SVGS_PLUGIN_FILE ) . '/uninstall.php';
	}

	private function meta_rows( $post_id, $key ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $post_id, $key ) );
	}

	public function test_uninstall_deletes_plugin_data_when_asked() {
		update_option( 'bodhi_svgs_settings', array( 'del_plugin_data' => 'on' ) );
		update_option( 'bodhi_svgs_plugin_version', BODHI_SVGS_VERSION );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );

		$this->uninstall();

		$this->assertFalse( get_option( 'bodhi_svgs_settings' ) );
		$this->assertFalse( get_option( 'bodhi_svgs_plugin_version' ) );
		$this->assertSame( array(), $this->meta_rows( $this->posts[0], 'inline_featured_image' ) );
		foreach ( $this->posts as $id ) {
			$this->assertSame( array( 'keep' ), $this->meta_rows( $id, 'unrelated_meta' ) );
		}
	}

	public function test_uninstall_keeps_data_by_default() {
		$settings = array( 'restrict' => array( 'administrator' ) );
		update_option( 'bodhi_svgs_settings', $settings );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );

		$this->uninstall();

		$this->assertSame( $settings, get_option( 'bodhi_svgs_settings' ) );
		$this->assertSame( array( '1' ), $this->meta_rows( $this->posts[0], 'inline_featured_image' ) );
	}

	public function test_meta_cleanup_keeps_one_enabled_row_per_post() {
		list( $a, $b, $c ) = $this->posts;
		// a: duplicates, latest enabled. b: duplicates, latest disabled. c: one empty row.
		add_post_meta( $a, 'inline_featured_image', '0' );
		add_post_meta( $a, 'inline_featured_image', '1' );
		add_post_meta( $b, 'inline_featured_image', '1' );
		add_post_meta( $b, 'inline_featured_image', '' );
		add_post_meta( $c, 'inline_featured_image', '' );

		bodhi_svgs_cleanup_duplicate_meta();

		global $wpdb;
		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( array( '1' ), $this->meta_rows( $a, 'inline_featured_image' ) );
		$this->assertSame( array(), $this->meta_rows( $b, 'inline_featured_image' ) );
		$this->assertSame( array(), $this->meta_rows( $c, 'inline_featured_image' ) );
		foreach ( $this->posts as $id ) {
			$this->assertSame( array( 'keep' ), $this->meta_rows( $id, 'unrelated_meta' ) );
		}
	}

	public function test_upgrade_from_before_2_5_14_runs_the_cleanup() {
		update_option( 'bodhi_svgs_plugin_version', '2.5.13' );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );

		bodhi_svgs_version_updates();

		$this->assertSame( BODHI_SVGS_VERSION, get_option( 'bodhi_svgs_plugin_version' ) );
		$this->assertSame( array( '1' ), $this->meta_rows( $this->posts[0], 'inline_featured_image' ) );
	}

	public function test_current_version_leaves_meta_alone() {
		update_option( 'bodhi_svgs_plugin_version', BODHI_SVGS_VERSION );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );
		add_post_meta( $this->posts[0], 'inline_featured_image', '1' );

		bodhi_svgs_version_updates();

		$this->assertSame( array( '1', '1' ), $this->meta_rows( $this->posts[0], 'inline_featured_image' ) );
	}
}
