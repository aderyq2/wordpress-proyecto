<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Price_Manager_Admin {
	private const NONCE_ACTION = 'ruana_price_manager_settings';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ruana_pm_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ruana_pm_reset', array( __CLASS__, 'reset' ) );
	}

	public static function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'RUANA Price Manager', 'ruana-price-manager' ),
			__( 'RUANA Price Manager', 'ruana-price-manager' ),
			'manage_woocommerce',
			'ruana-price-manager',
			array( __CLASS__, 'page' )
		);
	}

	public static function assets( string $hook ): void {
		if ( 'woocommerce_page_ruana-price-manager' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ruana-price-manager-admin', RUANA_PM_URL . 'assets/css/admin.css', array(), RUANA_PM_VERSION );
		wp_enqueue_script( 'ruana-price-manager-admin', RUANA_PM_URL . 'assets/js/admin.js', array(), RUANA_PM_VERSION, true );
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = Ruana_Price_Manager::settings();
		$count    = self::affected_products_count();
		$status   = sanitize_key( (string) ( $_GET['ruana_pm_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ruana-pm-wrap">
			<h1><?php esc_html_e( 'RUANA Price Manager', 'ruana-price-manager' ); ?></h1>
			<p class="ruana-pm-lead"><?php esc_html_e( 'Aplica un incremento global sin sobrescribir los precios originales de WooCommerce.', 'ruana-price-manager' ); ?></p>
			<?php if ( 'saved' === $status ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuración guardada.', 'ruana-price-manager' ); ?></p></div><?php endif; ?>
			<?php if ( 'reset' === $status ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuración restablecida.', 'ruana-price-manager' ); ?></p></div><?php endif; ?>

			<div class="ruana-pm-grid">
				<section class="ruana-pm-card">
					<div class="ruana-pm-card-head"><h2><?php esc_html_e( 'Configuración global', 'ruana-price-manager' ); ?></h2><span class="ruana-pm-status <?php echo $settings['enabled'] ? 'is-active' : ''; ?>"><span></span><?php echo esc_html( $settings['enabled'] ? __( 'Activo', 'ruana-price-manager' ) : __( 'Inactivo', 'ruana-price-manager' ) ); ?></span></div>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="ruana_pm_save">
						<?php wp_nonce_field( self::NONCE_ACTION ); ?>
						<label class="ruana-pm-toggle"><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?>><span class="ruana-pm-switch" aria-hidden="true"></span><span><?php esc_html_e( 'Activar incremento global', 'ruana-price-manager' ); ?></span></label>
						<label class="ruana-pm-field" for="ruana-pm-percentage"><span><?php esc_html_e( 'Porcentaje de incremento', 'ruana-price-manager' ); ?></span><span class="ruana-pm-input"><input id="ruana-pm-percentage" name="percentage" type="number" min="0" max="1000" step="0.01" value="<?php echo esc_attr( (string) $settings['percentage'] ); ?>" required><b>%</b></span></label>
						<p class="description"><?php esc_html_e( 'Se calcula siempre sobre el precio original almacenado. Rango permitido: 0% a 1000%.', 'ruana-price-manager' ); ?></p>
						<?php submit_button( __( 'Guardar configuración', 'ruana-price-manager' ), 'primary', 'submit', false ); ?>
					</form>
					<form class="ruana-pm-reset" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" onsubmit="return window.confirm('<?php echo esc_js( __( '¿Restablecer y desactivar el incremento?', 'ruana-price-manager' ) ); ?>');">
						<input type="hidden" name="action" value="ruana_pm_reset"><?php wp_nonce_field( self::NONCE_ACTION ); ?>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Restablecer configuración', 'ruana-price-manager' ); ?></button>
					</form>
				</section>

				<aside class="ruana-pm-card ruana-pm-preview" data-currency="S/">
					<h2><?php esc_html_e( 'Vista previa', 'ruana-price-manager' ); ?></h2>
					<div class="ruana-pm-example"><div><span><?php esc_html_e( 'Precio original', 'ruana-price-manager' ); ?></span><strong id="ruana-pm-base">S/ 100.00</strong></div><div><span><?php esc_html_e( 'Utilidad adicional', 'ruana-price-manager' ); ?></span><strong id="ruana-pm-profit">S/ 0.00</strong></div><div class="is-total"><span><?php esc_html_e( 'Precio final', 'ruana-price-manager' ); ?></span><strong id="ruana-pm-final">S/ 100.00</strong></div></div>
					<div class="ruana-pm-count"><strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong><span><?php esc_html_e( 'productos publicados con precio', 'ruana-price-manager' ); ?></span></div>
					<p><?php esc_html_e( 'Los productos y variaciones futuros se incluyen automáticamente.', 'ruana-price-manager' ); ?></p>
				</aside>
			</div>
		</div>
		<?php
	}

	public static function save(): void {
		self::authorize();
		$percentage = Ruana_Price_Manager::sanitize_percentage( wp_unslash( $_POST['percentage'] ?? 0 ) );
		update_option(
			Ruana_Price_Manager::OPTION,
			array( 'enabled' => ! empty( $_POST['enabled'] ), 'percentage' => $percentage ),
			false
		);
		self::invalidate_prices();
		self::redirect( 'saved' );
	}

	public static function reset(): void {
		self::authorize();
		update_option( Ruana_Price_Manager::OPTION, array( 'enabled' => false, 'percentage' => 0.0 ), false );
		self::invalidate_prices();
		self::redirect( 'reset' );
	}

	private static function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tiene permisos para gestionar precios.', 'ruana-price-manager' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	private static function invalidate_prices(): void {
		Ruana_Price_Manager_Pricing::reset_runtime_cache();
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'product', true );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
	}

	private static function redirect( string $status ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ruana-price-manager', 'ruana_pm_status' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function affected_products_count(): int {
		global $wpdb;
		$sql = "SELECT COUNT(DISTINCT products.ID)
			FROM {$wpdb->posts} products
			WHERE products.post_type = 'product'
			AND products.post_status = 'publish'
			AND (
				EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = products.ID AND pm.meta_key = '_price' AND pm.meta_value <> '')
				OR EXISTS (SELECT 1 FROM {$wpdb->posts} variations INNER JOIN {$wpdb->postmeta} vpm ON vpm.post_id = variations.ID AND vpm.meta_key = '_price' AND vpm.meta_value <> '' WHERE variations.post_parent = products.ID AND variations.post_type = 'product_variation' AND variations.post_status = 'publish')
			)";
		return max( 0, (int) $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}

