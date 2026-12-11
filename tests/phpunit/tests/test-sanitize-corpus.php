<?php
/**
 * Exercises the real file-based sanitizer bodhi_svgs_sanitize() (WP_Filesystem
 * read/write, global $sanitizer, gzip round-trip) against the fixture corpus.
 * Complements the standalone runner in tests/sanitizer/run.php, which tests the
 * same engine without WordPress — this one proves the WP integration path.
 *
 * @group sanitize
 * @group covenant
 */
class Test_Sanitize_Corpus extends WP_UnitTestCase {

	/** @var string */
	private $work;

	public function set_up() {
		parent::set_up();
		$this->work = wp_tempnam( 'svgs-corpus' );
	}

	public function tear_down() {
		if ( $this->work && file_exists( $this->work ) ) {
			@unlink( $this->work );
		}
		parent::tear_down();
	}

	private function fixtures( $dir ) {
		return glob( dirname( __DIR__, 2 ) . "/fixtures/$dir/*.svg" );
	}

	/** Copy a fixture to a writable temp file and sanitize it in place. */
	private function sanitize_fixture( $path ) {
		copy( $path, $this->work );
		$ok = bodhi_svgs_sanitize( $this->work );
		return array( $ok, file_get_contents( $this->work ) );
	}

	public function test_benign_fixtures_survive() {
		$fixtures = $this->fixtures( 'benign' );
		$this->assertNotEmpty( $fixtures, 'No benign fixtures found: check the fixture path.' );
		foreach ( $fixtures as $path ) {
			$name = basename( $path );
			list( $ok, $clean ) = $this->sanitize_fixture( $path );
			$this->assertTrue( $ok, "$name should sanitize without error" );
			$this->assertStringContainsStringIgnoringCase( '<svg', $clean, "$name should remain an SVG" );
		}
	}

	public function test_malicious_fixtures_are_neutralized() {
		$forbidden_global = array( '<script', 'javascript:', 'onload=', 'onclick=', 'onbegin=', 'onmouseover=' );
		$fixtures = $this->fixtures( 'malicious' );
		$this->assertNotEmpty( $fixtures, 'No malicious fixtures found: check the fixture path.' );
		foreach ( $fixtures as $path ) {
			$name = basename( $path );
			list( $ok, $clean ) = $this->sanitize_fixture( $path );
			// Sanitizer may neutralize (return true + cleaned) or reject (false).
			if ( $ok === false ) {
				continue;
			}
			$hay = strtolower( $clean );
			foreach ( $forbidden_global as $bad ) {
				$this->assertStringNotContainsString( strtolower( $bad ), $hay, "$name must not retain $bad" );
			}
			// evil.example.com must be gone for the remote <use> case; the remote
			// <image> case is a documented current limitation covered explicitly
			// (and separately) so we don't assert its absence here.
			$this->assertLessThan( 65536, strlen( $clean ), "$name output should stay bounded" );
		}
	}

	/**
	 * Gzipped .svgz round-trip: a gzip-compressed SVG carrying a <script> must
	 * come back sanitized AND still gzip-framed (so it round-trips on disk).
	 */
	public function test_svgz_gzip_roundtrip() {
		$dirty = file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/malicious/script-tag.svg' );
		file_put_contents( $this->work, gzencode( $dirty ) );

		$ok = bodhi_svgs_sanitize( $this->work );
		$this->assertTrue( $ok, 'gzipped .svgz should sanitize without error' );

		$out = file_get_contents( $this->work );
		$this->assertSame( "\x1f\x8b\x08", substr( $out, 0, 3 ), 'output should remain gzip-framed' );

		$decoded = gzdecode( $out );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $decoded, 'decoded payload must be clean' );
		// script-tag.svg carries a <path> as its safe shape.
		$this->assertStringContainsString( '<path', $decoded, 'decoded payload should keep the safe shape' );
	}

	/** Remote <image href> is stripped since enshrined/svg-sanitize 1.x. */
	public function test_remote_image_href_is_stripped() {
		list( $ok, $clean ) = $this->sanitize_fixture( dirname( __DIR__, 2 ) . '/fixtures/malicious/external-image-href.svg' );
		$this->assertTrue( $ok );
		$this->assertStringNotContainsString( 'evil.example.com', $clean, 'remote <image href> should be stripped' );
	}

	/** #50073 (WPScan): an animation can't retarget a link's href (Safari). */
	public function test_smil_href_animation_is_neutralized() {
		list( $ok, $clean ) = $this->sanitize_fixture( dirname( __DIR__, 2 ) . '/fixtures/malicious/animatetransform-href-safari.svg' );
		$this->assertTrue( $ok );
		$this->assertDoesNotMatchRegularExpression( '/attributeName\s*=\s*"[^"]*href/i', $clean );
		$this->assertStringNotContainsStringIgnoringCase( 'javascript:', $clean );
		$this->assertStringContainsString( 'href="#safe"', $clean, 'the link itself survives' );
	}

	/** http(s) link targets survive remote-reference removal. */
	public function test_link_targets_survive() {
		list( $ok, $clean ) = $this->sanitize_fixture( dirname( __DIR__, 2 ) . '/fixtures/benign/linked-svg.svg' );
		$this->assertTrue( $ok );
		$this->assertStringContainsString( 'href="https://example.com/products"', $clean );
		$this->assertStringContainsString( 'xlink:href="http://example.org/about"', $clean );
	}

	/** Documents that rely on their own DTD entities fail closed (rejected). */
	public function test_dtd_entity_documents_are_rejected() {
		foreach ( array( 'entity-html-collision.svg', 'entity-markup.svg', 'parameter-entity.svg', 'expansion-bomb.svg' ) as $name ) {
			list( $ok ) = $this->sanitize_fixture( dirname( __DIR__, 2 ) . "/fixtures/dtd/$name" );
			$this->assertFalse( $ok, "$name should be rejected" );
		}
	}

	public function test_remote_use_href_is_stripped() {
		list( $ok, $clean ) = $this->sanitize_fixture( dirname( __DIR__, 2 ) . '/fixtures/malicious/external-use-href.svg' );
		$this->assertTrue( $ok );
		$this->assertStringNotContainsString( 'evil.example.com', $clean, 'remote <use href> should be stripped' );
	}
}
