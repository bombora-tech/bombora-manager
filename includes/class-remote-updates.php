<?php
/**
 * Aktualizace pluginů a šablon na dálku (sekce Aktualizace v Bombora Cockpitu → Monitoring).
 *
 * GET  /?rest_route=/wc-bombora/v1/updates            – co je k aktualizaci; ?refresh=1 se nejdřív zeptá zdrojů znovu.
 * POST /?rest_route=/wc-bombora/v1/updates            – aktualizuje jednu položku: type (plugin|theme), item, version.
 *      type=translations stáhne všechny čekající překlady (jazykové balíčky z wordpress.org), bez item a version.
 *
 * Přihlášení klíčem REST API WooCommerce (POST jen s oprávněním zápisu) a uživatel klíče musí smět aktualizovat.
 * Aktualizovat jde jen to, co je nainstalované a na co WordPress sám nabízí novou verzi, a to přesně na verzi, kterou
 * volající viděl. Adresu balíčku ani jinou verzi poslat nejde. Instalovat, zapínat, vypínat ani mazat neumí.
 *
 * Když web po aktualizaci přestane fungovat (HTTP 5xx nebo bez odpovědi tam, kde předtím odpovídal), vrátí se původní
 * soubory ze zálohy, kterou si WordPress při aktualizaci dělá sám (od 6.3). Databáze se nevrací. Rozbitý web by další
 * požadavek na opravu už nepřijal, proto se aktualizuje, jen když se web umí zavolat sám a zkontrolovat.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Remote_Updates {

	const ROUTE      = '/updates';
	const LOCK       = 'auto_updater'; // Zámek WordPressu: ruční a automatická aktualizace nepoběží zároveň.
	const LOCK_TIME  = 15 * MINUTE_IN_SECONDS;
	const PACKS_TIME = 60; // Po tolika sekundách se stahování překladů přeruší, volající pošle další požadavek.

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'is_our_request' ) );
	}

	/**
	 * WooCommerce v podobě adresy ?rest_route= klíče jinak nepřijme (viz Permalinks).
	 *
	 * @param bool $is Rozhodnutí WooCommerce.
	 */
	public static function is_our_request( $is ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- jen porovnání, ověřuje se klíč.
		$route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? wp_unslash( $_GET['rest_route'] ) : '';
		return $is || '/' . Permalinks::ROUTE_NAMESPACE . self::ROUTE === $route;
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
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'args'                => array(
						'type'    => array(
							'type'     => 'string',
							'enum'     => array( 'plugin', 'theme', 'translations' ),
							'required' => true,
						),
						'item'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'version' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
	}

	/**
	 * Schválně capability role, ne current_user_can( 'update_plugins' ): ta je při DISALLOW_FILE_MODS vždy zakázaná
	 * a Cockpit by místo důvodu (viz blocked()) dostal jen 403. Samotnou aktualizaci blocked() stejně zastaví.
	 */
	public static function allowed(): bool {
		$caps = wp_get_current_user()->allcaps;
		return current_user_can( 'manage_woocommerce' ) && ! empty( $caps['update_plugins'] ) && ! empty( $caps['update_themes'] )
			&& ( ! is_multisite() || is_super_admin() );
	}

	// ───────────── Přehled ─────────────

	public static function read( \WP_REST_Request $request ): \WP_REST_Response {
		self::load();
		if ( $request->get_param( 'refresh' ) ) {
			GitHub::clear_cache();
			self::refresh();
		}
		$items = array();
		foreach ( array( 'plugin', 'theme' ) as $type ) {
			foreach ( self::offers( $type ) as $id => $offer ) {
				$items[] = array(
					'type'        => $type,
					'item'        => $id,
					'name'        => $offer['name'],
					'version'     => $offer['version'],
					'new_version' => $offer['new_version'],
					'active'      => $offer['active'],
					'problem'     => self::problem( $offer ),
				);
			}
		}
		$checked  = array_filter(
			array_map(
				static function ( $name ) {
					$t = get_site_transient( $name );
					return is_object( $t ) && ! empty( $t->last_checked ) ? (int) $t->last_checked : 0;
				},
				array( 'update_plugins', 'update_themes' )
			)
		);
		$response = new \WP_REST_Response(
			array(
				'items'        => $items,
				'translations' => count( self::packs() ),
				'blocked'      => self::blocked(),
				'running'      => (int) get_option( self::LOCK . '.lock' ) > time() - self::LOCK_TIME, // Cockpit na ni po vypršení spojení počká.
				'checked'      => $checked ? gmdate( 'Y-m-d\TH:i:s\Z', min( $checked ) ) : null,
				'version'      => BOMBORA_MANAGER_VERSION,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Nová kontrola u zdrojů, i když WordPress kontroloval nedávno.
	 */
	private static function refresh(): void {
		$expire = static function ( $transient ) {
			if ( is_object( $transient ) ) {
				$transient               = clone $transient;
				$transient->last_checked = 0;
			}
			return $transient;
		};
		wp_version_check( array(), true ); // Překlady samotného WordPressu.
		foreach ( array( 'update_plugins' => 'wp_update_plugins', 'update_themes' => 'wp_update_themes' ) as $name => $check ) {
			$before = get_site_transient( $name );
			add_filter( 'site_transient_' . $name, $expire, 999 );
			$check();
			remove_filter( 'site_transient_' . $name, $expire, 999 );
			self::keep_offers( $name, $before );
		}
	}

	/**
	 * Některé placené pluginy hlásí novou verzi jen při kontrole z administrace. O takovou nabídku kontrola odsud
	 * nesmí připravit: vrátí se vše, o čem nová kontrola nic neví. Už nainstalované verze odfiltruje offers().
	 *
	 * @param string $name   update_plugins / update_themes.
	 * @param mixed  $before Nabídky před kontrolou.
	 */
	private static function keep_offers( string $name, $before ): void {
		$after = get_site_transient( $name );
		if ( ! is_object( $before ) || empty( $before->response ) || ! is_object( $after ) ) {
			return;
		}
		$response = isset( $after->response ) ? (array) $after->response : array();
		$missing  = array_diff_key( (array) $before->response, $response, isset( $after->no_update ) ? (array) $after->no_update : array() );
		if ( $missing ) {
			$after->response = $response + $missing;
			set_site_transient( $name, $after );
		}
	}

	/**
	 * Nainstalované položky, na které WordPress nabízí vyšší verzi.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function offers( string $type ): array {
		$transient = get_site_transient( 'plugin' === $type ? 'update_plugins' : 'update_themes' );
		$response  = is_object( $transient ) && ! empty( $transient->response ) ? (array) $transient->response : array();
		$installed = 'plugin' === $type ? get_plugins() : wp_get_themes();
		$out       = array();
		foreach ( $response as $id => $offer ) {
			$offer = (array) $offer;
			if ( ! isset( $installed[ $id ] ) || empty( $offer['new_version'] ) ) {
				continue;
			}
			$version = (string) $installed[ $id ]['Version'];
			if ( ! version_compare( (string) $offer['new_version'], $version, '>' ) ) {
				continue;
			}
			$out[ (string) $id ] = array(
				'name'         => wp_strip_all_tags( html_entity_decode( (string) $installed[ $id ]['Name'], ENT_QUOTES, 'UTF-8' ) ),
				'version'      => $version,
				'new_version'  => (string) $offer['new_version'],
				'active'       => 'plugin' === $type ? is_plugin_active( $id ) : in_array( $id, array( get_stylesheet(), get_template() ), true ),
				'package'      => ! empty( $offer['package'] ),
				'requires'     => is_string( $offer['requires'] ?? null ) ? $offer['requires'] : '',
				'requires_php' => is_string( $offer['requires_php'] ?? null ) ? $offer['requires_php'] : '',
			);
		}
		return $out;
	}

	/**
	 * Proč položku nejde aktualizovat (null = jde).
	 *
	 * @param array<string,mixed> $offer Položka z offers().
	 */
	private static function problem( array $offer ): ?string {
		if ( ! $offer['package'] ) {
			return 'Výrobce neposkytl balíček ke stažení, nejspíš chybí platná licence';
		}
		if ( '' !== $offer['requires'] && ! is_wp_version_compatible( $offer['requires'] ) ) {
			return 'Nová verze potřebuje WordPress ' . $offer['requires'];
		}
		if ( '' !== $offer['requires_php'] && ! is_php_version_compatible( $offer['requires_php'] ) ) {
			return 'Nová verze potřebuje PHP ' . $offer['requires_php'];
		}
		return null;
	}

	/**
	 * Proč na webu nejde aktualizovat nic (null = jde).
	 */
	private static function blocked(): ?string {
		if ( ! wp_is_file_mod_allowed( 'bombora_remote_updates' ) ) {
			return 'Web má změny souborů zakázané (DISALLOW_FILE_MODS)';
		}
		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) ) {
			return 'WordPress nemůže zapisovat soubory přímo, chce přihlášení přes FTP';
		}
		return null;
	}

	// ───────────── Aktualizace jedné položky ─────────────

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update( \WP_REST_Request $request ) {
		// Volající může mezitím vzdát čekání, rozdělaná aktualizace se dokončit musí.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
		}
		self::load();
		$blocked = self::blocked();
		if ( $blocked ) {
			return self::error( 'blocked', $blocked, 409 );
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::LOCK_TIME ) ) {
			return self::error( 'locked', 'Na webu právě běží jiná aktualizace', 409 );
		}
		$held    = true;
		$release = static function () use ( &$held ) {
			if ( $held ) {
				$held = false;
				\WP_Upgrader::release_lock( self::LOCK );
			}
		};
		register_shutdown_function( $release ); // I když aktualizace skončí fatální chybou.
		$result = 'translations' === $request['type']
			? self::run_translations()
			: self::run( (string) $request['type'], (string) $request['item'], (string) $request['version'] );
		$release();
		return $result;
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function run( string $type, string $id, string $version ) {
		$offer = self::offers( $type )[ $id ] ?? null;
		if ( ! $offer ) {
			$installed = self::installed_version( $type, $id );
			if ( $installed && version_compare( $installed, $version, '>=' ) ) {
				return self::done( $installed, $installed );
			}
			return self::error( 'no_update', 'WordPress pro tuto položku žádnou aktualizaci nenabízí', 409 );
		}
		if ( $offer['new_version'] !== $version ) {
			return self::error( 'other_version', sprintf( 'Web teď nabízí verzi %1$s místo %2$s', $offer['new_version'], $version ), 409 );
		}
		$problem = self::problem( $offer );
		if ( $problem ) {
			return self::error( 'not_possible', $problem, 409 );
		}

		$before = self::health();
		$unfit  = self::unfit( $before );
		if ( $unfit ) {
			return $unfit;
		}
		$skin   = new \WP_Ajax_Upgrader_Skin();
		// Mezipaměť s nabídkami zůstává: smazáním by zmizely i ostatní čekající aktualizace.
		$args = array( 'clear_update_cache' => false );
		remove_action( 'upgrader_process_complete', array( GitHub::class, 'clear_cache' ), 10 );
		$upgrader = 'plugin' === $type ? new \Plugin_Upgrader( $skin ) : new \Theme_Upgrader( $skin );
		$results  = $upgrader->bulk_upgrade( array( $id ), $args );
		$upgrader->maintenance_mode( false );

		$result = is_array( $results ) ? ( $results[ $id ] ?? null ) : $results;
		$now    = self::installed_version( $type, $id );
		if ( is_wp_error( $result ) || ! $result || $skin->get_errors()->has_errors() || $now !== $version ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : $skin->get_error_messages();
			if ( '' === trim( (string) $message ) ) {
				$message = $now && $now !== $offer['version'] ? sprintf( 'Po aktualizaci je na webu verze %s', $now ) : 'WordPress aktualizaci nedokončil';
			}
			return self::error( 'failed', wp_strip_all_tags( (string) $message ), 500 );
		}

		$broken = self::broken( $before );
		if ( $broken ) {
			return self::roll_back( $upgrader, $type, $id, $offer['version'], $broken );
		}
		self::forget_offer( $type, $id );
		return self::done( $offer['version'], $version );
	}

	/**
	 * Čekající překlady. Odložené (WordPress 7.2+) správce webu záměrně nechce.
	 *
	 * @return array<int,object>
	 */
	private static function packs(): array {
		$packs = array_filter( wp_get_translation_updates(), static fn( $p ) => ! empty( $p->package ) );
		if ( function_exists( 'wp_is_translation_update_deferred' ) ) {
			$packs = array_filter( $packs, static fn( $p ) => ! wp_is_translation_update_deferred( $p ) );
		}
		return array_values( $packs );
	}

	private static function pack_key( object $p ): string {
		return implode( '|', array( $p->type ?? '', $p->slug ?? '', $p->language ?? '', $p->version ?? '' ) );
	}

	/**
	 * Zeptá se wordpress.org na překlady k právě nainstalovaným verzím a stáhne je. Vrátit je nejde, mění se jen texty.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function run_translations() {
		self::refresh();
		$packs = self::packs();
		if ( ! $packs ) {
			return self::translated( 0, array(), 0 );
		}
		$before = self::health();
		$unfit  = self::unfit( $before );
		if ( $unfit ) {
			return $unfit;
		}
		remove_action( 'upgrader_process_complete', array( GitHub::class, 'clear_cache' ), 10 );
		$end    = time() + self::PACKS_TIME;
		$done   = array();
		$failed = array();
		foreach ( $packs as $pack ) {
			if ( ( $done || $failed ) && time() >= $end ) {
				break;
			}
			// Každý balíček zvlášť: společný běh u nezdařeného vrací výsledek toho předchozího.
			$upgrader = new \Language_Pack_Upgrader( new \WP_Ajax_Upgrader_Skin() );
			$results  = $upgrader->bulk_upgrade( array( $pack ), array( 'clear_update_cache' => false ) );
			if ( is_array( $results ) && is_array( $results[0] ?? null ) ) {
				$done[ self::pack_key( $pack ) ] = true;
			} else {
				$failed[] = ( $pack->slug ?? 'WordPress' ) . ' ' . ( $pack->language ?? '' );
			}
		}
		self::forget_packs( $done );
		$broken = self::broken( $before );
		if ( $broken ) {
			return self::error( 'broken', sprintf( 'Po stažení překladů web nefunguje (%s)', $broken ), 500 );
		}
		return self::translated( count( $done ), $failed, count( $packs ) - count( $done ) - count( $failed ) );
	}

	/**
	 * @param string[] $failed Balíčky, které se nepodařilo stáhnout.
	 */
	private static function translated( int $updated, array $failed, int $remaining ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'ok'        => true,
				'updated'   => $updated,
				'failed'    => $failed,
				'remaining' => $remaining,
			)
		);
	}

	/**
	 * @param array<string,bool> $done Klíče stažených balíčků.
	 */
	private static function forget_packs( array $done ): void {
		foreach ( array( 'update_core', 'update_plugins', 'update_themes' ) as $name ) {
			$transient = get_site_transient( $name );
			if ( ! is_object( $transient ) || empty( $transient->translations ) ) {
				continue;
			}
			$left = array_filter( $transient->translations, static fn( $p ) => ! isset( $done[ self::pack_key( (object) $p ) ] ) );
			if ( count( $left ) < count( $transient->translations ) ) {
				$transient->translations = array_values( $left );
				set_site_transient( $name, $transient );
			}
		}
	}

	private static function done( string $from, string $to ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'ok'   => true,
				'from' => $from,
				'to'   => $to,
			)
		);
	}

	private static function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( 'bombora_update_' . $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Vrátí soubory předchozí verze ze zálohy WordPressu (smaže se až na konci požadavku).
	 *
	 * @param \WP_Upgrader $upgrader Upgrader, který aktualizoval.
	 */
	private static function roll_back( \WP_Upgrader $upgrader, string $type, string $id, string $old, string $why ): \WP_Error {
		$upgrader->restore_temp_backup(
			array(
				array(
					'slug' => 'plugin' === $type ? dirname( $id ) : $id,
					'src'  => 'plugin' === $type ? WP_PLUGIN_DIR : get_theme_root( $id ),
					'dir'  => 'plugin' === $type ? 'plugins' : 'themes',
				),
			)
		);
		// Podle skutečného stavu na disku, ne podle návratové hodnoty (plugin z jednoho souboru zálohu nemá).
		if ( self::installed_version( $type, $id ) === $old ) {
			return self::error( 'rolled_back', sprintf( 'Po aktualizaci web nefungoval (%1$s). Vrácena verze %2$s.', $why, $old ), 500 );
		}
		return self::error( 'broken', sprintf( 'Po aktualizaci web nefunguje (%1$s) a verzi %2$s se nepodařilo vrátit.', $why, $old ), 500 );
	}

	private static function installed_version( string $type, string $id ): ?string {
		if ( 'plugin' === $type ) {
			wp_clean_plugins_cache( false );
			$plugins = get_plugins();
			return isset( $plugins[ $id ] ) ? (string) $plugins[ $id ]['Version'] : null;
		}
		wp_clean_themes_cache( false );
		$theme = wp_get_theme( $id );
		return $theme->exists() ? (string) $theme->get( 'Version' ) : null;
	}

	private static function forget_offer( string $type, string $id ): void {
		$name      = 'plugin' === $type ? 'update_plugins' : 'update_themes';
		$transient = get_site_transient( $name );
		if ( is_object( $transient ) && isset( $transient->response[ $id ] ) ) {
			unset( $transient->response[ $id ] );
			set_site_transient( $name, $transient );
		}
	}

	/**
	 * Stav webu zvenku: úvodní stránka, obchod a administrace (admin-ajax bez akce vrací 400, to je v pořádku).
	 *
	 * @return array<string,int> Adresa → HTTP kód, 0 = nedovolal se.
	 */
	private static function health(): array {
		$urls = array( home_url( '/' ), admin_url( 'admin-ajax.php' ) );
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		if ( $shop ) {
			$urls[] = $shop;
		}
		$out = array();
		foreach ( array_unique( $urls ) as $url ) {
			$code = self::status( $url );
			if ( ! self::alive( $code ) ) {
				sleep( 3 ); // Chvilkový výpadek nebo dobíhající režim údržby není rozbitý web.
				$code = self::status( $url );
			}
			$out[ $url ] = $code;
		}
		return $out;
	}

	/**
	 * Web, na kterém by se chyba po aktualizaci nepoznala, se neaktualizuje.
	 *
	 * @param array<string,int> $before Výsledek health().
	 */
	private static function unfit( array $before ): ?\WP_Error {
		$home = (int) reset( $before );
		if ( self::alive( $home ) ) {
			return null;
		}
		return self::error(
			'site_not_ok',
			$home ? sprintf( 'Úvodní stránka vrací HTTP %d už před aktualizací, nejdřív opravte web', $home )
				: 'Web se neumí zavolat sám, chyba po aktualizaci by se nepoznala. Aktualizujte v administraci webu',
			409
		);
	}

	/**
	 * Co po aktualizaci přestalo fungovat (null = nic).
	 *
	 * @param array<string,int> $before Výsledek health() před aktualizací.
	 */
	private static function broken( array $before ): ?string {
		foreach ( self::health() as $url => $code ) {
			if ( self::alive( $before[ $url ] ?? 0 ) && ! self::alive( $code ) ) {
				return $code ? sprintf( '%1$s vrací HTTP %2$d', $url, $code ) : $url . ' neodpovídá';
			}
		}
		return null;
	}

	private static function alive( int $code ): bool {
		return $code > 0 && $code < 500;
	}

	private static function status( string $url ): int {
		$response = wp_remote_get(
			add_query_arg( 'bombora-check', (string) wp_rand(), $url ), // Parametr obejde cache.
			array(
				'timeout'   => 20,
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	}

	private static function load(): void {
		// Jen potřebné soubory. Celé admin.php by po každé aktualizaci spouštělo novou kontrolu všech nabídek.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}
}
