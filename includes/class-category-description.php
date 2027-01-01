<?php
/**
 * Uložení popisu kategorie produktů i s nadpisy, seznamy a tabulkami (SEO specialista v Bombora Cockpitu).
 *
 * GET  /wp-json/wc-bombora/v1/category-description?id=12 – popis kategorie tak, jak je uložený.
 * POST /wp-json/wc-bombora/v1/category-description {id, description, expected} – uloží nový popis.
 *
 * WordPress mimo administraci ořeže popis kategorie na pár značek (wp_filter_kses). Tady projde tím, co je povolené
 * v obsahu článku (wp_kses_post), tedy bez skriptů a formulářů. Značky, které by neprošly, se odmítnou a neuloží se nic.
 * `expected` je popis, který volající na webu viděl: když ho mezitím někdo změnil, nic se nepřepíše.
 * Mění jen popis, ne název, adresu ani nadřazenou kategorii.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Category_Description {

	const ROUTE      = '/category-description';
	const TAXONOMY   = 'product_cat';
	const MAX_LENGTH = 200000;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		$id   = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);
		$html = array(
			'type'      => 'string',
			'maxLength' => self::MAX_LENGTH,
			'required'  => true,
		);
		register_rest_route(
			Permalinks::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'args'                => array( 'id' => $id ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'args'                => array(
						'id'          => $id,
						'description' => $html,
						'expected'    => $html,
					),
				),
			)
		);
	}

	public static function allowed(): bool {
		return current_user_can( 'edit_product_terms' );
	}

	/**
	 * @param \WP_REST_Request $request Požadavek.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read( \WP_REST_Request $request ) {
		$term = self::term( (int) $request['id'] );
		return is_wp_error( $term ) ? $term : self::response( $term );
	}

	/**
	 * @param \WP_REST_Request $request Požadavek.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$html = (string) $request['description'];
		$term = self::term( $id );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		if ( $term->description !== (string) $request['expected'] ) {
			return new \WP_Error( 'bombora_description_changed', 'Popis kategorie se mezitím změnil, nic se neuložilo.', array( 'status' => 409 ) );
		}
		if ( self::tags( wp_kses_post( $html ) ) !== self::tags( $html ) ) {
			return new \WP_Error( 'bombora_html_not_allowed', 'Popis obsahuje značky nebo atributy, které WordPress v obsahu nepovoluje. Nic se neuložilo.', array( 'status' => 400 ) );
		}

		// Jen po dobu tohoto uložení: místo přísného filtru ten, který platí pro obsah článků.
		$strict = has_filter( 'pre_term_description', 'wp_filter_kses' );
		if ( false !== $strict ) {
			remove_filter( 'pre_term_description', 'wp_filter_kses', $strict );
		}
		add_filter( 'pre_term_description', 'wp_filter_post_kses', 9 );
		try {
			$result = wp_update_term( $id, self::TAXONOMY, array( 'description' => wp_slash( $html ) ) );
		} finally {
			remove_filter( 'pre_term_description', 'wp_filter_post_kses', 9 );
			if ( false !== $strict ) {
				add_filter( 'pre_term_description', 'wp_filter_kses', $strict );
			}
		}
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 500 ) );
			return $result;
		}
		$term = self::term( $id );
		return is_wp_error( $term ) ? $term : self::response( $term );
	}

	/**
	 * Kategorie s neupraveným popisem. WPML může podle jazyka požadavku vrátit jinou kategorii, tu nepustí dál.
	 *
	 * @return \WP_Term|\WP_Error
	 */
	private static function term( int $id ) {
		$term = get_term( $id, self::TAXONOMY );
		if ( ! $term instanceof \WP_Term || $term->term_id !== $id ) {
			return new \WP_Error( 'bombora_category_not_found', sprintf( 'Kategorie %d v tomto jazyce neexistuje.', $id ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_term', $id ) ) {
			return new \WP_Error( 'bombora_forbidden', sprintf( 'Kategorii %d nesmíte upravit.', $id ), array( 'status' => 403 ) );
		}
		return $term;
	}

	/**
	 * Značky s názvy atributů v pořadí. Úpravy, které nic nemažou (uvozovky, entity), se nepočítají.
	 *
	 * @return string[]
	 */
	private static function tags( string $html ): array {
		$out  = array();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$names = $tags->is_tag_closer() ? array( '/' ) : (array) $tags->get_attribute_names_with_prefix( '' );
			sort( $names );
			$out[] = $tags->get_tag() . ' ' . implode( ' ', $names );
		}
		return $out;
	}

	private static function response( \WP_Term $term ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'id'          => $term->term_id,
				'description' => $term->description,
			)
		);
	}
}
