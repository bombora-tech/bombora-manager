<?php
/**
 * Znovuuložení trvalých odkazů na dálku (tlačítko v Bombora Cockpitu → Monitoring).
 *
 * POST /?rest_route=/wc-bombora/v1/permalinks – přihlášení klíčem REST API WooCommerce s oprávněním zápisu,
 * uživatel musí mít manage_woocommerce. Nic jiného koncový bod neumí a nemá žádné parametry: strukturu odkazů
 * nemění, jen znovu vytvoří pravidla přepisu (jako Nastavení → Trvalé odkazy → Uložit). Soubor .htaccess nemění.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Permalinks {

	const ROUTE_NAMESPACE = 'wc-bombora/v1'; // Předpona „wc-“: WooCommerce pro ni přijme přihlášení klíčem REST API.
	const ROUTE           = '/permalinks';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'is_our_request' ) );
	}

	/**
	 * Při rozbitých odkazech /wp-json/ nefunguje, proto se volá ?rest_route=. WooCommerce v této podobě adresy
	 * klíče jinak nepřijme.
	 *
	 * @param bool $is Rozhodnutí WooCommerce.
	 */
	public static function is_our_request( $is ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- jen porovnání, ověřuje se klíč.
		$route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? wp_unslash( $_GET['rest_route'] ) : '';
		return $is || '/' . self::ROUTE_NAMESPACE . self::ROUTE === $route;
	}

	public static function register(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save() {
		if ( ! get_option( 'permalink_structure' ) ) {
			return new \WP_Error( 'bombora_plain_permalinks', 'Web má nastavené jednoduché trvalé odkazy, není co uložit.', array( 'status' => 409 ) );
		}
		// WPML: pravidla se tvoří ve výchozím jazyce, stejně jako po uložení v administraci.
		$default_language = apply_filters( 'wpml_default_language', null );
		if ( $default_language ) {
			do_action( 'wpml_switch_language', $default_language );
		}
		$before = self::stored_rules();
		flush_rewrite_rules( false );
		$after    = self::stored_rules();
		$restored = false;
		// Pojistka: výrazně méně pravidel znamená, že se některý plugin nenačetl. Vrátit původní.
		if ( count( $before ) > 0 && count( $after ) < count( $before ) / 2 ) {
			update_option( 'rewrite_rules', $before );
			$restored = true;
		}
		$urls = self::sample_urls();
		if ( $default_language ) {
			do_action( 'wpml_switch_language', null );
		}
		if ( $restored ) {
			return new \WP_Error(
				'bombora_rules_dropped',
				sprintf( 'Nových pravidel je výrazně méně (%1$d místo %2$d), ponechána původní.', count( $after ), count( $before ) ),
				array( 'status' => 500 )
			);
		}
		return new \WP_REST_Response(
			array(
				'ok'      => count( $after ) > 0,
				'before'  => count( $before ),
				'after'   => count( $after ),
				'urls'    => $urls,
				'version' => BOMBORA_MANAGER_VERSION,
			)
		);
	}

	/**
	 * Pravidla přímo z databáze: WPML je při čtení přes get_option() překládá do aktuálního jazyka.
	 */
	private static function stored_rules(): array {
		global $wpdb;
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'rewrite_rules' ) );
		$rules = null === $raw ? array() : maybe_unserialize( $raw );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Adresa jednoho produktu a jedné kategorie, na kterých volající ověří, že web funguje.
	 */
	private static function sample_urls(): array {
		$urls = array( home_url( '/' ) );
		$ids  = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $ids ) {
			$urls[] = get_permalink( $ids[0] );
			$terms  = get_the_terms( $ids[0], 'product_cat' );
			$link   = is_array( $terms ) && $terms ? get_term_link( reset( $terms ) ) : null;
			if ( is_string( $link ) ) {
				$urls[] = $link;
			}
		}
		return $urls;
	}
}
