<?php
/**
 * Coexistence with Kirki eCommerce and migration helpers.
 *
 * This plugin is a WooCommerce-backed alternative to Kirki eCommerce. Both can
 * be active at once: every identifier here is namespaced (kirki-woo-*,
 * kirki_woo_*, KirkiWoo\, REST kirki-woo/v1, abilities kirki-woo/*), while
 * Kirki eCommerce uses kecom / kirki_ecommerce / kirki-ecommerce. This class
 * reports possible overlaps and, when Kirki eCommerce is NOT active, keeps its
 * public shortcodes working on top of WooCommerce for sites that switched.
 *
 * @package KirkiWoo
 */

namespace KirkiWoo;

defined( 'ABSPATH' ) || exit;

/**
 * Compatibility layer.
 */
final class Compat {

	/**
	 * Shortcodes shipped by Kirki eCommerce that we can serve from WooCommerce.
	 *
	 * @var array<string,string> shortcode => our handler method.
	 */
	const KECOM_ALIASES = array(
		'kecom_mini_cart' => 'kecom_mini_cart',
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// After Kirki eCommerce (default priority) so we can see what it registered.
		add_action( 'init', array( __CLASS__, 'register_aliases' ), 99 );
	}

	/**
	 * Whether Kirki eCommerce is loaded.
	 *
	 * @return bool
	 */
	public static function kirki_ecommerce_active() {
		return defined( 'KIRKI_ECOMMERCE_VERSION' );
	}

	/**
	 * Whether the Kirki eCommerce shortcode aliases are enabled.
	 *
	 * @return bool
	 */
	public static function aliases_enabled() {
		/**
		 * Serve Kirki eCommerce shortcodes ([kecom_mini_cart]) from WooCommerce
		 * when Kirki eCommerce is not active.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $enabled Default true.
		 */
		return ! self::kirki_ecommerce_active() && (bool) apply_filters( 'kirki_woo_kecom_shortcode_aliases', true );
	}

