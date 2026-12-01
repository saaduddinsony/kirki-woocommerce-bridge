<?php
/**
 * Kirki 6.4.4 integration: generators, dynamic data, namespaces and versions.
 *
 * @package KirkiWoo
 */

namespace KirkiWoo\Tests;

use KirkiWoo\Assets;
use KirkiWoo\Compat;
use KirkiWoo\Elements;
use KirkiWoo\Kirki_Bridge;

/**
 * Boot-time compatibility with the Kirki stack under test.
 */
class PlatformTest extends Test_Case {

	public function test_targeted_kirki_release_is_loaded() {
		$this->assertTrue( defined( 'KIRKI_VERSION' ) );
		$this->assertTrue( version_compare( KIRKI_VERSION, '6.4.4', '>=' ), 'Loaded Kirki is ' . KIRKI_VERSION );
		$this->assertSame( '6.4.4', KIRKI_WOO_TESTED_KIRKI );
		$this->assertSame( '6.4.4', KIRKI_WOO_TESTED_KIRKI_PRO );
		$this->assertTrue( class_exists( '\Kirki\HelperFunctions' ) );
		$this->assertTrue( method_exists( '\Kirki\Frontend\Preview\Preview', 'external_element_apply_filter_hook' ) );
		$this->assertTrue( class_exists( '\Kirki\App\Supports\Facades\Page' ) );
		$this->assertTrue( method_exists( '\Kirki\App\Managers\PageManager', 'save_blocks' ) );
	}

	public function test_platform_report_is_compatible_and_additive() {
		$status   = \KirkiWoo\Api::status();
		$platform = $status['compat']['platform'];

		$this->assertSame( Compat::platform(), $platform );
		$this->assertSame( Compat::tested_versions(), $platform['tested'] );
		$this->assertTrue( $platform['checks']['integration']['ok'], wp_json_encode( $platform['checks']['integration'] ) );
		$this->assertTrue( $platform['checks']['kirki']['compatible'], wp_json_encode( $platform['checks']['kirki'] ) );
		$this->assertTrue( $platform['compatible'], wp_json_encode( $platform ) );
		$this->assertArrayHasKey( 'kirki_ecommerce_active', $status['compat'] );
		$this->assertArrayHasKey( 'page_conflicts', $status['compat'] );

		if ( $platform['checks']['kirki_pro']['active'] ) {
			$this->assertTrue( $platform['checks']['kirki_pro']['compatible'], wp_json_encode( $platform['checks']['kirki_pro'] ) );
			$this->assertSame( KIRKI_VERSION, $platform['checks']['kirki_pro']['version'] );
		} else {
			$this->assertSame( 'inactive', $platform['checks']['kirki_pro']['state'] );
		}

		if ( defined( 'KIRKI_ECOMMERCE_VERSION' ) ) {
			$this->assertTrue( $platform['checks']['kirki_ecommerce']['active'] );
			$this->assertTrue( $platform['checks']['kirki_ecommerce']['utils'] );
			$this->assertTrue( version_compare( KIRKI_ECOMMERCE_VERSION, '1.0.2', '>=' ) );
			$this->assertNotSame(
				array( Compat::class, 'kecom_mini_cart' ),
				$GLOBALS['shortcode_tags']['kecom_mini_cart'] ?? null
			);
		}
	}

	public function test_element_names_and_rest_namespaces_do_not_collide() {
		foreach ( Elements::all() as $def ) {
			$this->assertSame( 0, strpos( $def['name'], 'kirki-woo-' ) );
		}

		$routes = array_keys( rest_get_server()->get_routes() );
		$ours   = array();
		$core   = array();
		$ecom   = array();
		foreach ( $routes as $route ) {
			if ( 0 === strpos( $route, '/kirki-woo/' ) ) {
				$ours[] = $route;
				$this->assertSame( 0, strpos( $route, '/kirki-woo/v1' ) );
			} elseif ( 0 === strpos( $route, '/kirki/ecommerce/' ) ) {
				$ecom[] = $route;
			} elseif ( 0 === strpos( $route, '/kirki/' ) ) {
				$core[] = $route;
			}
		}
		$this->assertNotEmpty( $ours );
		$this->assertNotEmpty( $core, 'Kirki core REST namespace kirki/v1 should be registered' );
		$this->assertSame( array(), array_intersect( $ours, $core ) );
		$this->assertSame( array(), array_intersect( $ours, $ecom ) );
		if ( defined( 'KIRKI_ECOMMERCE_VERSION' ) ) {
			$this->assertNotEmpty( $ecom, 'Kirki eCommerce namespace kirki/ecommerce/v1 should be registered' );
		}

		if ( function_exists( 'wp_get_abilities' ) ) {
			$names = array();
			foreach ( wp_get_abilities() as $ability ) {
				$name = $ability->get_name();
				if ( false !== strpos( $name, 'kirki-woo' ) ) {
					$this->assertSame( 0, strpos( $name, 'kirki-woo/' ) );
					$names[] = $name;
				}
			}
			$this->assertGreaterThanOrEqual( 21, count( $names ) );
		}
	}

