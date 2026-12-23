<?php
/**
 * DPH u dopravy a balného podle zboží – jednotně na všech e-shopech a pro všechny země.
 *
 * Pravidlo: rozhoduje NEJVYŠŠÍ sazba placeného zboží v košíku. Stačí jeden produkt se základní
 * sazbou a doprava i balné ji mají také; když je v košíku jen zboží se sníženou sazbou, mají sníženou.
 * Sazby se berou z tabulek WooCommerce podle země zákazníka, nic se tu nenastavuje.
 *
 * Proč nestačí WooCommerce: při volbě „podle položek košíku“ dá přednost standardní třídě, a když v košíku
 * není, vezme první třídu v pořadí ze seznamu (FOOD před WINE) – bez ohledu na výši sazby.
 *
 * Cena s DPH pro zákazníka se nemění:
 *   - balné: přepočítá se základ,
 *   - doprava: Flexible Shipping a Packeta počítají s cenou s DPH samy; PPL výdejní místa, osobní odběr
 *     a paušální sazba mají pevný základ, proto se u nich přepočítá tady.
 *
 * Dýška, dobírky, cla na alkohol ani slev se to netýká. Poukazy (třída „voucher“) sazbu neurčují.
 * Platí jen s nastavením WooCommerce → Daň → Třída daně dopravy = podle položek košíku.
 *
 * Filtry:
 *   - bombora_ancillary_tax              bool     Vypnutí všeho: __return_false.
 *   - bombora_ancillary_tax_fee_pattern  string   Regulární výraz názvu balného.
 *   - bombora_ancillary_tax_net_methods  string[] Způsoby dopravy s cenou zadanou bez DPH.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Ancillary_Tax {

	/** Názvy balného na e-shopech: CZ/SK, DE, EN + FR, RU a „Small order fee“ (NL, PL, IT). */
	private const FEE_PATTERN = '/^\s*(baln[éeá]|verpackung|packaging|упаковк|small order fee)/iu';

	/** Způsoby dopravy, které mají v nastavení cenu bez DPH (WooCommerce DPH jen přičte). */
	private const NET_METHODS = array( 'ppl_parcelshop', 'local_pickup', 'flat_rate' );

	/** Skrytá meta sazby dopravy: „původní základ|upravený základ“ – ochrana proti opakovanému přepočtu. */
	private const RATE_META = '_bombora_net';

	/** Daňové třídy, které sazbu dopravy neurčují. */
	private const IGNORED_CLASSES = array( 'voucher' );

	public static function init(): void {
		add_filter( 'woocommerce_shipping_tax_class', array( __CLASS__, 'shipping_class' ), 20, 3 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'keep_gross' ), PHP_INT_MAX );
		// Až po všech pluginech, které poplatky přidávají.
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'fees' ), PHP_INT_MAX );
		add_action( 'woocommerce_checkout_create_order_shipping_item', array( __CLASS__, 'clean_order_item' ), PHP_INT_MAX );
		// Tlačítko „Přepočítat“ v administraci objednávky.
		add_action( 'woocommerce_order_item_shipping_after_calculate_taxes', array( __CLASS__, 'order_shipping' ), 20, 2 );
	}

	private static function enabled(): bool {
		return wc_tax_enabled()
			&& 'inherit' === get_option( 'woocommerce_shipping_tax_class' )
			&& (bool) apply_filters( 'bombora_ancillary_tax', true );
	}

	/* ------------------------------------------------------------------ Košík */

	/**
	 * Třída daně dopravy v košíku.
	 *
	 * @param string|null $tax_class Třída vybraná WooCommerce.
	 * @param mixed       $cart      \WC_Cart|null.
	 * @param mixed       $customer  \WC_Customer|null.
	 */
	public static function shipping_class( $tax_class, $cart = null, $customer = null ) {
		if ( null === $tax_class || ! $cart instanceof \WC_Cart || ! self::enabled() ) {
			return $tax_class;
		}
		return self::cart_class( $cart, $customer ) ?? $tax_class;
	}

	/**
	 * Doprava s pevným základem: cena s DPH jako při standardní sazbě (např. 99 Kč i s 12 %).
	 *
	 * @param mixed $rates \WC_Shipping_Rate[].
	 */
	public static function keep_gross( $rates ) {
		if ( ! is_array( $rates ) || ! $rates || ! self::enabled() ) {
			return $rates;
		}
		$customer = WC()->customer ?? null;
		if ( $customer && $customer->get_is_vat_exempt() ) {
			return $rates;
		}
		$methods  = (array) apply_filters( 'bombora_ancillary_tax_net_methods', self::NET_METHODS );
		$standard = self::shipping_rates( '', \WC_Tax::get_tax_location( '', $customer ) );
		$current  = \WC_Tax::get_shipping_tax_rates( null, $customer );
		if ( ! $standard ) {
			return $rates;
		}
		$same = self::same( $standard, $current );
		foreach ( $rates as $rate ) {
			if ( ! $rate instanceof \WC_Shipping_Rate || ! in_array( $rate->get_method_id(), $methods, true ) ) {
				continue;
			}
			$net = (float) $rate->get_cost();
			if ( $net <= 0 || ! $rate->get_taxes() ) { // Zdarma nebo nezdanitelná doprava.
				continue;
			}
			// Filtr může na stejných sazbách proběhnout vícekrát – vždy se vychází z původního základu.
			$original = self::original_net( $rate, $net );
			if ( null !== $original ) {
				$net = $original;
			} elseif ( $same ) {
				continue;
			}
			$gross = self::gross( $net, $standard );
			$taxes = \WC_Tax::calc_tax( $gross, $current, true );
			$cost  = $gross - array_sum( $taxes );
			$rate->set_cost( $cost );
			$rate->set_taxes( $taxes );
			$rate->add_meta_data( self::RATE_META, $net . '|' . $cost );
		}
		return $rates;
	}

	/**
	 * Původní základ, pokud už sazba byla přepočítaná a cenu mezitím nezměnil jiný plugin; jinak null.
	 */
	private static function original_net( \WC_Shipping_Rate $rate, float $cost ): ?float {
		$meta = $rate->get_meta_data();
		$bits = explode( '|', (string) ( $meta[ self::RATE_META ] ?? '' ) );
		return 2 === count( $bits ) && abs( (float) $bits[1] - $cost ) < 0.0001 ? (float) $bits[0] : null;
	}

	/**
	 * Pomocná meta se do objednávky neukládá.
	 *
	 * @param mixed $item \WC_Order_Item_Shipping.
	 */
	public static function clean_order_item( $item ): void {
		if ( $item instanceof \WC_Order_Item_Shipping ) {
			$item->delete_meta_data( self::RATE_META );
		}
	}

	/**
	 * Balné: stejná třída jako doprava, cena s DPH beze změny.
	 *
	 * @param mixed $cart \WC_Cart.
	 */
	public static function fees( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ! self::enabled() ) {
			return;
		}
		$customer = $cart->get_customer();
		if ( $customer && $customer->get_is_vat_exempt() ) {
			return;
		}
		$fees = array_filter( $cart->get_fees(), array( __CLASS__, 'is_packaging' ) );
		if ( ! $fees ) {
			return;
		}
		$class = self::cart_class( $cart, $customer );
		if ( null === $class ) {
			return;
		}
		$goods = \WC_Tax::get_rates( $class, $customer );

		foreach ( $fees as $fee ) {
			$rates = \WC_Tax::get_rates( $fee->tax_class, $customer );
			if ( self::same( $rates, $goods ) ) {
				continue;
			}
			$gross          = self::gross( (float) $fee->amount, $rates );
			$fee->tax_class = $class;
			$fee->amount    = $gross - array_sum( \WC_Tax::calc_tax( $gross, $goods, true ) );
		}
	}

	/* ------------------------------------------------------------------ Objednávka v administraci */

	/**
	 * Přepočet objednávky používá vlastní výběr třídy bez filtru – použije se stejné pravidlo.
	 *
	 * @param mixed $item \WC_Order_Item_Shipping.
	 * @param mixed $for  Země, PSČ a třída.
	 */
	public static function order_shipping( $item, $for ): void {
		if ( ! $item instanceof \WC_Order_Item_Shipping || ! is_array( $for ) || 'taxable' !== $item->get_tax_status() || ! self::enabled() ) {
			return;
		}
		$order = $item->get_order();
		if ( ! $order ) {
			return;
		}
		$location = array( $for['country'], $for['state'], $for['postcode'], $for['city'] );
		$classes  = array();
		foreach ( $order->get_items() as $line ) {
			if ( (float) $line->get_total() > 0 && 'taxable' === $line->get_tax_status() ) {
				$classes[] = (string) $line->get_tax_class();
			}
		}
		$class = self::highest( $classes, static fn( $c ) => \WC_Tax::get_rates_from_location( $c, $location ) );
		if ( null === $class || $class === $for['tax_class'] ) {
			return;
		}
		$item->set_taxes( array( 'total' => \WC_Tax::calc_tax( (float) $item->get_total(), self::shipping_rates( $class, $location ), false ) ) );
	}

	/* ------------------------------------------------------------------ Pomocné */

	/** Třída s nejvyšší sazbou z placeného zboží v košíku; null = nic, podle čeho rozhodnout. */
	private static function cart_class( \WC_Cart $cart, $customer ): ?string {
		$classes = array();
		foreach ( $cart->get_cart() as $line ) {
			$product = $line['data'] ?? null;
			// Dárky a nulové řádky balíčků (WPC) sazbu neurčují.
			if ( $product instanceof \WC_Product && (float) $product->get_price() > 0 && $product->is_taxable() ) {
				$classes[] = (string) $product->get_tax_class();
			}
		}
		return self::highest( $classes, static fn( $c ) => \WC_Tax::get_rates( $c, $customer ) );
	}

	/**
	 * @param string[] $classes Třídy zboží.
	 * @param callable $rates   Vrátí sazby pro třídu.
	 */
	private static function highest( array $classes, callable $rates ): ?string {
		$best = null;
		$max  = -1.0;
		foreach ( array_diff( array_unique( $classes ), self::IGNORED_CLASSES ) as $class ) {
			$percent = self::percent( $rates( $class ) );
			if ( $percent > $max ) {
				$max  = $percent;
				$best = $class;
			}
		}
		return $best;
	}

	/**
	 * @param mixed $fee Poplatek z WC_Cart_Fees.
	 */
	private static function is_packaging( $fee ): bool {
		if ( ! is_object( $fee ) || empty( $fee->taxable ) || (float) $fee->amount <= 0 ) {
			return false;
		}
		$pattern = (string) apply_filters( 'bombora_ancillary_tax_fee_pattern', self::FEE_PATTERN, $fee );
		return 1 === preg_match( $pattern, html_entity_decode( (string) $fee->name, ENT_QUOTES, 'UTF-8' ) );
	}

	/** Částka s DPH přesně tak, jak ji WooCommerce zobrazí. */
	private static function gross( float $net, array $rates ): float {
		return round( $net, wc_get_price_decimals() ) + wc_round_tax_total( array_sum( \WC_Tax::calc_tax( $net, $rates, false ) ) );
	}

	/**
	 * @param string $class    Daňová třída.
	 * @param array  $location Země, stát, PSČ, město.
	 */
	private static function shipping_rates( string $class, array $location ): array {
		if ( 4 !== count( $location ) ) {
			return array();
		}
		list( $country, $state, $postcode, $city ) = array_values( $location );
		return (array) \WC_Tax::find_shipping_rates(
			array(
				'country'   => $country,
				'state'     => $state,
				'postcode'  => $postcode,
				'city'      => $city,
				'tax_class' => $class,
			)
		);
	}

	private static function same( $a, $b ): bool {
		return abs( self::percent( $a ) - self::percent( $b ) ) < 0.001;
	}

	/**
	 * @param mixed $rates Sazby z WC_Tax.
	 */
	private static function percent( $rates ): float {
		return (float) array_sum( array_map( 'floatval', wp_list_pluck( (array) $rates, 'rate' ) ) );
	}
}
