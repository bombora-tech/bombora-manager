<?php
/**
 * Katalog modulů Bombora. Zdroje (GitHub repa) jsou pevně v kódu – administrace ani databáze
 * nemohou podstrčit jiný zdroj instalace.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Catalog {

	/**
	 * @return array<string,array<string,string>> Klíč = složka pluginu. „legacy“ = původní soubor pluginu před přejmenováním na bombora-*.
	 */
	public static function all(): array {
		return array(
			'bombora-manager'          => array(
				'name'     => 'Bombora Manager',
				'desc'     => self::t( 'Central management and secure updates of all Bombora plugins.' ),
				'file'     => 'bombora-manager/bombora-manager.php',
				'repo'     => 'bombora-tech/bombora-manager',
				'asset'    => 'bombora-manager.zip',
				'settings' => 'admin.php?page=bombora',
				'icon'     => 'admin-generic',
				'core'     => '1',
			),
			'bombora-cart-popup'       => array(
				'name'     => 'Bombora Cart Popup',
				'desc'     => self::t( 'Add-to-cart popup with quantity editing, free shipping bar and suggested products.' ),
				'file'     => 'bombora-cart-popup/bombora-cart-popup.php',
				'repo'     => 'bombora-tech/bombora-cart-popup',
				'asset'    => 'bombora-cart-popup.zip',
				'settings' => 'admin.php?page=bombora-cart-popup',
				'icon'     => 'cart',
			),
			'bombora-smart-search'     => array(
				'name'     => 'Bombora Smart Search',
				'desc'     => self::t( 'Live product search with typo tolerance, popular searches and recommendations.' ),
				'file'     => 'bombora-smart-search/bombora-smart-search.php',
				'legacy'   => 'zg-smart-search/zg-smart-search.php',
				'repo'     => 'bombora-tech/bombora-smart-search',
				'asset'    => 'bombora-smart-search.zip',
				'settings' => 'admin.php?page=zgss-settings',
				'icon'     => 'search',
			),
			'bombora-wine-nutrition'   => array(
				'name'     => 'Bombora Wine Nutrition',
				'desc'     => self::t( 'EU wine nutrition declarations and ingredients, shared across shops by SKU.' ),
				'file'     => 'bombora-wine-nutrition/bombora-wine-nutrition.php',
				'legacy'   => 'wine-nutrition-manager/wine-nutrition-manager.php',
				'repo'     => 'bombora-tech/bombora-wine-nutrition',
				'asset'    => 'bombora-wine-nutrition.zip',
				'settings' => 'admin.php?page=wine-nutrition',
				'icon'     => 'list-view',
			),
			'bombora-read-more-toggle' => array(
				'name'     => 'Bombora Read More Toggle',
				'desc'     => self::t( 'The [read]…[/read] tag hides text behind a “Continue reading” button, translated into all shop languages.' ),
				'file'     => 'bombora-read-more-toggle/bombora-read-more-toggle.php',
				'legacy'   => 'read-more-toggle/read-more-toggle.php',
				'repo'     => 'bombora-tech/bombora-read-more-toogle',
				'asset'    => 'bombora-read-more-toggle.zip',
				'settings' => '',
				'icon'     => 'editor-insertmore',
			),
			'bombora-infinite-scroll'  => array(
				'name'     => 'Bombora Infinite Scroll',
				'desc'     => self::t( 'Automatic loading of more products in shop listings with a counter, progress bar and position restore.' ),
				'file'     => 'bombora-infinite-scroll/bombora-infinite-scroll.php',
				'repo'     => 'bombora-tech/bombora-infinite-scroll',
				'asset'    => 'bombora-infinite-scroll.zip',
				'settings' => 'admin.php?page=bombora-infinite-scroll',
				'icon'     => 'update',
			),
			'bombora-mergado-wpml'     => array(
				'name'     => 'Bombora Mergado WPML',
				'desc'     => self::t( 'Separate Mergado product feed for every WPML language, with cron and feed URLs per language.' ),
				'file'     => 'bombora-mergado-wpml/bombora-mergado-wpml.php',
				'repo'     => 'bombora-tech/mergado-wpml-support',
				'asset'    => 'bombora-mergado-wpml.zip',
				'settings' => 'admin.php?page=bombora-mergado-wpml',
				'icon'     => 'rss',
			),
			'bombora-b2b-agent'        => array(
				'name'     => 'Bombora B2B Agent',
				'desc'     => self::t( 'Wholesale (B2B): prices for approved partners only, company registration with ARES/VIES, CZ-only delivery rules, invoice payment with Eurofaktura proforma, multiple delivery addresses (branches) at checkout.' ),
				'file'     => 'bombora-b2b-agent/bombora-b2b-agent.php',
				'legacy'   => 'zg-b2b/zg-b2b.php',
				'repo'     => 'bombora-tech/bombora-b2b-agent',
				'asset'    => 'bombora-b2b-agent.zip',
				'settings' => 'admin.php?page=zg-b2b',
				'icon'     => 'businessperson',
			),
			'bombora-stripe-paypal'    => array(
				'name'     => 'Bombora PayPal via Stripe',
				'desc'     => self::t( 'PayPal at checkout processed by Stripe (no direct PayPal integration): automatic Stripe webhook, refunds made in Stripe recorded in orders, disputes put the order on hold.' ),
				'file'     => 'bombora-stripe-paypal/bombora-stripe-paypal.php',
				'repo'     => 'bombora-tech/stripe-paypal-support',
				'asset'    => 'bombora-stripe-paypal.zip',
				'settings' => 'admin.php?page=wc-settings&tab=checkout&section=bombora_stripe_paypal',
				'icon'     => 'money-alt',
			),
			'bombora-pricelist-export' => array(
				'name'     => 'Bombora Pricelist Export',
				'desc'     => self::t( 'Export products to PDF: wholesale price list (table) and photo catalogue in several styles, CZ/EN, CZK/EUR, in stock only or all, with logo and company contacts.' ),
				'file'     => 'bombora-pricelist-export/bombora-pricelist-export.php',
				'repo'     => 'bombora-tech/pricelist-export',
				'asset'    => 'bombora-pricelist-export.zip',
				'settings' => 'admin.php?page=bombora-pricelist',
				'icon'     => 'media-document',
			),
			'bombora-order-statuses'   => array(
				'name'     => 'Bombora Order Statuses',
				'desc'     => self::t( 'Custom order statuses (Packed, On the way, Ready for pickup, Returned to warehouse) with automatic customer emails and Email Template Customizer support. Do not deactivate while orders use these statuses.' ),
				'file'     => 'bombora-order-statuses/bombora-order-statuses.php',
				'repo'     => 'bombora-tech/stavy-objednavek-woo-nestandard',
				'asset'    => 'bombora-order-statuses.zip',
				'settings' => 'admin.php?page=bombora-order-statuses',
				'icon'     => 'flag',
			),
			'bombora-email-bg-style'   => array(
				'name'     => 'Email BG Style',
				'desc'     => self::t( 'Unified design of WooCommerce and WPLoyalty emails (order status ring, timeline, estimated delivery, tracking numbers, QR payment, recommended products) in CS/EN/RU. Replaces Email Template Customizer. Works with Bombora Order Statuses.' ),
				'file'     => 'bombora-email-bg-style/bombora-email-bg-style.php',
				'legacy'   => 'zgruzie-emails/zgruzie-emails.php',
				'repo'     => 'bombora-tech/bombora-email-bg-style',
				'asset'    => 'bombora-email-bg-style.zip',
				'settings' => 'admin.php?page=zg-emails-preview',
				'icon'     => 'email-alt',
			),
			'bombora-secops'           => array(
				'name'     => 'Bombora SecOps',
				'desc'     => self::t( 'Local security hardening: hides the REST API user list, blocks author enumeration, limits login attempts per IP, disables the file editor, hides WordPress/WPML versions, disables XML-RPC, adds security headers and blocks default WordPress files in .htaccess.' ),
				'file'     => 'bombora-secops/bombora-secops.php',
				'repo'     => 'bombora-tech/bombora-secops',
				'asset'    => 'bombora-secops.zip',
				'settings' => 'admin.php?page=bombora-secops',
				'icon'     => 'shield',
			),
			'bombora-phone-control'    => array(
				'name'     => 'Bombora Phone Control',
				'desc'     => self::t( 'Phone field at checkout: flag and dial code by address country, number check on the server, one saved format (+420601123456). Replaces Toret Phone; the module waits while Toret Phone is active.' ),
				'file'     => 'bombora-phone-control/bombora-phone-control.php',
				'repo'     => 'bombora-tech/phone-control',
				'asset'    => 'bombora-phone-control.zip',
				'settings' => '',
				'icon'     => 'phone',
			),
		);
	}

	/**
	 * Překlad jen po načtení textové domény (katalog se volá i z WP-Cronu před init).
	 */
	private static function t( string $text ): string {
		return did_action( 'init' ) ? translate( $text, 'bombora-manager' ) : $text; // phpcs:ignore WordPress.WP.I18n
	}

	/**
	 * @return array<string,string>|null
	 */
	public static function get( string $slug ): ?array {
		$all = self::all();
		return $all[ $slug ] ?? null;
	}

	/**
	 * Modul podle souboru pluginu (např. „zg-smart-search/zg-smart-search.php“).
	 *
	 * @return array{0:string,1:array<string,string>}|null
	 */
	public static function by_file( string $file ): ?array {
		foreach ( self::all() as $slug => $m ) {
			if ( $m['file'] === $file ) {
				return array( $slug, $m );
			}
		}
		return null;
	}

	/**
	 * Data nainstalovaného pluginu (nebo null).
	 *
	 * @return array<string,string>|null
	 */
	public static function installed( string $file ): ?array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		return $plugins[ $file ] ?? null;
	}

	/**
	 * Skutečně nainstalovaná podoba modulu: nová složka má přednost, jinak stará (legacy).
	 *
	 * @param array<string,string> $m Modul.
	 * @return array{file:string,legacy:bool,data:array<string,string>}|null
	 */
	public static function install_state( array $m ): ?array {
		$data = self::installed( $m['file'] );
		if ( $data ) {
			// Nová složka je na disku, ale běží stará (neaktivní nová) → modul se ještě musí převést.
			if ( ! empty( $m['legacy'] ) && is_plugin_active( $m['legacy'] ) && ! is_plugin_active( $m['file'] ) && self::installed( $m['legacy'] ) ) {
				return array( 'file' => $m['legacy'], 'legacy' => true, 'data' => (array) self::installed( $m['legacy'] ) );
			}
			return array( 'file' => $m['file'], 'legacy' => false, 'data' => $data );
		}
		if ( ! empty( $m['legacy'] ) ) {
			$data = self::installed( $m['legacy'] );
			if ( $data ) {
				return array( 'file' => $m['legacy'], 'legacy' => true, 'data' => $data );
			}
		}
		return null;
	}

	/**
	 * Je stará složka modulu ještě na disku (vedle nové)?
	 *
	 * @param array<string,string> $m Modul.
	 */
	public static function legacy_present( array $m ): bool {
		return ! empty( $m['legacy'] ) && null !== self::installed( $m['legacy'] );
	}
}
