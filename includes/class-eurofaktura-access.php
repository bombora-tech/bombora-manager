<?php
/**
 * Kdy se Eurofaktura naposledy přihlásila do e-shopu (sekce Synchronizace Eurofaktury v Bombora Cockpitu → Monitoring).
 *
 * GET /wp-json/wc-bombora/v1/eurofaktura – přihlášení klíčem REST API WooCommerce, stačí oprávnění ke čtení.
 * Eurofaktura stav synchronizace přes své API neposkytuje. Zapnutá synchronizace ale zapisuje zásoby každých pár
 * minut klíčem REST API, a WooCommerce si čas posledního použití klíče pamatuje.
 * Vrací jen název klíče, oprávnění a čas. Klíč ani jeho část nikdy.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Eurofaktura_Access {

	const ROUTE = '/eurofaktura';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_rest_route(
			Permalinks::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'read' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	public static function read(): \WP_REST_Response {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT description, permissions, last_access FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s ORDER BY last_access DESC",
				'%' . $wpdb->esc_like( 'eurofaktura' ) . '%'
			)
		);
		$keys = array();
		foreach ( (array) $rows as $row ) {
			$keys[] = array(
				'name'        => (string) $row->description,
				'permissions' => (string) $row->permissions,
				// WooCommerce ukládá místní čas webu, Cockpit potřebuje UTC.
				'last_access' => $row->last_access ? get_gmt_from_date( $row->last_access, 'Y-m-d\TH:i:s\Z' ) : null,
			);
		}
		$response = new \WP_REST_Response(
			array(
				'keys'    => $keys,
				'version' => BOMBORA_MANAGER_VERSION,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
