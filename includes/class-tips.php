<?php
/**
 * Dýško v procentech (WPC Order Tip) z ceny zboží s DPH – jednotně na všech e-shopech.
 *
 * Plugin bere jako základ WC_Cart::get_subtotal(), tedy cenu bez DPH. Z košíku za 449 Kč tak 10 % dělalo
 * 37,11 Kč místo 44,90 Kč. Základ je tu mezisoučet zboží včetně DPH, před slevovými kupóny a bez dopravy
 * a poplatků, tedy stejné zboží, jaké plugin počítal dosud. Zákazníci bez DPH mají daň 0, takže se jim nic nemění.
 *
 * Pevných částek (např. 5 zł) se to netýká. Sazbu DPH dýška a zaokrouhlení určuje nastavení pluginu.
 *
 * Filtr: bombora_tip_from_gross  bool  Vypnutí: __return_false.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Tips {

	public static function init(): void {
		add_filter( 'wpcot_cart_subtotal', array( __CLASS__, 'gross_subtotal' ), 20 );
	}

	/**
	 * Základ pro procentní dýško.
	 *
	 * @param mixed $subtotal Mezisoučet zboží bez DPH.
	 */
	public static function gross_subtotal( $subtotal ) {
		$cart = WC()->cart ?? null;
		if ( ! $cart instanceof \WC_Cart || ! apply_filters( 'bombora_tip_from_gross', true ) ) {
			return $subtotal;
		}
		return round( (float) $cart->get_subtotal() + (float) $cart->get_subtotal_tax(), wc_get_price_decimals() );
	}
}
