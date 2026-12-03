<?php
/**
 * Block render tests.
 *
 * @package Viget\GoogleMapsBlock
 */

/**
 * Block render tests.
 */
class BlocksTest extends VGTGMB_TestCase {

	/**
	 * The default map renders every child with its config and first page of results.
	 */
	public function test_map_renders(): void {
		$this->create_location(
			[
				'region' => 'OH',
				'lat'    => '41.0',
				'lng'    => '-81.5',
			],
			'Akron Local'
		);
		$this->process_changes();

		$html = do_blocks(
			'<!-- wp:viget-maps/map --><div class="wp-block-viget-maps-map">'
			. '<!-- wp:viget-maps/map-search /-->'
			. '<!-- wp:viget-maps/map-canvas /-->'
			. '<!-- wp:viget-maps/map-results-count {"one":"{total} Local"} /-->'
			. '<!-- wp:viget-maps/map-results /-->'
			. '</div><!-- /wp:viget-maps/map -->'
		);

		$this->assertStringContainsString( 'data-vgtgmb-map', $html );
		$this->assertStringContainsString( 'data-vgtgmb-search', $html );
		$this->assertStringContainsString( 'data-vgtgmb-canvas', $html );
		$this->assertStringContainsString( 'Akron Local', $html );
		$this->assertStringContainsString( 'data-vgtgmb-count', $html );
		$this->assertStringContainsString( '>1 Local</p>', $html );
		$this->assertStringNotContainsString( 'test-key', $html, 'Server key never reaches the page.' );
	}

	/**
	 * A block that turns off search and geolocation hides the form.
	 */
	public function test_feature_off_hides_search(): void {
		$html = do_blocks(
			'<!-- wp:viget-maps/map {"features":{"search":false,"geolocation":false}} --><div class="wp-block-viget-maps-map">'
			. '<!-- wp:viget-maps/map-search /-->'
			. '</div><!-- /wp:viget-maps/map -->'
		);

		$this->assertStringNotContainsString( 'data-vgtgmb-search', $html );
	}
}
