<?php
/**
 * Moduly „uvnitř“ Manageru: v seznamu Pluginy se zobrazuje jen Bombora Manager,
 * moduly z katalogu se spravují výhradně v Bombora → Moduly (aktivace, deaktivace,
 * smazání, aktualizace).
 *
 * Moduly zůstávají na disku jako samostatné pluginy (vlastní složka, vlastní GitHub release),
 * jen jsou skryté ze seznamu. Po deaktivaci Manageru se v seznamu znovu objeví.
 * Vypnutí skrývání: define( 'BOMBORA_SHOW_MODULE_PLUGINS', true ); ve wp-config.php.
 *
 * @package Bombora\Manager
 */

namespace Bombora\Manager;

defined( 'ABSPATH' ) || exit;

final class Modules {

	public const TOGGLE = 'bombora_module_toggle';
	public const DELETE = 'bombora_module_delete';

	public static function init(): void {
		add_action( 'admin_post_' . self::TOGGLE, array( __CLASS__, 'toggle' ) );
		add_action( 'admin_post_' . self::DELETE, array( __CLASS__, 'delete' ) );

		if ( defined( 'BOMBORA_SHOW_MODULE_PLUGINS' ) && BOMBORA_SHOW_MODULE_PLUGINS ) {
			return;
		}
		add_filter( 'all_plugins', array( __CLASS__, 'hide' ) );
		add_action( 'after_plugin_row_' . BOMBORA_MANAGER_BASENAME, array( __CLASS__, 'manager_row' ), 10, 0 );
	}

	/**
	 * Soubory pluginů všech modulů (nová i stará složka), kromě samotného Manageru.
	 *
	 * @return array<string,string> soubor => slug
	 */
	public static function files(): array {
		$out = array();
		foreach ( Catalog::all() as $slug => $m ) {
			if ( ! empty( $m['core'] ) ) {
				continue;
			}
			$out[ $m['file'] ] = $slug;
			if ( ! empty( $m['legacy'] ) ) {
				$out[ $m['legacy'] ] = $slug;
			}
		}
		return $out;
	}

