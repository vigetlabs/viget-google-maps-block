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
	 * Search and Use My Location render whenever their blocks are present.
	 */
	public function test_search_and_locate_blocks(): void {
		$html = do_blocks(
			'<!-- wp:viget-maps/map {"features":{"search":false,"geolocation":false}} --><div class="wp-block-viget-maps-map">'
			. '<!-- wp:viget-maps/map-search /--><!-- wp:viget-maps/map-locate {"text":"Near me"} /-->'
			. '</div><!-- /wp:viget-maps/map -->'
		);

		$this->assertStringContainsString( 'data-vgtgmb-search', $html );
		$this->assertStringContainsString( 'data-vgtgmb-locate', $html );
		$this->assertStringContainsString( 'Near me', $html );
	}

	/**
	 * Results render cards from the Location Template, and the No Results block when empty.
	 */
	public function test_block_card_template(): void {
		$this->create_location(
			[
				'region'  => 'OH',
				'lat'     => '41.0',
				'lng'     => '-81.5',
				'phone'   => '555-0100',
				'website' => 'https://example.com',
			],
			'Akron Local'
		);
		$this->process_changes();

		$template = '<!-- wp:viget-maps/location-template {"className":"my-card"} -->'
			. '<!-- wp:viget-maps/location-result -->'
			. '<!-- wp:viget-maps/location-title {"level":4} /-->'
			. '<!-- wp:viget-maps/location-field {"key":"phone","prefix":"Call "} /-->'
			. '<!-- wp:viget-maps/location-link {"type":"website","text":"Visit"} /-->'
			. '<!-- /wp:viget-maps/location-result -->'
			. '<!-- /wp:viget-maps/location-template -->'
			. '<!-- wp:viget-maps/map-no-results --><div class="wp-block-viget-maps-map-no-results vgtgmb-results__empty"><!-- wp:paragraph --><p>Nothing here</p><!-- /wp:paragraph --></div><!-- /wp:viget-maps/map-no-results -->';

		$html = do_blocks(
			'<!-- wp:viget-maps/map --><div class="wp-block-viget-maps-map">'
			. '<!-- wp:viget-maps/map-results -->' . $template . '<!-- /wp:viget-maps/map-results -->'
			. '<!-- wp:viget-maps/map-info-window --><!-- wp:viget-maps/location-result --><!-- wp:viget-maps/location-title /--><!-- /wp:viget-maps/location-result --><!-- /wp:viget-maps/map-info-window -->'
			. '</div><!-- /wp:viget-maps/map -->'
		);

		$this->assertMatchesRegularExpression( '/<article class="vgtgmb-card vgtgmb-card--results my-card"[^>]*aria-labelledby="vgtgmb-card-title-\d+"/', $html );
		$this->assertStringContainsString( 'vgtgmb-result vgtgmb-result--results', $html );
		$this->assertStringContainsString( '<h4 class="vgtgmb-card__title', $html );
		$this->assertStringContainsString( 'Call ', $html );
		$this->assertStringContainsString( '>Visit<', $html );
		$this->assertStringContainsString( 'data-vgtgmb-show', $html );
		$this->assertMatchesRegularExpression( '/data-vgtgmb-template="[a-f0-9]{32}"/', $html );
		$this->assertMatchesRegularExpression( '/data-vgtgmb-info-window="[a-f0-9]{32}"/', $html );

		preg_match( '/data-vgtgmb-template="([a-f0-9]{32})"/', $html, $match );

		$request = new \WP_REST_Request( 'GET', '/vgtgmb/v1/results' );
		$request->set_param( 'template', $match[1] );
		$request->set_param( 'search', 'zzzz-no-match' );

		$this->assertStringContainsString( 'Nothing here', rest_do_request( $request )->get_data()['html'] );

		preg_match( '/data-vgtgmb-info-window="([a-f0-9]{32})"/', $html, $match );

		$request = new \WP_REST_Request( 'GET', '/vgtgmb/v1/results' );
		$request->set_param( 'template', $match[1] );

		$this->assertStringContainsString( 'vgtgmb-result vgtgmb-result--info-window', rest_do_request( $request )->get_data()['html'] );
	}

	/**
	 * Map Results without inner blocks keep the location-card.php template.
	 */
	public function test_php_template_fallback(): void {
		$this->create_location(
			[
				'region'  => 'OH',
				'lat'     => '41.0',
				'lng'     => '-81.5',
				'phone'   => '555-0100',
				'website' => 'https://example.com',
			],
			'Akron Local'
		);
		$this->process_changes();

		$html = do_blocks(
			'<!-- wp:viget-maps/map --><div class="wp-block-viget-maps-map"><!-- wp:viget-maps/map-results /--></div><!-- /wp:viget-maps/map -->'
		);

		$this->assertStringContainsString( 'data-vgtgmb-template=""', $html );
		$this->assertStringContainsString( 'vgtgmb-card__links', $html );
	}
}