	public function test_generators_dynamic_data_and_collections_render() {
		$this->assertNotFalse( has_filter( 'kirki_element_generator_' . KIRKI_WOO_SOURCE, array( Kirki_Bridge::class, 'generate' ) ) );
		$this->assertNotFalse( has_filter( 'kirki_element_generator_kirki-woo-product-title', array( Kirki_Bridge::class, 'generate' ) ) );

		$product = $this->product( array( 'name' => 'Platform Tee', 'regular' => '18' ) );
		$props   = array(
			'element'    => array(
				'name'       => 'kirki-woo-product-title',
				'properties' => array(
					'settings' => array(
						'product_id' => $product->get_id(),
						'html_tag'   => 'h2',
					),
				),
			),
			'attributes' => 'class="kirki-el"',
			'options'    => array(),
		);
		$html = apply_filters( 'kirki_element_generator_kirki-woo', false, $props );
		$this->assertStringContainsString( 'Platform Tee', $html );
		$this->assertStringContainsString( '<h2', $html );
		$this->assertStringContainsString( 'data-kwi-element="product-title"', $html );

		$by_name = apply_filters( 'kirki_element_generator_kirki-woo-product-title', false, $props );
		$this->assertSame( $html, $by_name );

		$fields = apply_filters(
			'kirki_dynamic_content_fields',
			array(
				'typeValues'     => array(
					'content' => array(),
					'anchor'  => array(),
				),
				'typeValuesAttr' => array(
					'content' => array(),
					'anchor'  => array(),
				),
			),
			null
		);
		$types = wp_list_pluck( $fields['typeValues']['content'], 'value' );
		$this->assertContains( 'kirki_woo_product', $types );
		$this->assertContains( 'kirki_woo_store', $types );

		$price = apply_filters(
			'kirki_dynamic_content',
			false,
			array(
				'dynamicContent' => array(
					'type'  => 'kirki_woo_product',
					'value' => 'title',
				),
				'options'        => array(),
				'post_id'        => $product->get_id(),
			)
		);
		$this->assertSame( 'Platform Tee', $price );

		$collection = apply_filters(
			'kirki_collection_' . Kirki_Bridge::COLLECTION,
			false,
			array(
				'name'          => Kirki_Bridge::COLLECTION . '-featured',
				'item_per_page' => 2,
			)
		);
		$this->assertIsArray( $collection );
		$this->assertArrayHasKey( 'data', $collection );
		$this->assertSame( 'post', $collection['itemType'] );
	}

	public function test_editor_handles_stay_distinct_and_allowlisted() {
		$_GET['action'] = 'kirki';
		do_action( 'wp_enqueue_scripts' );

		$scripts = wp_scripts();
		$this->assertArrayHasKey( 'kirki-woo', $scripts->registered );
		$this->assertArrayHasKey( 'kirki-woo-editor', $scripts->registered );
		$this->assertStringContainsString( 'kirki-woocommerce-bridge', $scripts->registered['kirki-woo']->src );
		$this->assertStringContainsString( 'kirki-woocommerce-bridge', $scripts->registered['kirki-woo-editor']->src );
		if ( isset( $scripts->registered['kirki'] ) ) {
			$this->assertNotSame( $scripts->registered['kirki']->src, $scripts->registered['kirki-woo']->src );
		}
		if ( isset( $scripts->registered['kirki-editor'] ) ) {
			$this->assertNotSame( $scripts->registered['kirki-editor']->src, $scripts->registered['kirki-woo-editor']->src );
		}

		$GLOBALS['kirki_editor_assets'] = array(
			'scripts' => array( 'kirki', 'kirki-editor' ),
			'styles'  => array( 'kirki-editor' ),
		);
		Assets::preserve_editor_assets();
		$this->assertContains( 'kirki-woo-editor', $GLOBALS['kirki_editor_assets']['scripts'] );
		$this->assertContains( 'kirki-woo-editor', $GLOBALS['kirki_editor_assets']['styles'] );
		Assets::preserve_editor_assets();
		$this->assertCount( 1, array_keys( $GLOBALS['kirki_editor_assets']['scripts'], 'kirki-woo-editor', true ) );

		unset( $_GET['action'] );
	}

	public function test_ecommerce_underscore_fix_targets_the_site_script() {
		wp_enqueue_script( 'kirki-ecommerce-site-scripts', 'https://example.test/site.js', array(), '1.0.3', true );
		Assets::underscore_compat();
		$before = implode( "\n", (array) wp_scripts()->get_data( 'kirki-ecommerce-site-scripts', 'before' ) );
		$after  = implode( "\n", (array) wp_scripts()->get_data( 'kirki-ecommerce-site-scripts', 'after' ) );
		$this->assertStringContainsString( 'kirkiWooUnderscore', $before );
		$this->assertStringContainsString( 'kirkiWooUnderscore', $after );
	}
}