	/**
	 * Filtr seznamu Pluginy (jen tabulka v administraci – get_plugins(), aktivace ani aktualizace ho nepoužívají).
	 *
	 * @param mixed $plugins Pluginy.
	 * @return mixed
	 */
	public static function hide( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}
		return array_diff_key( $plugins, self::files() );
	}

	/**
	 * Řádek pod Bombora Managerem v seznamu Pluginy: nainstalované moduly + čekající aktualizace.
	 */
	public static function manager_row(): void {
		$updates = get_site_transient( 'update_plugins' );
		$items   = array();
		$pending = 0;
		foreach ( Catalog::all() as $m ) {
			if ( ! empty( $m['core'] ) ) {
				continue;
			}
			$st = Catalog::install_state( $m );
			if ( ! $st ) {
				continue;
			}
			$label = $m['name'] . ' ' . $st['data']['Version'];
			if ( ! is_plugin_active( $st['file'] ) ) {
				$label .= ' (' . __( 'inactive', 'bombora-manager' ) . ')';
			}
			if ( is_object( $updates ) && isset( $updates->response[ $st['file'] ] ) ) {
				++$pending;
				/* translators: %s: version */
				$label .= ' → ' . sprintf( __( 'update %s', 'bombora-manager' ), $updates->response[ $st['file'] ]->new_version );
			}
			$items[] = $label;
		}

		$table   = _get_list_table( 'WP_Plugins_List_Table' );
		$colspan = $table ? $table->get_column_count() : 4;
		$active  = is_plugin_active( BOMBORA_MANAGER_BASENAME ) ? ' active' : '';
		$url     = admin_url( 'admin.php?page=' . Admin::PAGE );
		?>
		<tr class="plugin-update-tr<?php echo esc_attr( $active ); ?> bombora-modules-tr">
			<td colspan="<?php echo (int) $colspan; ?>" class="plugin-update colspanchange">
				<div class="notice inline notice-alt <?php echo $pending ? 'notice-warning' : 'notice-info'; ?>">
					<p>
						<strong><?php esc_html_e( 'Modules:', 'bombora-manager' ); ?></strong>
						<?php echo $items ? esc_html( implode( ' · ', $items ) ) : esc_html__( 'none installed', 'bombora-manager' ); ?>
						— <a href="<?php echo esc_url( $url ); ?>">
							<?php
							echo $pending
								/* translators: %d: number of modules with an update */
								? esc_html( sprintf( _n( 'Update %d module', 'Update %d modules', $pending, 'bombora-manager' ), $pending ) )
								: esc_html__( 'Manage modules', 'bombora-manager' );
							?>
						</a>
					</p>
				</div>
			</td>
		</tr>
		<?php
	}

	private static function back( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . Admin::PAGE ) ) );
		exit;
	}

	private static function fail( string $message ): void {
		set_transient( 'bombora_err_' . get_current_user_id(), wp_strip_all_tags( $message ), 120 );
		self::back( array( 'bombora-msg' => 'action-error' ) );
	}

	/**
	 * Modul a jeho skutečně nainstalovaný soubor z požadavku (ověří nonce).
	 *
	 * @return array{0:string,1:array<string,string>,2:array{file:string,legacy:bool,data:array<string,string>}}
	 */
	private static function from_request( string $action ): array {
		// phpcs:ignore WordPress.Security.NonceVerification -- nonce se ověří hned níže (závisí na modulu).
		$slug = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		check_admin_referer( $action . '_' . $slug );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$m  = Catalog::get( $slug );
		$st = $m && empty( $m['core'] ) ? Catalog::install_state( $m ) : null;
		if ( ! $st ) {
			self::back( array( 'bombora-msg' => 'invalid' ) );
		}
		return array( $slug, $m, $st );
	}

	public static function toggle(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bombora-manager' ), 403 );
		}
		list( $slug, , $st ) = self::from_request( self::TOGGLE );
		$file                 = $st['file'];

		if ( is_plugin_active( $file ) ) {
			if ( is_plugin_active_for_network( $file ) ) {
				self::fail( __( 'Network-activated modules must be managed in Network Admin.', 'bombora-manager' ) );
			}
			deactivate_plugins( $file );
			self::back( array( 'bombora-msg' => 'deactivated', 'module' => $slug ) );
		}

		$result = activate_plugin( $file, '', false, false );
		if ( is_wp_error( $result ) ) {
			self::fail( $result->get_error_message() );
		}
		self::back( array( 'bombora-msg' => 'activated', 'module' => $slug ) );
	}

	public static function delete(): void {
		if ( ! current_user_can( 'delete_plugins' ) || ! Installer::file_mods_allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bombora-manager' ), 403 );
		}
		list( $slug, $m, $st ) = self::from_request( self::DELETE );

		$files = array( $st['file'] );
		if ( ! empty( $m['legacy'] ) && $st['file'] !== $m['legacy'] && Catalog::installed( $m['legacy'] ) ) {
			$files[] = $m['legacy'];
		}
		foreach ( $files as $f ) {
			if ( is_plugin_active( $f ) ) {
				self::fail( __( 'Deactivate the module before deleting it.', 'bombora-manager' ) );
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			self::fail( __( 'Direct file access is required to delete the module.', 'bombora-manager' ) );
		}
		$result = delete_plugins( $files );
		if ( true !== $result ) {
			self::fail( is_wp_error( $result ) ? $result->get_error_message() : __( 'The module could not be deleted.', 'bombora-manager' ) );
		}
		wp_clean_plugins_cache( true );
		self::back( array( 'bombora-msg' => 'deleted', 'module' => $slug ) );
	}

	/**
	 * Tlačítko (POST formulář) akce modulu na kartě.
	 */
	public static function button( string $action, string $slug, string $label, string $class, string $confirm = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="module" value="<?php echo esc_attr( $slug ); ?>">
			<?php wp_nonce_field( $action . '_' . $slug ); ?>
			<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