	/**
	 * Register the aliases that nobody else owns.
	 *
	 * @return void
	 */
	public static function register_aliases() {
		if ( ! self::aliases_enabled() ) {
			return;
		}
		foreach ( self::KECOM_ALIASES as $tag => $method ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( __CLASS__, $method ) );
			}
		}
	}

	/**
	 * [kecom_mini_cart class=""] served by WooCommerce: a cart link with a live
	 * item count, like the Kirki eCommerce original.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 * @return string
	 */
	public static function kecom_mini_cart( $atts ) {
		$atts  = shortcode_atts( array( 'class' => '' ), is_array( $atts ) ? $atts : array(), 'kecom_mini_cart' );
		$html  = Renderer::render(
			'mini-cart',
			array(
				'show_icon'  => true,
				'show_count' => true,
				'show_total' => false,
				'behavior'   => 'cart',
			)
		);
		$class = trim( 'kecom-mini-cart ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $atts['class'] ) ) ) );
		return '<span class="' . esc_attr( $class ) . '">' . $html . '</span>';
	}

	/**
	 * Store pages used by both plugins. A page assigned to both a WooCommerce
	 * page and a Kirki eCommerce page is a real conflict (two stores rendering
	 * into one page).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function page_conflicts() {
		if ( ! self::kirki_ecommerce_active() || ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		$utils = '\Kirki\Ecommerce\App\Supports\Utils';
		$map   = array(
			'shop'     => 'shop',
			'cart'     => 'cart',
			'checkout' => 'checkout',
			'account'  => 'myaccount',
		);
		$woo   = array();
		foreach ( $map as $woo_key ) {
			$id = (int) wc_get_page_id( $woo_key );
			if ( $id > 0 ) {
				$woo[ $id ] = $woo_key;
			}
		}
		$out = array();
		foreach ( $map as $ke_key => $woo_key ) {
			$method = 'get_' . $ke_key . '_page_id';
			if ( ! class_exists( $utils ) || ! method_exists( $utils, $method ) ) {
				continue;
			}
			try {
				$id = (int) call_user_func( array( $utils, $method ) );
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( $id > 0 && isset( $woo[ $id ] ) ) {
				$out[] = array(
					'page_id'         => $id,
					'kirki_ecommerce' => $ke_key,
					'woocommerce'     => $woo[ $id ],
				);
			}
		}
		return $out;
	}

	/**
	 * Summary for the status endpoint and the admin screen.
	 *
	 * @return array<string,mixed>
	 */
	public static function report() {
		return array(
			'kirki_ecommerce_active'  => self::kirki_ecommerce_active(),
			'kecom_shortcode_aliases' => self::aliases_enabled() ? array_keys( self::KECOM_ALIASES ) : array(),
			'underscore_fix'          => self::kirki_ecommerce_active() && (bool) apply_filters( 'kirki_woo_underscore_compat', true ),
			'page_conflicts'          => self::page_conflicts(),
			'platform'                => self::platform(),
		);
	}

	/**
	 * Versions this release was compared against.
	 *
	 * @return array<string,string>
	 */
	public static function tested_versions() {
		return array(
			'kirki'           => KIRKI_WOO_TESTED_KIRKI,
			'kirki_pro'       => KIRKI_WOO_TESTED_KIRKI_PRO,
			'woocommerce'     => KIRKI_WOO_TESTED_WC,
			'wordpress'       => KIRKI_WOO_TESTED_WP,
			'kirki_ecommerce' => KIRKI_WOO_TESTED_KECOM,
		);
	}

	/**
	 * Compatibility with the Kirki, Kirki Pro and Kirki eCommerce releases
	 * this build targets. Extra keys on the status payload; existing keys are
	 * unchanged so Kirki MCP clients keep working.
	 *
	 * @return array<string,mixed>
	 */
	public static function platform() {
		$deps    = Dependencies::check();
		$kirki   = self::version_state( $deps['versions']['kirki'], KIRKI_WOO_REQUIRES_KIRKI, KIRKI_WOO_TESTED_KIRKI, true );
		$pro     = self::pro_state( $deps );
		$woo     = self::version_state( $deps['versions']['woocommerce'], '8.0.0', KIRKI_WOO_TESTED_WC, true );
		$wp      = self::version_state( $deps['versions']['wordpress'], '6.5', KIRKI_WOO_TESTED_WP, true );
		$kecom   = self::ecommerce_state( $deps );
		$symbols = self::integration_symbols();

		$compatible = $kirki['compatible'] && $woo['compatible'] && $symbols['ok'];
		if ( $deps['kirki_pro'] && ! $pro['compatible'] ) {
			$compatible = false;
		}
		if ( $deps['kirki_ecommerce'] && ! $kecom['compatible'] ) {
			$compatible = false;
		}

		return array(
			'tested'     => self::tested_versions(),
			'compatible' => $compatible,
			'checks'     => array(
				'kirki'           => $kirki,
				'kirki_pro'       => $pro,
				'woocommerce'     => $woo,
				'wordpress'       => $wp,
				'kirki_ecommerce' => $kecom,
				'integration'     => $symbols,
			),
		);
	}

	/**
	 * Admin notice when the active Kirki stack is outside the tested pair.
	 *
	 * @return void
	 */
	public static function render_version_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$platform = self::platform();
		$messages = self::notice_messages( $platform );
		if ( ! $messages ) {
			return;
		}
		$class = $platform['compatible'] ? 'notice-warning' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( implode( ' ', $messages ) ) . '</p></div>';
	}

	/**
	 * Notice sentences for a platform report.
	 *
	 * @param array<string,mixed> $platform Platform report.
	 * @return string[]
	 */
	private static function notice_messages( array $platform ) {
		$messages = array();
		$checks   = $platform['checks'];
		$kirki    = $checks['kirki'];
		$pro      = $checks['kirki_pro'];

		if ( 'below_minimum' === $kirki['state'] || 'missing' === $kirki['state'] ) {
			$messages[] = sprintf(
				/* translators: 1: required Kirki version, 2: active version or "not active". */
				__( 'Kirki WooCommerce Bridge needs Kirki %1$s or newer. Active Kirki: %2$s.', 'kirki-woocommerce-bridge' ),
				KIRKI_WOO_REQUIRES_KIRKI,
				$kirki['version'] ? $kirki['version'] : __( 'not active', 'kirki-woocommerce-bridge' )
			);
		} elseif ( ! empty( $kirki['unverified'] ) ) {
			$messages[] = sprintf(
				/* translators: 1: plugin version, 2: tested Kirki version, 3: active Kirki version. */
				__( 'Kirki WooCommerce Bridge %1$s is tested with Kirki %2$s. This site is running Kirki %3$s, which is newer than that release. The bridge stays active.', 'kirki-woocommerce-bridge' ),
				KIRKI_WOO_VERSION,
				KIRKI_WOO_TESTED_KIRKI,
				$kirki['version']
			);
		}

		if ( ! empty( $pro['active'] ) && 'mismatch' === $pro['state'] ) {
			$messages[] = sprintf(
				/* translators: 1: Kirki version, 2: Kirki Pro version, 3: tested version. */
				__( 'Kirki %1$s and Kirki Pro %2$s are different versions. Use the same version of each (tested pair: %3$s) so their editor bundles do not diverge.', 'kirki-woocommerce-bridge' ),
				$kirki['version'],
				$pro['version'],
				KIRKI_WOO_TESTED_KIRKI
			);
		} elseif ( ! empty( $pro['active'] ) && 'unversioned' === $pro['state'] ) {
			$messages[] = sprintf(
				/* translators: %s: tested Kirki Pro version. */
				__( 'Kirki Pro is active but did not expose KIRKI_PRO_VERSION, so it could not be confirmed against Kirki Pro %s.', 'kirki-woocommerce-bridge' ),
				KIRKI_WOO_TESTED_KIRKI_PRO
			);
		} elseif ( ! empty( $pro['unverified'] ) && 'newer' === $pro['state'] ) {
			$messages[] = sprintf(
				/* translators: 1: active Kirki Pro version, 2: tested Kirki Pro version. */
				__( 'Kirki Pro %1$s is newer than the tested Kirki Pro %2$s. The bridge stays active.', 'kirki-woocommerce-bridge' ),
				$pro['version'],
				KIRKI_WOO_TESTED_KIRKI_PRO
			);
		}

		if ( empty( $checks['integration']['ok'] ) ) {
			$missing = array();
			foreach ( $checks['integration']['items'] as $key => $ok ) {
				if ( ! $ok && 'page_storage' !== $key ) {
					$missing[] = $key;
				}
			}
			$messages[] = sprintf(
				/* translators: %s: comma-separated integration checks. */
				__( 'Kirki is missing an integration Kirki WooCommerce Bridge needs: %s.', 'kirki-woocommerce-bridge' ),
				implode( ', ', $missing )
			);
		}

		return $messages;
	}

	/**
	 * Compare one version to the minimum and the tested release.
	 *
	 * @param string|null $current  Active version.
	 * @param string      $minimum  Oldest supported version.
	 * @param string      $tested   Version this release was compared against.
	 * @param bool        $required Whether a missing version is a failure.
	 * @return array<string,mixed>
	 */
	private static function version_state( $current, $minimum, $tested, $required ) {
		if ( null === $current || '' === (string) $current ) {
			return array(
				'active'     => false,
				'version'    => null,
				'state'      => $required ? 'missing' : 'inactive',
				'compatible' => ! $required,
				'unverified' => false,
			);
		}
		$current = (string) $current;
		if ( version_compare( $current, $minimum, '<' ) ) {
			$state      = 'below_minimum';
			$compatible = false;
			$unverified = false;
		} elseif ( version_compare( $current, $tested, '>' ) ) {
			$state      = 'newer';
			$compatible = true;
			$unverified = true;
		} elseif ( version_compare( $current, $tested, '<' ) ) {
			$state      = 'older';
			$compatible = true;
			$unverified = false;
		} else {
			$state      = 'tested';
			$compatible = true;
			$unverified = false;
		}
		return array(
			'active'     => true,
			'version'    => $current,
			'state'      => $state,
			'compatible' => $compatible,
			'unverified' => $unverified,
		);
	}

	/**
	 * Kirki Pro check. A different Pro version than free Kirki is a conflict:
	 * Pro ships its own editor bundle on top of the free plugin.
	 *
	 * @param array<string,mixed> $deps Dependency report.
	 * @return array<string,mixed>
	 */
	private static function pro_state( array $deps ) {
		if ( ! $deps['kirki_pro'] ) {
			return array(
				'active'     => false,
				'version'    => null,
				'state'      => 'inactive',
				'compatible' => true,
				'unverified' => true,
			);
		}
		$version = $deps['versions']['kirki_pro'];
		if ( null === $version || '' === (string) $version ) {
			return array(
				'active'     => true,
				'version'    => null,
				'state'      => 'unversioned',
				'compatible' => true,
				'unverified' => true,
			);
		}
		$state = self::version_state( $version, KIRKI_WOO_REQUIRES_KIRKI, KIRKI_WOO_TESTED_KIRKI_PRO, true );
		$kirki = $deps['versions']['kirki'];
		if ( $kirki && version_compare( (string) $kirki, (string) $version, '!=' ) ) {
			$state['state']      = 'mismatch';
			$state['compatible'] = false;
			$state['unverified'] = true;
		}
		return $state;
	}

	/**
	 * Kirki eCommerce check. Its REST namespace is kirki/ecommerce/v1 and its
	 * storefront script handle is still kirki-ecommerce-site-scripts in 1.0.3.
	 *
	 * @param array<string,mixed> $deps Dependency report.
	 * @return array<string,mixed>
	 */
	private static function ecommerce_state( array $deps ) {
		if ( ! $deps['kirki_ecommerce'] ) {
			return array(
				'active'     => false,
				'version'    => null,
				'state'      => 'inactive',
				'compatible' => true,
				'unverified' => false,
				'utils'      => false,
			);
		}
		$state          = self::version_state( $deps['versions']['kirki_ecommerce'], '1.0.0', KIRKI_WOO_TESTED_KECOM, true );
		$utils          = '\Kirki\Ecommerce\App\Supports\Utils';
		$state['utils'] = class_exists( $utils )
			&& method_exists( $utils, 'get_shop_page_id' )
			&& method_exists( $utils, 'get_cart_page_id' )
			&& method_exists( $utils, 'get_checkout_page_id' )
			&& method_exists( $utils, 'get_account_page_id' );
		if ( ! $state['utils'] ) {
			$state['compatible'] = false;
			$state['state']      = 'utils_missing';
		}
		return $state;
	}

	/**
	 * PHP symbols the bridge calls into. Page storage may fall back to post
	 * meta, so a missing facade does not by itself mark the stack incompatible.
	 *
	 * @return array{ok:bool,items:array<string,bool>}
	 */
	private static function integration_symbols() {
		$items    = array(
			'helper_functions'  => class_exists( '\Kirki\HelperFunctions' ),
			'preview_generator' => class_exists( '\Kirki\Frontend\Preview\Preview' ) && method_exists( '\Kirki\Frontend\Preview\Preview', 'external_element_apply_filter_hook' ),
			'page_storage'      => class_exists( '\Kirki\App\Supports\Facades\Page' ) && method_exists( '\Kirki\App\Managers\PageManager', 'save_blocks' ),
			'element_generator' => false !== has_filter( 'kirki_element_generator_' . KIRKI_WOO_SOURCE ),
			'dynamic_content'   => false !== has_filter( 'kirki_dynamic_content' ) && false !== has_filter( 'kirki_dynamic_content_fields' ),
			'collections'       => false !== has_filter( 'kirki_external_collection_options' ) && false !== has_filter( 'kirki_collection_' . Kirki_Bridge::COLLECTION ),
		);
		$blocking = $items;
		unset( $blocking['page_storage'] );
		return array(
			'ok'    => ! in_array( false, $blocking, true ),
			'items' => $items,
		);
	}
}
