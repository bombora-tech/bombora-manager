<?php
/**
 * Propojení článků jako překladů ve WPML na dálku (SEO specialista v Bombora Cockpitu).
 *
 * GET  /wp-json/wc-bombora/v1/translations?id=123 – jazyk článku a jeho překlady.
 * POST /wp-json/wc-bombora/v1/translations {original, translation, lang} – článek `translation` se stane překladem
 * článku `original` v jazyce `lang`.
 *
 * Přihlášení heslem aplikace, uživatel musí mít právo upravit všechny dotčené články. Jen typ „post“. Existující
 * propojení nemění, nic nemaže a obsahu článků se nedotýká.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Post_Translations {

	const ROUTE        = '/translations';
	const ELEMENT_TYPE = 'post_post'; // Typ „post“ v zápisu WPML.

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		$id = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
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
					'callback'            => array( __CLASS__, 'link' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'args'                => array(
						'original'    => $id,
						'translation' => $id,
						'lang'        => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 7,
							'required'  => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Základní právo; právo ke konkrétním článkům ověřuje check().
	 */
	public static function allowed(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * @param \WP_REST_Request $request Požadavek.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$error = self::check( $id );
		return $error ? $error : self::response( $id );
	}

	/**
	 * @param \WP_REST_Request $request Požadavek.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function link( \WP_REST_Request $request ) {
		$original    = (int) $request['original'];
		$translation = (int) $request['translation'];
		$lang        = (string) $request['lang'];

		$error = self::check( $original, $translation );
		if ( $error ) {
			return $error;
		}
		if ( $original === $translation ) {
			return new \WP_Error( 'bombora_same_post', 'Originál a překlad jsou stejný článek.', array( 'status' => 400 ) );
		}
		if ( ! in_array( $lang, self::active_languages(), true ) ) {
			return self::conflict( 'bombora_language_inactive', sprintf( 'Jazyk „%s“ není na webu aktivní.', $lang ) );
		}
		$source = self::details( $original );
		if ( ! $source ) {
			return self::conflict( 'bombora_original_without_language', sprintf( 'Článek %d nemá ve WPML nastavený jazyk.', $original ) );
		}
		$group = self::group( $source->trid );
		if ( isset( $group[ $lang ] ) ) {
			if ( $group[ $lang ] === $translation ) {
				return self::response( $original ); // Už propojeno, opakovaný požadavek nevadí.
			}
			return self::conflict( 'bombora_translation_exists', sprintf( 'Článek %1$d už má v jazyce „%2$s“ článek %3$d.', $original, $lang, $group[ $lang ] ) );
		}
		$current = self::details( $translation );
		if ( $current && ( $current->trid === $source->trid || count( self::group( $current->trid ) ) > 1 ) ) {
			return self::conflict( 'bombora_already_linked', sprintf( 'Článek %d už je propojený s jinými překlady.', $translation ) );
		}

		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $translation,
				'element_type'         => self::ELEMENT_TYPE,
				'trid'                 => $source->trid,
				'language_code'        => $lang,
				'source_language_code' => $source->language_code,
			)
		);

		$group = self::group( $source->trid );
		if ( ( $group[ $lang ] ?? 0 ) !== $translation ) {
			return new \WP_Error( 'bombora_not_linked', 'WPML propojení neuložilo.', array( 'status' => 500 ) );
		}
		return self::response( $original );
	}

	/**
	 * WPML je zapnuté, články existují, jsou typu „post“ a uživatel je smí upravit.
	 */
	private static function check( int ...$ids ): ?\WP_Error {
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) || ! has_action( 'wpml_set_element_language_details' ) ) {
			return new \WP_Error( 'bombora_no_wpml', 'Na webu není zapnuté WPML.', array( 'status' => 501 ) );
		}
		foreach ( $ids as $id ) {
			if ( 'post' !== get_post_type( $id ) ) {
				return new \WP_Error( 'bombora_post_not_found', sprintf( 'Článek %d neexistuje.', $id ), array( 'status' => 404 ) );
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return new \WP_Error( 'bombora_forbidden', sprintf( 'Článek %d nesmíte upravit.', $id ), array( 'status' => 403 ) );
			}
		}
		return null;
	}

	private static function conflict( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => 409 ) );
	}

	private static function response( int $id ): \WP_REST_Response {
		$details = self::details( $id );
		return new \WP_REST_Response(
			array(
				'id'           => $id,
				'lang'         => $details ? $details->language_code : null,
				'translations' => (object) ( $details ? array_filter( self::group( $details->trid ) ) : array() ),
			)
		);
	}

	/*
	 * Čte se přímo z tabulek WPML: filtry WPML mohou vynechat koncepty a soukromé články podle práv uživatele
	 * a výsledek drží v mezipaměti. Kontroly před propojením musí vidět všechno.
	 */

	/**
	 * Skupina překladů (trid) a jazyk článku.
	 */
	private static function details( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND element_id = %d", self::ELEMENT_TYPE, $id ) );
		if ( ! $row || ! $row->language_code ) {
			return null;
		}
		$row->trid = (int) $row->trid;
		return $row;
	}

	/**
	 * Články ve skupině překladů: jazyk => ID (0 = WPML má jazyk obsazený, ale bez článku).
	 *
	 * @return array<string,int>
	 */
	private static function group( int $trid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT language_code, element_id FROM {$wpdb->prefix}icl_translations WHERE trid = %d ORDER BY translation_id", $trid ) );
		return array_map( 'intval', array_column( (array) $rows, 'element_id', 'language_code' ) );
	}

	/**
	 * @return string[]
	 */
	private static function active_languages(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT code FROM {$wpdb->prefix}icl_languages WHERE active = 1" );
	}
}
