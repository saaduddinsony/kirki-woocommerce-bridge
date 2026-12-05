<?php
/**
 * WhatsApp ordering links and role-based (tier) prices.
 *
 * Both features are off until configured:
 * - WhatsApp: set `whatsapp_number` (international digits, e.g. 8801XXXXXXXXX).
 * - Tier prices: turn on `tier_prices` and list roles in `tier_roles`.
 *   Each product then stores `_kirki_woo_tier_price_{role}` (simple products and variations).
 *
 * @package KirkiWoo
 */

namespace KirkiWoo;

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp order element/field and tier price element/field.
 */
final class Order_Channels {

	const META_PREFIX = '_kirki_woo_tier_price_';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'kirki_woo_elements', array( __CLASS__, 'elements' ) );
		add_filter( 'kirki_woo_render_element_product-whatsapp-order', array( __CLASS__, 'render_whatsapp' ), 10, 3 );
		add_filter( 'kirki_woo_render_element_product-tier-price', array( __CLASS__, 'render_tier_price' ), 10, 3 );
		add_filter( 'kirki_woo_dynamic_product_fields', array( __CLASS__, 'product_fields' ) );
		add_filter( 'kirki_woo_dynamic_store_fields', array( __CLASS__, 'store_fields' ) );
		add_filter( 'kirki_woo_dynamic_product_whatsapp_url', array( __CLASS__, 'field_whatsapp_url' ), 10, 3 );
		add_filter( 'kirki_woo_dynamic_product_tier_price', array( __CLASS__, 'field_tier_price' ), 10, 3 );
		add_filter( 'kirki_woo_dynamic_store_whatsapp_url', array( __CLASS__, 'store_whatsapp_url' ) );

		add_action( 'init', array( __CLASS__, 'init_tier_prices' ), 5 );
	}

	/**
	 * Tier price hooks (registered on init so settings labels can be translated).
	 *
	 * @return void
	 */
	public static function init_tier_prices() {
		if ( Settings::get( 'tier_prices' ) ) {
			foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price' ) as $hook ) {
				add_filter( $hook, array( __CLASS__, 'filter_price' ), 20, 2 );
			}
			foreach ( array( 'woocommerce_variation_prices_price' ) as $hook ) {
				add_filter( $hook, array( __CLASS__, 'filter_price' ), 20, 2 );
			}
			add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'variation_hash' ), 20, 1 );
			if ( is_admin() ) {
				add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'admin_fields' ) );
				add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'admin_save' ) );
				add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'admin_variation_fields' ), 10, 3 );
				add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'admin_variation_save' ), 10, 2 );
			}
		}
	}

	/* ---------------------------------------------------------------- WhatsApp */

	/**
	 * Normalised WhatsApp number (digits only) or ''.
	 *
	 * @return string
	 */
	public static function number() {
		return preg_replace( '/\D+/', '', (string) Settings::get( 'whatsapp_number' ) );
	}

	/**
	 * Build a wa.me link.
	 *
	 * @param \WC_Product|null $product Product or null for a general enquiry.
	 * @param int              $qty     Quantity hint.
	 * @param string           $message Optional message template override.
	 * @return string
	 */
	public static function whatsapp_url( $product = null, $qty = 0, $message = '' ) {
		$number = self::number();
		if ( '' === $number ) {
			return '';
		}
		if ( '' === $message ) {
			$message = $product ? (string) Settings::get( 'whatsapp_message' ) : (string) Settings::get( 'whatsapp_message_general' );
		}
		$vars = array(
			'{site}'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{product}' => $product ? wp_strip_all_tags( $product->get_name() ) : '',
			'{sku}'     => $product ? (string) $product->get_sku() : '',
			'{price}'   => $product && '' !== $product->get_price() ? html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $product ) ) ), ENT_QUOTES, 'UTF-8' ) : '',
			'{url}'     => $product ? $product->get_permalink() : home_url( '/' ),
			'{qty}'     => $qty > 0 ? (string) (int) $qty : '',
		);
		/**
		 * Filters the WhatsApp message before it is encoded (for example to switch language).
		 *
		 * @since 1.1.0
		 *
		 * @param string           $message Message template.
		 * @param \WC_Product|null $product Product.
		 * @param array            $vars    Placeholder values.
		 */
		$message = (string) apply_filters( 'kirki_woo_whatsapp_message', $message, $product, $vars );
		$text    = trim( preg_replace( "/[ \t]+/", ' ', strtr( $message, $vars ) ) );
		$url     = 'https://wa.me/' . $number . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
		/**
		 * Filters the final WhatsApp URL.
		 *
		 * @since 1.1.0
		 */
		return (string) apply_filters( 'kirki_woo_whatsapp_url', $url, $product, $number, $text );
	}

	/* ------------------------------------------------------------- Tier prices */

	/**
	 * Roles that can have tier prices.
	 *
	 * @return string[]
	 */
	public static function roles() {
		$roles = array_filter( array_map( 'sanitize_key', explode( ',', (string) Settings::get( 'tier_roles' ) ) ) );
		return array_values( array_unique( $roles ) );
	}

	/**
	 * The tier role that applies to the current user, or ''.
	 *
	 * @return string
	 */
	public static function current_role() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$user = wp_get_current_user();
		foreach ( self::roles() as $role ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				return $role;
			}
		}
		return '';
	}

	/**
	 * Stored tier price for a product and role, or ''.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $role    Role.
	 * @return string
	 */
	public static function tier_price( $product, $role ) {
		if ( ! $product instanceof \WC_Product || '' === $role ) {
			return '';
		}
		$value = $product->get_meta( self::META_PREFIX . $role, true );
		$value = is_scalar( $value ) ? wc_format_decimal( (string) $value ) : '';
		return ( '' !== $value && (float) $value > 0 ) ? $value : '';
	}

	/**
	 * Swap the active price for the user's tier price.
	 *
	 * @param mixed       $price   Price.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	public static function filter_price( $price, $product ) {
		$role = self::current_role();
		if ( '' === $role ) {
			return $price;
		}
		$tier = self::tier_price( $product, $role );
		return '' === $tier ? $price : $tier;
	}

	/**
	 * Keep variation price caches separate per tier role.
	 *
	 * @param array $hash Hash parts.
	 * @return array
	 */
	public static function variation_hash( $hash ) {
		$hash[] = 'kwi-tier:' . self::current_role();
		return $hash;
	}

	/* ------------------------------------------------------- Elements / fields */

	/**
	 * Register the two elements.
	 *
	 * @param array $defs Definitions.
	 * @return array
	 */
	public static function elements( $defs ) {
		$defs['product-whatsapp-order'] = array(
			'title'       => __( 'WhatsApp Order Button', 'kirki-woocommerce-bridge' ),
			'description' => __( 'Opens WhatsApp with a prefilled order message for this product. Needs a WhatsApp number in the bridge settings.', 'kirki-woocommerce-bridge' ),
			'group'       => 'product',
			'context'     => 'product',
			'tag'         => 'div',
			'settings'    => array(
				'product_id' => array(
					'type'    => 'number',
					'label'   => __( 'Product (0 = current)', 'kirki-woocommerce-bridge' ),
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'label'      => array(
					'type'    => 'text',
					'label'   => __( 'Button label', 'kirki-woocommerce-bridge' ),
					'default' => __( 'Order on WhatsApp', 'kirki-woocommerce-bridge' ),
				),
				'qty'        => array(
					'type'    => 'number',
					'label'   => __( 'Quantity hint (0 = none)', 'kirki-woocommerce-bridge' ),
					'default' => 0,
					'min'     => 0,
					'max'     => 100000,
				),
			),
		);
		$defs['product-tier-price']     = array(
			'title'       => __( 'Tier (Reseller) Price', 'kirki-woocommerce-bridge' ),
			'description' => __( 'Shows the signed-in customer\'s tier price, or a note for everyone else.', 'kirki-woocommerce-bridge' ),
			'group'       => 'product',
			'context'     => 'product',
			'tag'         => 'div',
			'settings'    => array(
				'product_id'  => array(
					'type'    => 'number',
					'label'   => __( 'Product (0 = current)', 'kirki-woocommerce-bridge' ),
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'label'       => array(
					'type'    => 'text',
					'label'   => __( 'Label for tier customers', 'kirki-woocommerce-bridge' ),
					'default' => __( 'Your reseller price:', 'kirki-woocommerce-bridge' ),
				),
				'guest_text'  => array(
					'type'    => 'text',
					'label'   => __( 'Text for everyone else (empty hides it)', 'kirki-woocommerce-bridge' ),
					'default' => __( 'Reseller pricing available for approved resellers.', 'kirki-woocommerce-bridge' ),
				),
			),
		);
		return $defs;
	}

	/**
	 * Product for an element.
	 *
	 * @param array $settings Settings.
	 * @param array $options  Options.
	 * @return \WC_Product|null
	 */
	private static function product( $settings, $options ) {
		$product = Context::product( isset( $settings['product_id'] ) ? (int) $settings['product_id'] : 0, (array) $options );
		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Render the WhatsApp button.
	 *
	 * @param string $html     Unused.
	 * @param array  $settings Settings.
	 * @param array  $options  Options.
	 * @return string
	 */
	public static function render_whatsapp( $html, $settings, $options ) {
		$product = self::product( $settings, $options );
		$url     = self::whatsapp_url( $product, isset( $settings['qty'] ) ? (int) $settings['qty'] : 0 );
		if ( '' === $url ) {
			return '';
		}
		return sprintf(
			'<a class="kwi-whatsapp-order" href="%1$s" target="_blank" rel="noopener"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg><span>%2$s</span></a>',
			esc_url( $url ),
			esc_html( isset( $settings['label'] ) ? $settings['label'] : '' )
		);
	}

	/**
	 * Render the tier price note.
	 *
	 * @param string $html     Unused.
	 * @param array  $settings Settings.
	 * @param array  $options  Options.
	 * @return string
	 */
	public static function render_tier_price( $html, $settings, $options ) {
		$product = self::product( $settings, $options );
		if ( ! $product ) {
			return '';
		}
		$role = self::current_role();
		$tier = self::tier_price( $product, $role );
		if ( '' !== $tier ) {
			return sprintf(
				'<span class="kwi-label">%1$s</span> <span class="kwi-tier-amount">%2$s</span>',
				esc_html( $settings['label'] ),
				wp_kses_post( wc_price( wc_get_price_to_display( $product, array( 'price' => $tier ) ) ) )
			);
		}
		return '' === $settings['guest_text'] ? '' : '<span class="kwi-tier-note">' . esc_html( $settings['guest_text'] ) . '</span>';
	}

	/**
	 * Dynamic product fields.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function product_fields( $fields ) {
		$fields['whatsapp_url'] = array(
			'label'  => __( 'WhatsApp order link', 'kirki-woocommerce-bridge' ),
			'format' => 'url',
			'anchor' => true,
		);
		$fields['tier_price']   = array(
			'label'  => __( 'Tier price for a role (set role in Meta; empty = current user)', 'kirki-woocommerce-bridge' ),
			'format' => 'text',
			'anchor' => false,
		);
		return $fields;
	}

	/**
	 * Dynamic store fields.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function store_fields( $fields ) {
		$fields['whatsapp_url'] = array(
			'label'  => __( 'WhatsApp enquiry link', 'kirki-woocommerce-bridge' ),
			'format' => 'url',
			'anchor' => true,
		);
		return $fields;
	}

	/**
	 * Resolver: product whatsapp_url (Meta = quantity hint).
	 *
	 * @param string      $value   Value.
	 * @param \WC_Product $product Product.
	 * @param string      $meta    Meta.
	 * @return string
	 */
	public static function field_whatsapp_url( $value, $product, $meta = '' ) {
		return esc_url( self::whatsapp_url( $product, (int) $meta ) );
	}

	/**
	 * Resolver: product tier_price.
	 *
	 * @param string      $value   Value.
	 * @param \WC_Product $product Product.
	 * @param string      $meta    Role.
	 * @return string
	 */
	public static function field_tier_price( $value, $product, $meta = '' ) {
		$role = '' !== $meta ? sanitize_key( $meta ) : self::current_role();
		if ( '' !== $meta && ! current_user_can( 'manage_woocommerce' ) && $role !== self::current_role() ) {
			return '';
		}
		$tier = self::tier_price( $product, $role );
		return '' === $tier ? '' : html_entity_decode( wp_strip_all_tags( wc_price( $tier ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Resolver: store whatsapp_url.
	 *
	 * @return string
	 */
	public static function store_whatsapp_url() {
		return esc_url( self::whatsapp_url( null ) );
	}

	/* ------------------------------------------------------------------ Admin */

	/**
	 * Tier price inputs on the product General tab.
	 *
	 * @return void
	 */
	public static function admin_fields() {
		global $product_object;
		foreach ( self::roles() as $role ) {
			woocommerce_wp_text_input(
				array(
					'id'          => self::META_PREFIX . $role,
					'value'       => $product_object ? $product_object->get_meta( self::META_PREFIX . $role, true ) : '',
					/* translators: 1: role, 2: currency symbol. */
					'label'       => sprintf( __( '%1$s price (%2$s)', 'kirki-woocommerce-bridge' ), ucfirst( $role ), get_woocommerce_currency_symbol() ),
					'data_type'   => 'price',
					'desc_tip'    => true,
					'description' => __( 'Charged instead of the regular price to signed-in customers with this role. Leave empty to use the normal price.', 'kirki-woocommerce-bridge' ),
				)
			);
		}
	}

	/**
	 * Save tier inputs.
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public static function admin_save( $product ) {
		foreach ( self::roles() as $role ) {
			$key = self::META_PREFIX . $role;
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product save nonce.
				$product->update_meta_data( $key, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}
	}

	/**
	 * Variation tier inputs.
	 *
	 * @param int     $loop      Index.
	 * @param array   $data      Data.
	 * @param WP_Post $variation Variation post.
	 * @return void
	 */
	public static function admin_variation_fields( $loop, $data, $variation ) {
		foreach ( self::roles() as $role ) {
			woocommerce_wp_text_input(
				array(
					'id'            => self::META_PREFIX . $role . "_{$loop}",
					'name'          => self::META_PREFIX . $role . "[{$loop}]",
					'value'         => get_post_meta( $variation->ID, self::META_PREFIX . $role, true ),
					/* translators: %s: role. */
					'label'         => sprintf( __( '%s price', 'kirki-woocommerce-bridge' ), ucfirst( $role ) ),
					'data_type'     => 'price',
					'wrapper_class' => 'form-row form-row-full',
				)
			);
		}
	}

	/**
	 * Save variation tier inputs.
	 *
	 * @param int $variation_id Variation.
	 * @param int $i            Index.
	 * @return void
	 */
	public static function admin_variation_save( $variation_id, $i ) {
		foreach ( self::roles() as $role ) {
			$key = self::META_PREFIX . $role;
			if ( isset( $_POST[ $key ][ $i ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the variations nonce.
				update_post_meta( $variation_id, $key, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ $key ][ $i ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}
	}
}
