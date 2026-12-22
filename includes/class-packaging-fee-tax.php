<?php
/**
 * DPH u balného / poplatku za malou objednávku podle zboží v košíku.
 *
 * Balné je vedlejší výdaj k dodání zboží (čl. 78 směrnice 2006/112/ES, § 36 zákona o DPH),
 * takže má sazbu zboží. Pravidla dopravy a platby ale umí jen jednu pevnou daňovou třídu.
 *
 * Když má VŠECHNO placené zboží v košíku stejnou nenulovou sazbu a balné jinou, převezme
 * balné daňovou třídu zboží. Částka s DPH, kterou zákazník platí, se nemění – přepočítá se základ.
 * Smíšené košíky (víc sazeb) a košíky jen s nulovou sazbou zůstávají beze změny.
 *
 * Dýška, dobírky, cla na alkohol ani slev se to netýká (rozhoduje název poplatku).
 *
 * Filtry:
 *   - bombora_packaging_fee_tax          bool   Vypnutí: __return_false.
 *   - bombora_packaging_fee_tax_pattern  string Regulární výraz názvu poplatku.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Packaging_Fee_Tax {

	/** Názvy balného na e-shopech: CZ/SK, DE, EN + FR, RU a „Small order fee“ (NL, PL, IT). */
	private const PATTERN = '/^\s*(baln[éeá]|verpackung|packaging|упаковк|small order fee)/iu';

	public static function init(): void {
		// Až po všech pluginech, které poplatky přidávají.
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'adjust' ), PHP_INT_MAX );
	}

	/**
	 * @param mixed $cart \WC_Cart.
	 */
	public static function adjust( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ! wc_tax_enabled() || ! apply_filters( 'bombora_packaging_fee_tax', true, $cart ) ) {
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
		$goods = self::goods_tax( $cart, $customer );
		if ( null === $goods ) {
			return;
		}

		foreach ( $fees as $fee ) {
			$rates = \WC_Tax::get_rates( $fee->tax_class, $customer );
			if ( abs( self::percent( $rates ) - $goods['percent'] ) < 0.001 ) {
				continue;
			}
			// Částka s DPH přesně tak, jak by ji zákazník viděl bez úpravy.
			$net   = (float) $fee->amount;
			$gross = round( $net, wc_get_price_decimals() ) + wc_round_tax_total( array_sum( \WC_Tax::calc_tax( $net, $rates, false ) ) );

			$fee->tax_class = $goods['class'];
			$fee->amount    = $gross - array_sum( \WC_Tax::calc_tax( $gross, $goods['rates'], true ) );
		}
	}

	/**
	 * @param mixed $fee Poplatek z WC_Cart_Fees.
	 */
	private static function is_packaging( $fee ): bool {
		if ( ! is_object( $fee ) || empty( $fee->taxable ) || (float) $fee->amount <= 0 ) {
			return false;
		}
		$pattern = (string) apply_filters( 'bombora_packaging_fee_tax_pattern', self::PATTERN, $fee );
		return 1 === preg_match( $pattern, html_entity_decode( (string) $fee->name, ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Společná sazba placeného zboží, nebo null (víc sazeb, nulová sazba, prázdný košík).
	 *
	 * @return array{class:string,rates:array,percent:float}|null
	 */
	private static function goods_tax( \WC_Cart $cart, $customer ): ?array {
		$found = null;
		foreach ( $cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			// Dárky a nulové řádky balíčků (WPC) sazbu neurčují.
			if ( ! $product instanceof \WC_Product || (float) $product->get_price() <= 0 ) {
				continue;
			}
			$class   = $product->is_taxable() ? (string) $product->get_tax_class() : '';
			$rates   = $product->is_taxable() ? \WC_Tax::get_rates( $class, $customer ) : array();
			$percent = self::percent( $rates );

			if ( null === $found ) {
				$found = array(
					'class'   => $class,
					'rates'   => $rates,
					'percent' => $percent,
				);
			} elseif ( abs( $found['percent'] - $percent ) >= 0.001 ) {
				return null;
			}
		}
		return $found && $found['percent'] > 0 ? $found : null;
	}

	/**
	 * @param array $rates Sazby z WC_Tax::get_rates().
	 */
	private static function percent( $rates ): float {
		return (float) array_sum( array_map( 'floatval', wp_list_pluck( (array) $rates, 'rate' ) ) );
	}
}
