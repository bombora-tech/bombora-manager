<?php
/**
 * Synchronizace Eurofaktury pro Bombora Cockpit → Monitoring: poslední přístup a opětovné odeslání objednávky.
 *
 * GET /wp-json/wc-bombora/v1/eurofaktura – přihlášení klíčem REST API WooCommerce, stačí oprávnění ke čtení.
 * Eurofaktura stav synchronizace přes své API neposkytuje. Zapnutá synchronizace ale zapisuje zásoby každých pár
 * minut klíčem REST API, a WooCommerce si čas posledního použití klíče pamatuje.
 * Vrací jen název klíče, oprávnění a čas. Klíč ani jeho část nikdy.
 *
 * POST (order_id, topic) – klíč s oprávněním zápisu. Eurofaktura objednávku, kterou se jí nepodařilo načíst, sama
 * znovu nezkusí. Koncový bod proto jednou doručí stávající webhook WooCommerce pro tuto jednu objednávku.
 * Objednávku, její stav ani nastavení webhooku nemění a zákazníkovi nic neposílá. Adresu webhooku (obsahuje klíč) nevrací.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Eurofaktura_Access {

	const ROUTE = '/eurofaktura';

	const TOPICS = array( 'order.updated', 'order.created' );
	/** Nezaplacené, zrušené a rozpracované objednávky do Eurofaktury nepatří. */
	const SKIPPED_STATUSES = array( 'pending', 'cancelled', 'failed', 'refunded', 'trash', 'draft', 'auto-draft', 'checkout-draft', 'new' );
	/** WooCommerce webhook po sérii neúspěchů (výchozí 5) vypne. Opětovné odeslání k tomu nesmí přispět. */
	const MAX_FAILURES = 2;
	const LOCK_SECONDS = 600;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_rest_route(
			Permalinks::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'resend' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'args'                => array(
						'order_id' => array(
							'type'     => 'integer',
							'minimum'  => 1,
							'required' => true,
						),
						'topic'    => array(
							'type'     => 'string',
							'enum'     => self::TOPICS,
							'required' => true,
						),
					),
				),
			)
		);
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_woocommerce' );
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

	/**
	 * Doručí webhook Eurofaktury pro jednu objednávku. Kód chyby bombora_ef_* znamená, že se nic neodeslalo.
	 *
	 * @param \WP_REST_Request $request Požadavek.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resend( \WP_REST_Request $request ) {
		$order_id = (int) $request['order_id'];
		$topic    = (string) $request['topic'];
		$order    = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() ) {
			return self::refuse( 'bombora_ef_order', 'Objednávka v e-shopu není.', 404 );
		}
		if ( in_array( $order->get_status(), self::SKIPPED_STATUSES, true ) ) {
			return self::refuse( 'bombora_ef_status', 'Objednávka ve stavu „' . $order->get_status() . '“ se neodesílá.', 409 );
		}
		$webhook = self::webhook( $topic );
		if ( ! $webhook ) {
			return self::refuse( 'bombora_ef_webhook', 'Aktivní webhook Eurofaktury (' . $topic . ') na webu není.', 409 );
		}
		if ( $webhook->get_failure_count() > self::MAX_FAILURES ) {
			return self::refuse( 'bombora_ef_failing', 'Webhook Eurofaktury teď opakovaně selhává, další pokus by ho mohl vypnout.', 409 );
		}
		$lock = 'bombora_ef_resend_' . $order_id;
		if ( get_transient( $lock ) ) {
			return self::refuse( 'bombora_ef_locked', 'Objednávka se před chvílí už odeslala.', 409 );
		}
		set_transient( $lock, 1, self::LOCK_SECONDS );

		$result  = null;
		$capture = static function ( $http_args, $response, $duration, $arg, $webhook_id ) use ( &$result, $webhook ) {
			if ( (int) $webhook_id === $webhook->get_id() ) {
				$result = $response;
			}
		};
		add_action( 'woocommerce_webhook_delivery', $capture, 10, 5 );
		$webhook->deliver( $order_id );
		remove_action( 'woocommerce_webhook_delivery', $capture, 10 );

		$code     = null === $result || is_wp_error( $result ) ? 0 : (int) wp_remote_retrieve_response_code( $result );
		$response = new \WP_REST_Response(
			array(
				'ok'       => $code >= 200 && $code < 300,
				'order_id' => $order_id,
				'topic'    => $topic,
				'http'     => $code, // 0 = Eurofaktura neodpověděla.
				'version'  => BOMBORA_MANAGER_VERSION,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	private static function refuse( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private static function webhook( string $topic ): ?\WC_Webhook {
		$ids = \WC_Data_Store::load( 'webhook' )->search_webhooks(
			array(
				'status' => 'active',
				'limit'  => -1,
			)
		);
		foreach ( (array) $ids as $id ) {
			$webhook = wc_get_webhook( $id );
			$host    = $webhook ? strtolower( (string) wp_parse_url( $webhook->get_delivery_url(), PHP_URL_HOST ) ) : '';
			if ( $webhook && $topic === $webhook->get_topic() && ( 'eurofaktura.cz' === $host || str_ends_with( $host, '.eurofaktura.cz' ) ) ) {
				return $webhook;
			}
		}
		return null;
	}
}
