<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/admin/class-ipwc-gp-admin.php
 */
/**
 * پنل مدیریت افزونه (منوی «پرداخت اقساطی» در وردپرس).
 *
 * نسخهٔ ۲ رابط کاربری: منطق ذخیره‌سازی، نام فیلدها، nonceها و اکشن‌ها با نسخهٔ قبل یکسان است
 * و فقط ظاهر و تجربهٔ کاربری تغییر کرده. استایل و اسکریپت در پوشهٔ assets/admin قرار دارند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'IPWC_GP_Admin' ) ) :

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	final class IPWC_GP_Admin {

		private static $hooks = array();

		private static $pages = array(
			'dashboard' => 'ipwc-gateway-pricing',
			'rules'     => 'hgp-gateway-rules',
			'gateways'  => 'hgp-gateway-list',
			'settings'  => 'hgp-gateway-settings',
		);

		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
			add_action( 'wp_ajax_ipwc_gp_admin_search_products', array( __CLASS__, 'ajax_search_products' ) );
			// آخرین لحظه قبل از چاپ نوتیف‌ها (in_admin_header قبل از admin_notices اجرا می‌شود)
			add_action( 'in_admin_header', array( __CLASS__, 'suppress_notices' ), PHP_INT_MAX );
		}

		/** آیا صفحه‌ی فعلی یکی از صفحات همین پنل است؟ */
		private static function is_own_page() {
			global $pagenow;
			if ( 'admin.php' !== $pagenow ) {
				return false;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فقط تشخیص صفحه.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			return in_array( $page, self::$pages, true );
		}

		/**
		 * حذف همه‌ی نوتیف‌های وردپرس و افزونه‌ها فقط در صفحات همین پنل.
		 * پیام‌های خود پنل (ذخیره شد / خطا) داخل صفحه چاپ می‌شوند و تحت تأثیر نیستند.
		 */
		public static function suppress_notices() {
			if ( ! self::is_own_page() ) {
				return;
			}
			foreach ( array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ) as $hook ) {
				remove_all_actions( $hook );
			}
		}

		/** آیکون اختصاصی منو (کارت پرداخت + درصد) */
		private static function icon() {
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M3 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm2.6 4a1.4 1.4 0 1 0 2.8 0 1.4 1.4 0 1 0-2.8 0zm6 4a1.4 1.4 0 1 0 2.8 0 1.4 1.4 0 1 0-2.8 0zm1.3-5.8L14 7.3l-6.9 6.5L6 12.7z"/></svg>';
			return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- روش استاندارد آیکون SVG منوی وردپرس.
		}

		public static function menu() {
			$cap  = 'manage_woocommerce';
			$cb   = array( __CLASS__, 'render' );
			$main = self::$pages['dashboard'];

			self::$hooks[] = add_menu_page( 'پرداخت اقساطی — تنظیم قیمت هر درگاه', 'پرداخت اقساطی', $cap, $main, $cb, self::icon(), '55.9' );
			self::$hooks[] = add_submenu_page( $main, 'نمای کلی', 'نمای کلی', $cap, $main, $cb );
			self::$hooks[] = add_submenu_page( $main, 'قوانین قیمت', 'قوانین قیمت', $cap, self::$pages['rules'], $cb );
			self::$hooks[] = add_submenu_page( $main, 'درگاه‌های پرداخت', 'درگاه‌ها', $cap, self::$pages['gateways'], $cb );
			self::$hooks[] = add_submenu_page( $main, 'تنظیمات عمومی', 'تنظیمات', $cap, self::$pages['settings'], $cb );
		}

		private static function url( $key, $args = array() ) {
			$slug = isset( self::$pages[ $key ] ) ? self::$pages[ $key ] : self::$pages['dashboard'];
			return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
		}

		private static function current_key() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$key  = array_search( $slug, self::$pages, true );
			return false === $key ? 'dashboard' : $key;
		}

		/* ---------- پردازش فرم‌ها (فقط POST/GET با nonce و capability) ---------- */

		public static function handle_actions() {
			if ( empty( $_REQUEST['ipwc_gp_action'] ) ) {
				return;
			}
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( 'دسترسی لازم را ندارید.' );
			}
			$action = sanitize_key( wp_unslash( $_REQUEST['ipwc_gp_action'] ) );
			$id     = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;

			switch ( $action ) {

				case 'save_rule':
					check_admin_referer( 'ipwc_gp_save_rule' );
					$raw  = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- در sanitize_rule پاکسازی می‌شود.
					$data = IPWC_GP_DB::sanitize_rule( $raw );
					$err  = IPWC_GP_DB::validate( $data );
					if ( $err ) {
						$back = $id ? array( 'action' => 'edit', 'id' => $id, 'ipwc_gp_msg' => $err ) : array( 'ipwc_gp_msg' => $err );
						wp_safe_redirect( self::url( 'rules', $back ) );
						exit;
					}
					$saved = IPWC_GP_DB::save_rule( $data, $id );
					wp_safe_redirect( self::url( 'rules', array( 'ipwc_gp_msg' => $saved ? 'saved' : 'error' ) ) );
					exit;

				case 'delete_rule':
					check_admin_referer( 'ipwc_gp_rule_' . $id );
					IPWC_GP_DB::delete_rule( $id );
					wp_safe_redirect( self::url( 'rules', array( 'ipwc_gp_msg' => 'deleted' ) ) );
					exit;

				case 'duplicate_rule':
					check_admin_referer( 'ipwc_gp_rule_' . $id );
					IPWC_GP_DB::duplicate_rule( $id );
					wp_safe_redirect( self::url( 'rules', array( 'ipwc_gp_msg' => 'duplicated' ) ) );
					exit;

				case 'toggle_rule':
					check_admin_referer( 'ipwc_gp_rule_' . $id );
					IPWC_GP_DB::toggle_rule( $id, ! empty( $_GET['status'] ) );
					wp_safe_redirect( self::url( 'rules', array( 'ipwc_gp_msg' => 'updated' ) ) );
					exit;

				case 'save_gateways':
					check_admin_referer( 'ipwc_gp_save_gateways' );
					$raw   = isset( $_POST['gw'] ) && is_array( $_POST['gw'] ) ? wp_unslash( $_POST['gw'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$known = IPWC_GP_Helper::wc_gateways();
					$clean = array();
					foreach ( $raw as $gid => $cfg ) {
						$gid = sanitize_text_field( $gid );
						if ( ! isset( $known[ $gid ] ) || ! is_array( $cfg ) ) {
							continue;
						}
						$inst          = isset( $cfg['installments'] ) ? (int) IPWC_GP_Helper::to_float( $cfg['installments'] ) : 0;
						$clean[ $gid ] = array(
							'title'        => isset( $cfg['title'] ) ? sanitize_text_field( $cfg['title'] ) : '',
							'logo_id'      => isset( $cfg['logo_id'] ) ? absint( $cfg['logo_id'] ) : 0,
							'installments' => ( $inst >= 2 ) ? min( 120, $inst ) : 0,
							'description'  => isset( $cfg['description'] )
								? ( function_exists( 'mb_substr' )
									? mb_substr( sanitize_text_field( $cfg['description'] ), 0, 200 )
									: substr( sanitize_text_field( $cfg['description'] ), 0, 200 ) )
								: '',
						);
					}
					IPWC_GP_Helper::save_gateways_config( $clean );
					IPWC_GP_DB::flush_cache();
					wp_safe_redirect( self::url( 'gateways', array( 'ipwc_gp_msg' => 'saved' ) ) );
					exit;

				case 'save_settings':
					check_admin_referer( 'ipwc_gp_save_settings' );
					$raw   = isset( $_POST['set'] ) && is_array( $_POST['set'] ) ? wp_unslash( $_POST['set'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$def   = IPWC_GP_Helper::default_settings();
					$clean = array();
					foreach ( array( 'enabled', 'apply_pricing', 'show_on_product', 'show_logo', 'show_old_price', 'show_installments', 'show_installment_amount', 'show_cart_selector', 'show_on_cart', 'show_on_checkout', 'show_breakdown', 'show_reasons' ) as $b ) {
						$clean[ $b ] = ! empty( $raw[ $b ] ) ? 'yes' : 'no';
					}
					$clean['product_position'] = ( isset( $raw['product_position'] ) && 'before_cart' === $raw['product_position'] ) ? 'before_cart' : 'after_cart';
					$pbg                        = isset( $raw['price_box_gateway'] ) ? sanitize_text_field( $raw['price_box_gateway'] ) : '';
					$clean['price_box_gateway'] = array_key_exists( $pbg, IPWC_GP_Helper::wc_gateways() ) ? $pbg : '';
					$pbl                        = isset( $raw['price_box_label'] ) ? sanitize_text_field( $raw['price_box_label'] ) : '';
					$clean['price_box_label']   = '' !== $pbl ? $pbl : $def['price_box_label'];
					$pcl                        = isset( $raw['price_cash_label'] ) ? sanitize_text_field( $raw['price_cash_label'] ) : '';
					$clean['price_cash_label']  = '' !== $pcl ? $pcl : $def['price_cash_label'];
					$clean['cart_mode']   = ( isset( $raw['cart_mode'] ) && 'item' === $raw['cart_mode'] ) ? 'item' : 'fee';
					$clean['tax_mode']    = ( isset( $raw['tax_mode'] ) && 'after_tax' === $raw['tax_mode'] ) ? 'after_tax' : 'before_tax';
					$clean['round_mode']  = ( isset( $raw['round_mode'] ) && in_array( $raw['round_mode'], array( 'none', 'nearest', 'up', 'down' ), true ) ) ? $raw['round_mode'] : 'none';
					$clean['round_to']    = max( 0, IPWC_GP_Helper::to_float( isset( $raw['round_to'] ) ? $raw['round_to'] : 0 ) );
					foreach ( array( 'primary_color', 'discount_color' ) as $c ) {
						$hex         = sanitize_hex_color( isset( $raw[ $c ] ) ? $raw[ $c ] : '' );
						$clean[ $c ] = $hex ? $hex : $def[ $c ];
					}
					$clean['custom_css'] = isset( $raw['custom_css'] ) ? wp_strip_all_tags( $raw['custom_css'] ) : '';

					IPWC_GP_Helper::save_settings( $clean );
					wp_safe_redirect( self::url( 'settings', array( 'ipwc_gp_msg' => 'saved' ) ) );
					exit;
			}
		}

		/* ---------- Assets: فقط در صفحات همین پنل ---------- */

		public static function assets( $hook ) {
			if ( ! in_array( $hook, self::$hooks, true ) ) {
				return;
			}
			wp_enqueue_media();

			$base = IPWC_PLUGIN_URL . 'assets/admin/';
			$dir  = IPWC_PLUGIN_DIR . 'assets/admin/';
			$v_c  = file_exists( $dir . 'ipwc-admin.css' ) ? (string) filemtime( $dir . 'ipwc-admin.css' ) : IPWC_VERSION;
			$v_j  = file_exists( $dir . 'ipwc-admin.js' ) ? (string) filemtime( $dir . 'ipwc-admin.js' ) : IPWC_VERSION;

			wp_enqueue_style( 'ipwc-admin', $base . 'ipwc-admin.css', array(), $v_c );
			wp_enqueue_script( 'ipwc-admin', $base . 'ipwc-admin.js', array(), $v_j, true );
			wp_add_inline_script( 'ipwc-admin', 'window.IPWC_ADMIN = ' . wp_json_encode( self::js_config() ) . ';', 'before' );
		}

		/** داده‌ها و متن‌هایی که اسکریپت پنل لازم دارد */
		private static function js_config() {
			return array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'ipwc_gp_admin' ),
				'currency'  => IPWC_GP_Helper::currency(),
				'decimals'  => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 0,
				'roundMode' => (string) IPWC_GP_Helper::get( 'round_mode', 'none' ),
				'roundTo'   => (float) IPWC_GP_Helper::get( 'round_to', 1000 ),
				'xIcon'     => self::ico( 'x', 14 ),
				'alertIcon' => self::ico( 'alert', 18 ),
				'i18n'      => array(
					'confirmTitle' => 'حذف قانون؟',
					'confirmText'  => 'این قانون برای همیشه حذف می‌شود و برگشت‌پذیر نیست.',
					'logoTitle'    => 'انتخاب تصویر لوگو',
					'logoBtn'      => 'استفاده از این تصویر',
					'dirty'        => 'تغییرات ذخیره‌نشده داری.',
					'priceExact'   => 'مبلغ نهایی این درگاه',
					'priceDown'    => 'میزان کاهش',
					'priceUp'      => 'میزان افزایش',
					'rcNoChange'   => 'بدون تغییر قیمت',
					'rcExact'      => 'قیمت ثابت این درگاه',
					'rcDown'       => 'کاهش قیمت',
					'rcUp'         => 'افزایش قیمت',
					'installment'  => 'قسط',
					'each'         => 'هر قسط',
					'errTitle'     => 'قبل از ذخیره این موارد را درست کن:',
					'errGateway'   => 'یک درگاه پرداخت انتخاب کن.',
					'errProducts'  => 'حداقل یک محصول اضافه کن.',
					'errCats'      => 'حداقل یک دسته‌بندی انتخاب کن.',
					'errEmpty'     => 'این قانون فعلاً چیزی را تغییر نمی‌دهد؛ یک مقدار برای قیمت یا تخفیف بگذار.',
					'errPrice'     => 'یک مقدار بزرگ‌تر از صفر برای قیمت وارد کن.',
					'remove'       => 'حذف',
					'noResult'     => 'چیزی پیدا نشد.',
					'instBadge'    => 'اقساطی · %s قسط',
					'cashBadge'    => 'نقدی',
				),
			);
		}

		public static function ajax_search_products() {
			check_ajax_referer( 'ipwc_gp_admin', 'nonce' );
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( null, 403 );
			}
			$term = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
			if ( mb_strlen( $term ) < 2 ) {
				wp_send_json_success( array( 'items' => array() ) );
			}

			global $wpdb;
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$sql  = "SELECT DISTINCT p.ID, p.post_title, p.post_type
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON ( pm.post_id = p.ID AND pm.meta_key = '_sku' )
				WHERE p.post_type IN ('product','product_variation')
				  AND p.post_status IN ('publish','private','draft','pending')
				  AND ( p.post_title LIKE %s OR pm.meta_value LIKE %s OR p.ID = %d )
				ORDER BY p.post_type ASC, p.post_title ASC
				LIMIT 20";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $like, $like, absint( $term ) ), ARRAY_A );

			$items = array();
			foreach ( (array) $rows as $row ) {
				$label = $row['post_title'];
				if ( 'product_variation' === $row['post_type'] ) {
					$p     = wc_get_product( $row['ID'] );
					$label = $p ? $p->get_name() : $label;
				}
				$items[] = array(
					'id'   => (int) $row['ID'],
					'text' => wp_strip_all_tags( $label ),
				);
			}
			wp_send_json_success( array( 'items' => $items ) );
		}

		/* ---------- اجزای مشترک رابط ---------- */

		/** آیکون‌های SVG درون‌خطی (رنگ از متن ارث می‌برد؛ فقط برای تزئین است و aria-hidden دارد) */
		private static function ico( $name, $size = 18 ) {
			static $paths = null;
			if ( null === $paths ) {
				$paths = array(
					'overview' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
					'rules'    => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
					'card'     => '<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20M6 15h4"/>',
					'sliders'  => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
					'plus'     => '<path d="M12 5v14M5 12h14"/>',
					'edit'     => '<path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17z"/><path d="M14 7l3 3"/>',
					'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
					'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
					'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
					'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
					'alert'    => '<path d="M12 4l9.5 16h-19z"/><path d="M12 10v4M12 17h.01"/>',
					'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
					'x'        => '<path d="M6 6l12 12M18 6L6 18"/>',
					'image'    => '<rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5-5 4 4 3-3 4 4"/>',
					'store'    => '<path d="M4 9l1.5-5h13L20 9"/><path d="M4 9a2.7 2.7 0 0 0 5.3 0 2.7 2.7 0 0 0 5.4 0A2.7 2.7 0 0 0 20 9"/><path d="M5 12v8h14v-8"/>',
					'folder'   => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
					'box'      => '<path d="M12 3l8.5 4.5v9L12 21l-8.5-4.5v-9z"/><path d="M3.5 7.5L12 12l8.5-4.5M12 12v9"/>',
					'back'     => '<path d="M9 5l7 7-7 7"/>',
					'power'    => '<path d="M12 3v9M6.5 6.5a8 8 0 1 0 11 0"/>',
					'cart'     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2.5l2.2 10.5h10.3L20 8H6.5"/>',
					'calc'     => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7.5h7M9 12h.01M12 12h.01M15 12h.01M9 16h.01M12 16h.01M15 16h.01"/>',
					'palette'  => '<path d="M12 3a9 9 0 1 0 0 18c1.2 0 2-.8 2-1.8 0-.5-.2-.9-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1 .8-1.8 1.8-1.8H17a4 4 0 0 0 4-4C21 6.6 17 3 12 3z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="14.5" cy="7" r="1"/>',
					'tag'      => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
					'layers'   => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
				);
			}
			$p = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
			return '<svg class="ipa-i" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
		}

		/** کاشیِ آیکون برای حالت‌های خالی */
		private static function tile( $name ) {
			return '<span class="ipa-empty-i">' . self::ico( $name, 26 ) . '</span>';
		}

		/** آواتار درگاه: لوگو یا حرف اول نام */
		private static function avatar( $gid ) {
			$logo = IPWC_GP_Helper::gateway_logo_url( $gid, 'thumbnail' );
			if ( $logo ) {
				return '<span class="ipa-av"><img src="' . esc_url( $logo ) . '" alt="" loading="lazy" /></span>';
			}
			$title = IPWC_GP_Helper::gateway_title( $gid );
			$ch    = function_exists( 'mb_substr' ) ? mb_substr( trim( wp_strip_all_tags( $title ) ), 0, 1 ) : substr( $title, 0, 1 );
			return '<span class="ipa-av" aria-hidden="true">' . esc_html( $ch ) . '</span>';
		}

		/** چیپ تغییر قیمت یک قانون: افزایش (کهربایی)، کاهش (سبز)، قیمت ثابت (فیروزه‌ای) */
		private static function delta( $r ) {
			$cls = 'ipa-delta';
			if ( in_array( $r['price_type'], array( 'percent', 'fixed' ), true ) ) {
				$cls .= ( 'decrease' === $r['price_op'] ) ? ' ipa-delta--down' : ' ipa-delta--up';
			} elseif ( 'exact' === $r['price_type'] ) {
				$cls .= ' ipa-delta--exact';
			}
			return '<span class="' . esc_attr( $cls ) . '">' . esc_html( IPWC_GP_Helper::price_summary( $r ) ) . '</span>';
		}

		/* ---------- رندر صفحه ---------- */

		public static function render() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( 'شما مجوز دسترسی به این بخش را ندارید.' );
			}
			IPWC_GP_DB::maybe_install();
			$key = self::current_key();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$act     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			$in_form = ( 'rules' === $key && in_array( $act, array( 'new', 'edit' ), true ) );
			$sys_on  = IPWC_GP_Helper::is_on( 'enabled' );

			$tabs = array(
				'dashboard' => array( 'نمای کلی', 'overview' ),
				'rules'     => array( 'قوانین قیمت', 'rules' ),
				'gateways'  => array( 'درگاه‌ها', 'card' ),
				'settings'  => array( 'تنظیمات', 'sliders' ),
			);

			echo '<div class="wrap"><div class="ipa" dir="rtl" data-view="' . esc_attr( $key ) . '">';
			echo '<hr class="wp-header-end" style="display:none" />';

			echo '<header class="ipa-top"><div class="ipa-brand"><span class="ipa-mark">' . self::ico( 'card', 24 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG ثابت.
			echo '<div><h1>پرداخت اقساطی</h1><p>قیمت و تخفیف جداگانه برای هر درگاه پرداخت</p></div></div>';
			echo '<div class="ipa-top-act">';
			printf(
				'<a class="ipa-state%s" href="%s"><i></i>%s</a>',
				$sys_on ? '' : ' is-off',
				esc_url( self::url( 'settings' ) . '#ipa-s-status' ),
				$sys_on ? 'قیمت‌گذاری فعال است' : 'قیمت‌گذاری خاموش است'
			);
			if ( defined( 'IPWC_VERSION' ) ) {
				echo '<span class="ipa-ver" dir="ltr">v' . esc_html( IPWC_VERSION ) . '</span>';
			}
			if ( ! $in_form ) {
				printf( '<a class="ipa-btn" href="%s">%s قانون جدید</a>', esc_url( self::url( 'rules', array( 'action' => 'new' ) ) ), self::ico( 'plus', 16 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div></header>';

			echo '<nav class="ipa-nav" aria-label="بخش‌های افزونه">';
			foreach ( $tabs as $k => $tab ) {
				printf(
					'<a href="%s"%s>%s<span>%s</span></a>',
					esc_url( self::url( $k ) ),
					$k === $key ? ' aria-current="page"' : '',
					self::ico( $tab[1], 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_html( $tab[0] )
				);
			}
			echo '</nav>';

			self::notice();

			switch ( $key ) {
				case 'rules':
					if ( $in_form ) {
						self::rule_form();
					} else {
						self::rules_list();
					}
					break;
				case 'gateways':
					self::gateways_page();
					break;
				case 'settings':
					self::settings_page();
					break;
				default:
					self::dashboard_page();
			}

			if ( 'rules' === $key || 'dashboard' === $key ) {
				self::confirm_dialog();
			}

			echo '<div class="ipa-credit">ساخته‌شده توسط <b>Ali Varshochi</b> · <a href="https://github.com/AliVarshochi" target="_blank" rel="noopener noreferrer" dir="ltr">GitHub</a></div>';
			echo '</div></div>';
		}

		private static function notice() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = isset( $_GET['ipwc_gp_msg'] ) ? sanitize_key( wp_unslash( $_GET['ipwc_gp_msg'] ) ) : '';
			$map = array(
				'saved'        => array( 'ok', 'ذخیره شد.' ),
				'deleted'      => array( 'ok', 'قانون مورد نظر حذف شد.' ),
				'duplicated'   => array( 'ok', 'یک نسخه‌ی غیرفعال از این قانون ساخته شد.' ),
				'updated'      => array( 'ok', 'وضعیت قانون به‌روزرسانی شد.' ),
				'error'        => array( 'err', 'در ذخیره‌سازی مشکلی پیش آمد؛ دوباره تلاش کن.' ),
				'err_gateway'  => array( 'err', 'یک درگاه پرداخت معتبر انتخاب نشده است.' ),
				'err_products' => array( 'err', 'برای قانون «محصولات انتخابی» باید حداقل یک محصول اضافه کنی.' ),
				'err_cats'     => array( 'err', 'برای قانون «دسته‌بندی» باید حداقل یک دسته انتخاب کنی.' ),
				'err_empty'    => array( 'err', 'این قانون فعلاً هیچ تأثیری روی قیمت ندارد؛ یک مقدار برای قیمت یا تخفیف وارد کن.' ),
			);
			if ( isset( $map[ $msg ] ) ) {
				$type = $map[ $msg ][0];
				printf(
					'<div class="ipa-alert ipa-alert--%s" role="%s">%s<span>%s</span></div>',
					esc_attr( $type ),
					'err' === $type ? 'alert' : 'status',
					self::ico( 'ok' === $type ? 'check' : 'alert', 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_html( $map[ $msg ][1] )
				);
			}
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) ) {
				printf(
					'<div class="ipa-alert ipa-alert--warn" role="status">%s<span>افزونه در حال حاضر خاموش است؛ تا وقتی روشنش نکنی هیچ قیمتی تغییر نمی‌کند. <a href="%s">رفتن به تنظیمات</a></span></div>',
					self::ico( 'info', 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_url( self::url( 'settings' ) . '#ipa-s-status' )
				);
			}
		}

		/** گفت‌وگوی تأیید حذف (فقط یک نمونه در صفحه؛ اسکریپت آن را پر می‌کند) */
		private static function confirm_dialog() {
			?>
			<dialog id="ipa-dialog" class="ipa-dlg" aria-labelledby="ipa-dlg-title" aria-describedby="ipa-dlg-text">
				<form method="dialog">
					<div class="ipa-dlg-b"><h2 id="ipa-dlg-title">حذف قانون؟</h2><p id="ipa-dlg-text">این قانون برای همیشه حذف می‌شود و برگشت‌پذیر نیست.</p></div>
					<div class="ipa-dlg-f">
						<a id="ipa-dlg-ok" class="ipa-btn ipa-btn--danger" href="#">حذف قانون</a>
						<button type="submit" class="ipa-btn ipa-btn--quiet" value="cancel" autofocus>انصراف</button>
					</div>
				</form>
			</dialog>
			<?php
		}

		/** توضیح محدوده‌ی اعمال یک قانون */
		private static function scope_text( $r ) {
			if ( 'product' === $r['target'] ) {
				$ids   = IPWC_GP_Helper::id_list( '' !== (string) $r['product_ids'] ? $r['product_ids'] : $r['product_id'] );
				$names = array();
				foreach ( array_slice( $ids, 0, 3 ) as $pid ) {
					$p       = wc_get_product( $pid );
					$names[] = $p ? $p->get_name() : '#' . $pid;
				}
				$more = count( $ids ) - count( $names );
				return implode( '، ', $names ) . ( $more > 0 ? ' و ' . number_format_i18n( $more ) . ' محصول دیگر' : '' );
			}
			if ( 'category' === $r['target'] ) {
				$names = array();
				foreach ( IPWC_GP_Helper::id_list( $r['category_ids'] ) as $cid ) {
					$t = get_term( $cid, 'product_cat' );
					if ( $t && ! is_wp_error( $t ) ) {
						$names[] = $t->name;
					}
				}
				return implode( '، ', $names );
			}
			return 'همه‌ی محصولات فروشگاه';
		}

		/* ---------- نمای کلی ---------- */

		private static function dashboard_page() {
			$st     = IPWC_GP_DB::stats();
			$gws    = IPWC_GP_Helper::wc_gateways();
			$counts = IPWC_GP_DB::count_by_gateway();

			$inst_gw = 0;
			foreach ( $gws as $gid => $g ) {
				if ( IPWC_GP_Helper::installments( $gid ) ) {
					++$inst_gw;
				}
			}
			$sys_ready = IPWC_GP_Helper::is_on( 'enabled' ) && IPWC_GP_Helper::is_on( 'apply_pricing' );

			$has_wc_gw = ( $st['gw_active'] > 0 );
			$steps     = array(
				$has_wc_gw ? array(
					'done'  => $inst_gw > 0,
					'title' => 'یک درگاه اقساطی تعریف کن',
					'desc'  => 'در بخش «درگاه‌ها» برای درگاه موردنظرت تعداد قسط بگذار.',
					'url'   => self::url( 'gateways' ),
					'cta'   => 'رفتن به درگاه‌ها',
				) : array(
					'done'  => false,
					'title' => 'یک درگاه پرداخت در ووکامرس فعال کن',
					'desc'  => 'این افزونه روی درگاه‌های ووکامرس کار می‌کند؛ اول باید حداقل یکی فعال باشد.',
					'url'   => admin_url( 'admin.php?page=wc-settings&tab=checkout' ),
					'cta'   => 'رفتن به پرداخت‌های ووکامرس',
				),
				array(
					'done'  => $st['rules_active'] > 0,
					'title' => 'اولین قانون قیمت را بساز',
					'desc'  => 'مشخص کن هر درگاه چه قیمت و تخفیفی روی کدام محصولات دارد.',
					'url'   => self::url( 'rules', array( 'action' => 'new' ) ),
					'cta'   => 'ساخت قانون',
				),
				array(
					'done'  => $sys_ready,
					'title' => 'قیمت‌گذاری را روشن کن',
					'desc'  => 'سیستم و اعمال قیمت روی سبد باید در تنظیمات روشن باشند.',
					'url'   => self::url( 'settings' ) . '#ipa-s-status',
					'cta'   => 'رفتن به تنظیمات',
				),
			);
			$done_n = 0;
			foreach ( $steps as $s ) {
				$done_n += $s['done'] ? 1 : 0;
			}
			$all_done = ( count( $steps ) === $done_n );
			?>
			<section class="ipa-panel ipa-ready<?php echo $all_done ? ' is-done' : ''; ?>" aria-labelledby="ipa-ready-t">
				<div class="ipa-panel-h">
					<div>
						<h2 id="ipa-ready-t"><?php echo $all_done ? 'همه‌ی مراحل راه‌اندازی انجام شده است' : 'راه‌اندازی در سه قدم'; ?></h2>
						<?php if ( ! $all_done ) : ?><p>با انجام این سه کار، قیمت اقساطی در فروشگاهت کار می‌کند.</p><?php endif; ?>
					</div>
					<span class="ipa-prog"><?php echo esc_html( number_format_i18n( $done_n ) . ' از ' . number_format_i18n( count( $steps ) ) ); ?><span class="ipa-prog-bar" aria-hidden="true"><i style="width:<?php echo (int) round( $done_n / count( $steps ) * 100 ); ?>%"></i></span></span>
				</div>
				<div class="ipa-panel-b">
					<ol class="ipa-steps">
						<?php foreach ( $steps as $i => $s ) : ?>
							<li class="<?php echo $s['done'] ? 'is-done' : ''; ?>">
								<span class="ipa-dot"><?php echo $s['done'] ? self::ico( 'check', 16 ) : esc_html( number_format_i18n( $i + 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<div>
									<b><?php echo esc_html( $s['title'] ); ?><?php echo $s['done'] ? '<span class="screen-reader-text"> (انجام شده)</span>' : ''; ?></b>
									<p><?php echo esc_html( $s['desc'] ); ?></p>
									<a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="<?php echo esc_url( $s['url'] ); ?>"><?php echo esc_html( $s['cta'] ); ?></a>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>
				</div>
			</section>

			<div class="ipa-figs" role="list">
				<div class="ipa-fig" role="listitem"><span class="ipa-fig-i"><?php echo self::ico( 'card', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php echo esc_html( number_format_i18n( $st['gw_active'] ) ); ?><small>از <?php echo esc_html( number_format_i18n( $st['gateways'] ) ); ?></small></b><span>درگاه فعال در ووکامرس</span></div></div>
				<div class="ipa-fig" role="listitem"><span class="ipa-fig-i"><?php echo self::ico( 'rules', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php echo esc_html( number_format_i18n( $st['rules_active'] ) ); ?><small>از <?php echo esc_html( number_format_i18n( $st['rules_total'] ) ); ?></small></b><span>قانون فعال</span></div></div>
				<div class="ipa-fig" role="listitem"><span class="ipa-fig-i"><?php echo self::ico( 'layers', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php echo esc_html( number_format_i18n( $st['products'] ) ); ?></b><span>محصول با قیمت اختصاصی</span></div></div>
				<div class="ipa-fig" role="listitem"><span class="ipa-fig-i"><?php echo self::ico( 'folder', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php echo esc_html( number_format_i18n( $st['categories'] ) ); ?></b><span>دسته‌بندی با قیمت اختصاصی</span></div></div>
			</div>

			<div class="ipa-cols">
				<section class="ipa-panel" aria-labelledby="ipa-latest-t">
					<div class="ipa-panel-h">
						<h2 id="ipa-latest-t">تازه‌ترین قوانین</h2>
						<?php if ( $st['latest'] ) : ?><a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="<?php echo esc_url( self::url( 'rules' ) ); ?>">مشاهده‌ی همه</a><?php endif; ?>
					</div>
					<?php if ( empty( $st['latest'] ) ) : ?>
						<div class="ipa-empty">
							<?php echo self::tile( 'rules' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<b>هنوز قانونی نساخته‌ای</b>
							با تعریف یک قانون، قیمت و تخفیف یک درگاه را برای همه‌ی محصولات یا بخشی از آن‌ها تعیین می‌کنی.
							<div><a class="ipa-btn" href="<?php echo esc_url( self::url( 'rules', array( 'action' => 'new' ) ) ); ?>">ساخت اولین قانون</a></div>
						</div>
					<?php else : ?>
						<?php self::rules_table( $st['latest'], false ); ?>
					<?php endif; ?>
				</section>

				<section class="ipa-panel" aria-labelledby="ipa-gws-t">
					<div class="ipa-panel-h"><h2 id="ipa-gws-t">درگاه‌ها در یک نگاه</h2><a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="<?php echo esc_url( self::url( 'gateways' ) ); ?>">مدیریت</a></div>
					<?php if ( empty( $gws ) ) : ?>
						<div class="ipa-empty"><b>درگاهی پیدا نشد</b>از ووکامرس ← تنظیمات ← پرداخت‌ها حداقل یک درگاه را فعال کن.</div>
					<?php else : ?>
						<ul class="ipa-gwlist">
							<?php foreach ( array_slice( $gws, 0, 8, true ) as $gid => $gw ) : ?>
								<?php
								$on  = ( isset( $gw->enabled ) && 'yes' === $gw->enabled );
								$n   = IPWC_GP_Helper::installments( $gid );
								$cnt = isset( $counts[ $gid ] ) ? (int) $counts[ $gid ] : 0;
								?>
								<li class="<?php echo $on ? '' : 'is-off'; ?>">
									<a href="<?php echo esc_url( self::url( 'rules', array( 'fgw' => $gid ) ) ); ?>">
										<?php echo self::avatar( $gid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span class="ipa-gwi"><b><?php echo esc_html( IPWC_GP_Helper::gateway_title( $gid ) ); ?></b><small><?php echo esc_html( ( $n ? 'اقساطی · ' . number_format_i18n( $n ) . ' قسط' : 'نقدی' ) . ( $on ? '' : ' · در ووکامرس غیرفعال' ) ); ?></small></span>
										<span class="ipa-pill<?php echo $cnt ? ' ipa-pill--ok' : ''; ?>"><?php echo $cnt ? esc_html( number_format_i18n( $cnt ) . ' قانون' ) : 'بدون قانون'; ?></span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>
			<?php
		}

		/* ---------- فهرست قوانین ---------- */

		private static function rules_table( $rows, $with_actions = true ) {
			$labels = IPWC_GP_Helper::target_labels();
			echo '<div class="ipa-tw"><table class="ipa-tbl"><thead><tr>';
			echo '<th scope="col">درگاه پرداخت</th><th scope="col">محدوده</th><th scope="col">تغییر قیمت</th><th scope="col">تخفیف</th><th scope="col">وضعیت</th>';
			if ( $with_actions ) {
				echo '<th scope="col"><span class="screen-reader-text">عملیات</span></th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$id    = (int) $r['id'];
				$nonce = wp_create_nonce( 'ipwc_gp_rule_' . $id );
				$gid   = $r['gateway_id'];
				$name  = '' !== $r['title'] ? $r['title'] : IPWC_GP_Helper::gateway_title( $gid );

				echo '<tr>';
				echo '<td class="ipa-td-main" data-label="درگاه"><div class="ipa-gwcell">' . self::avatar( $gid ) . '<div><b>' . esc_html( IPWC_GP_Helper::gateway_title( $gid ) ) . '</b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( '' !== $r['title'] ) {
					echo '<span class="ipa-sub">' . esc_html( $r['title'] ) . '</span>';
				}
				echo '</div></div></td>';

				echo '<td data-label="محدوده"><div><span class="ipa-pill ipa-pill--brand">' . esc_html( isset( $labels[ $r['target'] ] ) ? $labels[ $r['target'] ] : $r['target'] ) . '</span>';
				echo '<span class="ipa-sub">' . esc_html( wp_html_excerpt( self::scope_text( $r ), 70, '…' ) ) . '</span></div></td>';

				echo '<td data-label="تغییر قیمت">' . self::delta( $r ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

				$disc = IPWC_GP_Helper::discount_summary( $r );
				echo '<td data-label="تخفیف">' . ( 'none' === $r['discount_type'] ? '<span class="ipa-muted">—</span>' : '<span class="ipa-delta ipa-delta--down">−' . esc_html( $disc ) . '</span>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

				if ( $with_actions ) {
					$toggle = self::url( 'rules', array( 'ipwc_gp_action' => 'toggle_rule', 'id' => $id, 'status' => $r['status'] ? 0 : 1, '_wpnonce' => $nonce ) );
					printf(
						'<td data-label="وضعیت"><a class="ipa-tg%s" role="switch" aria-checked="%s" href="%s" title="%s"><span class="ipa-sw"><i></i></span><span>%s</span></a></td>',
						$r['status'] ? ' is-on' : '',
						$r['status'] ? 'true' : 'false',
						esc_url( $toggle ),
						esc_attr( $r['status'] ? 'غیرفعال کردن این قانون' : 'فعال کردن این قانون' ),
						$r['status'] ? 'فعال' : 'غیرفعال'
					);
					$edit = self::url( 'rules', array( 'action' => 'edit', 'id' => $id ) );
					$dup  = self::url( 'rules', array( 'ipwc_gp_action' => 'duplicate_rule', 'id' => $id, '_wpnonce' => $nonce ) );
					$del  = self::url( 'rules', array( 'ipwc_gp_action' => 'delete_rule', 'id' => $id, '_wpnonce' => $nonce ) );
					echo '<td class="ipa-td-act"><div class="ipa-acts">';
					printf( '<a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="%s" aria-label="ویرایش قانون %s">%s<span>ویرایش</span></a>', esc_url( $edit ), esc_attr( $name ), self::ico( 'edit', 16 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					printf( '<a class="ipa-ibtn" href="%s" aria-label="تکثیر قانون %s" title="تکثیر (نسخه‌ی غیرفعال)">%s</a>', esc_url( $dup ), esc_attr( $name ), self::ico( 'copy', 18 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					printf(
						'<a class="ipa-ibtn ipa-ibtn--danger ipa-confirm" href="%s" aria-label="حذف قانون %s" title="حذف" data-title="%s" data-text="%s">%s</a>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						esc_url( $del ),
						esc_attr( $name ),
						esc_attr( 'حذف قانون «' . $name . '»؟' ),
						esc_attr( 'این قانون برای همیشه حذف می‌شود و برگشت‌پذیر نیست.' ),
						self::ico( 'trash', 18 )
					);
					echo '</div></td>';
				} else {
					printf( '<td data-label="وضعیت"><span class="ipa-pill%s">%s</span></td>', $r['status'] ? ' ipa-pill--ok' : '', $r['status'] ? 'فعال' : 'غیرفعال' );
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		/** صفحه‌بندی با پنجره‌ی شماره‌ها (اول، آخر، اطراف صفحه‌ی جاری) */
		private static function pagination( $page, $pages, $gw, $target ) {
			if ( $pages < 2 ) {
				return;
			}
			$show = array_unique( array_merge( array( 1, $pages ), range( max( 1, $page - 2 ), min( $pages, $page + 2 ) ) ) );
			sort( $show );
			echo '<nav class="ipa-pag" aria-label="صفحه‌بندی قوانین">';
			$prev = 0;
			foreach ( $show as $i ) {
				if ( $prev && $i - $prev > 1 ) {
					echo '<span class="is-gap" aria-hidden="true">…</span>';
				}
				if ( $i === $page ) {
					echo '<span class="is-cur" aria-current="page">' . esc_html( number_format_i18n( $i ) ) . '</span>';
				} else {
					printf( '<a href="%s">%s</a>', esc_url( self::url( 'rules', array( 'paged' => $i, 'fgw' => $gw, 'ftarget' => $target ) ) ), esc_html( number_format_i18n( $i ) ) );
				}
				$prev = $i;
			}
			echo '</nav>';
		}

		private static function rules_list() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
			$gw     = isset( $_GET['fgw'] ) ? sanitize_text_field( wp_unslash( $_GET['fgw'] ) ) : '';
			$target = isset( $_GET['ftarget'] ) ? sanitize_key( wp_unslash( $_GET['ftarget'] ) ) : '';
			// phpcs:enable
			$res       = IPWC_GP_DB::list_rules( array( 'page' => $page, 'gateway' => $gw, 'target' => $target ) );
			$filtered  = ( '' !== $gw || '' !== $target );
			?>
			<section class="ipa-panel" aria-labelledby="ipa-rules-t">
				<div class="ipa-panel-h">
					<div>
						<h2 id="ipa-rules-t">قوانین قیمت</h2>
						<p>اگر چند قانون روی یک محصول بیفتد، اولویت با «محصولات انتخابی» است؛ بعد «دسته‌بندی» و در آخر «همه محصولات».</p>
					</div>
				</div>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ipa-toolbar" data-autosubmit>
					<input type="hidden" name="page" value="<?php echo esc_attr( self::$pages['rules'] ); ?>" />
					<select name="fgw" aria-label="فیلتر بر اساس درگاه">
						<option value="">همه‌ی درگاه‌ها</option>
						<?php foreach ( IPWC_GP_Helper::wc_gateways() as $gid => $obj ) : ?>
							<option value="<?php echo esc_attr( $gid ); ?>" <?php selected( $gw, $gid ); ?>><?php echo esc_html( IPWC_GP_Helper::gateway_title( $gid ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="ftarget" aria-label="فیلتر بر اساس محدوده">
						<option value="">همه‌ی محدوده‌ها</option>
						<?php foreach ( IPWC_GP_Helper::target_labels() as $k => $v ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $target, $k ); ?>><?php echo esc_html( $v ); ?></option>
						<?php endforeach; ?>
					</select>
					<noscript><button class="ipa-btn ipa-btn--quiet" type="submit">اعمال فیلتر</button></noscript>
					<?php if ( $filtered ) : ?><a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="<?php echo esc_url( self::url( 'rules' ) ); ?>">پاک کردن فیلتر</a><?php endif; ?>
					<span class="ipa-count"><?php echo esc_html( number_format_i18n( $res['total'] ) ); ?> قانون<?php echo $filtered ? ' با این فیلتر' : ''; ?></span>
				</form>

				<?php if ( empty( $res['rows'] ) ) : ?>
					<div class="ipa-empty">
						<?php echo self::tile( 'rules' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<b><?php echo $filtered ? 'با این فیلتر قانونی پیدا نشد' : 'هنوز قانونی نساخته‌ای'; ?></b>
						<?php echo $filtered ? 'فیلتر را تغییر بده یا یک قانون تازه بساز.' : 'اولین قانون را بساز تا قیمت درگاه‌ها روی محصولات اعمال شود.'; ?>
						<div><a class="ipa-btn" href="<?php echo esc_url( self::url( 'rules', array( 'action' => 'new', 'gateway' => $gw ) ) ); ?>"><?php echo self::ico( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> قانون جدید</a></div>
					</div>
				<?php else : ?>
					<?php self::rules_table( $res['rows'], true ); ?>
					<?php self::pagination( $page, (int) $res['pages'], $gw, $target ); ?>
				<?php endif; ?>
			</section>
			<?php
		}

		/* ---------- فرم ساخت/ویرایش قانون ---------- */

		private static function rule_form() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$pre_gw = isset( $_GET['gateway'] ) ? sanitize_text_field( wp_unslash( $_GET['gateway'] ) ) : '';
			// phpcs:enable
			$rule = $id ? IPWC_GP_DB::get_rule( $id ) : null;
			$v    = array_merge(
				array(
					'title'           => '',
					'target'          => 'all',
					'product_id'      => 0,
					'product_ids'     => '',
					'category_ids'    => '',
					'gateway_id'      => $pre_gw,
					'price_type'      => 'percent',
					'price_op'        => 'increase',
					'price_value'     => 0,
					'discount_type'   => 'none',
					'discount_value'  => 0,
					'price_reason'    => '',
					'discount_reason' => '',
					'priority'        => 10,
					'status'          => 1,
				),
				$rule ? $rule : array()
			);

			// نگاشت داده‌ی دیتابیس به فرم ساده
			if ( 'none' === $v['price_type'] || 'exact' === $v['price_type'] ) {
				$price_mode = $v['price_type'];
			} else {
				$price_mode = ( 'decrease' === $v['price_op'] ) ? 'decrease' : 'increase';
			}
			$price_unit    = ( 'fixed' === $v['price_type'] ) ? 'fixed' : 'percent';
			$discount_unit = ( 'fixed' === $v['discount_type'] ) ? 'fixed' : 'percent';
			$discount_val  = ( 'none' === $v['discount_type'] ) ? '' : IPWC_GP_Helper::clean_num( $v['discount_value'] );
			$product_ids   = IPWC_GP_Helper::id_list( '' !== (string) $v['product_ids'] ? $v['product_ids'] : $v['product_id'] );
			$cat_ids       = IPWC_GP_Helper::id_list( $v['category_ids'] );
			$cur           = IPWC_GP_Helper::currency();
			$has_adv       = ( '' !== $v['title'] || '' !== $v['price_reason'] || '' !== $v['discount_reason'] || 10 !== (int) $v['priority'] );

			$target_help = array(
				'all'      => array( 'store', 'یک قیمت برای کل فروشگاه (کم‌ترین اولویت).' ),
				'category' => array( 'folder', 'زیرمجموعه‌های هر دسته هم شامل می‌شوند.' ),
				'product'  => array( 'box', 'فقط محصولات و مدل‌هایی که خودت انتخاب می‌کنی (بالاترین اولویت).' ),
			);
			$modes = array(
				'increase' => 'افزایش',
				'decrease' => 'کاهش',
				'exact'    => 'قیمت ثابت',
				'none'     => 'بدون تغییر',
			);
			$gateways = IPWC_GP_Helper::wc_gateways();
			?>
			<form method="post" action="<?php echo esc_url( self::url( 'rules' ) ); ?>" id="ipa-rule-form" autocomplete="off" novalidate data-watch>
				<?php wp_nonce_field( 'ipwc_gp_save_rule' ); ?>
				<input type="hidden" name="ipwc_gp_action" value="save_rule" />
				<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>" />

				<div class="ipa-panel-h" style="border:0;padding:0 0 14px">
					<div>
						<h2 style="font-size:17px"><?php echo $id ? 'ویرایش قانون' : 'قانون جدید'; ?></h2>
						<p>مشخص کن این درگاه برای کدام محصولات، چه قیمت و تخفیفی داشته باشد.</p>
					</div>
					<a class="ipa-btn ipa-btn--quiet ipa-btn--sm" href="<?php echo esc_url( self::url( 'rules' ) ); ?>"><?php echo self::ico( 'back', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> بازگشت به فهرست</a>
				</div>

				<div class="ipa-rf">
					<div class="ipa-rf-main">
						<div class="ipa-errsum" id="ipa-errsum" role="alert" tabindex="-1" hidden></div>

						<section class="ipa-panel ipa-step" aria-labelledby="ipa-h1">
							<div class="ipa-step-h"><span class="ipa-step-n" aria-hidden="true">۱</span><div><h2 id="ipa-h1">درگاه و محدوده</h2><p>این قانون برای کدام درگاه و کدام محصولات است؟</p></div></div>
							<div class="ipa-panel-b">
								<div class="ipa-field" style="max-width:440px">
									<label for="ipa-gw">درگاه پرداخت</label>
									<select id="ipa-gw" name="rule[gateway_id]" required>
										<option value="">— یک درگاه انتخاب کن —</option>
										<?php foreach ( $gateways as $gid => $obj ) : ?>
											<option value="<?php echo esc_attr( $gid ); ?>" data-inst="<?php echo esc_attr( IPWC_GP_Helper::installments( $gid ) ); ?>" <?php selected( $v['gateway_id'], $gid ); ?>>
												<?php echo esc_html( IPWC_GP_Helper::gateway_title( $gid ) . ( ( isset( $obj->enabled ) && 'yes' === $obj->enabled ) ? '' : ' (در ووکامرس غیرفعال است)' ) ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</div>

								<div class="ipa-field" role="radiogroup" aria-labelledby="ipa-target-l">
									<span class="ipa-lbl" id="ipa-target-l">قانون شامل چه محصولاتی شود؟</span>
									<div class="ipa-choices">
										<?php foreach ( IPWC_GP_Helper::target_labels() as $k => $l ) : ?>
											<label class="ipa-choice">
												<input type="radio" name="rule[target]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $v['target'], $k ); ?> />
												<span class="ipa-choice-b">
													<?php echo self::ico( isset( $target_help[ $k ] ) ? $target_help[ $k ][0] : 'box', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<b><?php echo esc_html( $l ); ?></b>
													<small><?php echo esc_html( isset( $target_help[ $k ] ) ? $target_help[ $k ][1] : '' ); ?></small>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
								</div>

								<div class="ipa-field ipa-hidden" id="ipa-sec-product">
									<label for="ipa-psearch">افزودن محصول</label>
									<div class="ipa-search">
										<?php echo self::ico( 'search', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<input type="text" id="ipa-psearch" placeholder="اسم محصول، SKU یا شناسه‌اش را بنویس…" role="combobox" aria-expanded="false" aria-controls="ipa-psearch-res" aria-autocomplete="list" />
										<div class="ipa-res" id="ipa-psearch-res" role="listbox"></div>
									</div>
									<div class="ipa-chips" id="ipa-chips">
										<span class="ipa-chips-empty<?php echo $product_ids ? ' ipa-hidden' : ''; ?>" id="ipa-chips-empty">هنوز محصولی اضافه نکرده‌ای.</span>
										<?php foreach ( $product_ids as $pid ) : ?>
											<?php $p = wc_get_product( $pid ); ?>
											<span class="ipa-chip" data-id="<?php echo esc_attr( $pid ); ?>">
												<span><?php echo esc_html( $p ? $p->get_name() : 'محصول حذف شده' ); ?></span>
												<small>#<?php echo esc_html( $pid ); ?></small>
												<button type="button" aria-label="حذف <?php echo esc_attr( $p ? $p->get_name() : '#' . $pid ); ?>"><?php echo self::ico( 'x', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
												<input type="hidden" name="rule[product_ids][]" value="<?php echo esc_attr( $pid ); ?>" />
											</span>
										<?php endforeach; ?>
									</div>
									<p class="ipa-help">اگر محصول متغیر باشد، انتخاب خودِ محصول یعنی روی همه‌ی مدل‌هایش اعمال شود؛ برای یک مدل (Variation) خاص هم می‌توانی جداگانه اضافه‌اش کنی.</p>
								</div>

								<div class="ipa-field ipa-hidden" id="ipa-sec-cats">
									<label for="ipa-cat-filter">دسته‌بندی‌ها</label>
									<input type="text" id="ipa-cat-filter" placeholder="دنبال یک دسته بگرد…" style="max-width:560px" />
									<div class="ipa-cats"><?php self::category_checkboxes( $cat_ids ); ?></div>
									<p class="ipa-help">زیرمجموعه‌های هر دسته هم شامل همین قانون می‌شوند.</p>
								</div>
							</div>
						</section>

						<section class="ipa-panel ipa-step" aria-labelledby="ipa-h2">
							<div class="ipa-step-h"><span class="ipa-step-n" aria-hidden="true">۲</span><div><h2 id="ipa-h2">قیمت روی این درگاه</h2><p>قیمتِ محصول وقتی مشتری با این درگاه پرداخت می‌کند.</p></div></div>
							<div class="ipa-panel-b">
								<div class="ipa-field" role="radiogroup" aria-labelledby="ipa-mode-l">
									<span class="ipa-lbl" id="ipa-mode-l">روش تعیین قیمت</span>
									<div class="ipa-seg">
										<?php foreach ( $modes as $mk => $ml ) : ?>
											<label><input type="radio" name="rule[price_mode]" value="<?php echo esc_attr( $mk ); ?>" <?php checked( $price_mode, $mk ); ?> /><span><?php echo esc_html( $ml ); ?></span></label>
										<?php endforeach; ?>
									</div>
								</div>
								<div class="ipa-field" id="ipa-pval-wrap" style="margin-bottom:6px">
									<label for="ipa-pval" id="ipa-pval-label">میزان افزایش</label>
									<div class="ipa-money">
										<input type="text" id="ipa-pval" name="rule[price_value]" class="ipa-ltr" inputmode="decimal" value="<?php echo esc_attr( IPWC_GP_Helper::clean_num( $v['price_value'] ) ); ?>" placeholder="مثلاً 20" />
										<div class="ipa-seg" id="ipa-punit">
											<label><input type="radio" name="rule[price_unit]" value="percent" <?php checked( $price_unit, 'percent' ); ?> /><span>درصد ٪</span></label>
											<label><input type="radio" name="rule[price_unit]" value="fixed" <?php checked( $price_unit, 'fixed' ); ?> /><span><?php echo esc_html( $cur ); ?></span></label>
										</div>
										<span class="ipa-cur ipa-hidden" id="ipa-psuffix"><?php echo esc_html( $cur ); ?></span>
									</div>
								</div>
							</div>
						</section>

						<section class="ipa-panel ipa-step" aria-labelledby="ipa-h3">
							<div class="ipa-step-h"><span class="ipa-step-n" aria-hidden="true">۳</span><div><h2 id="ipa-h3">تخفیف اختصاصی این درگاه <span class="ipa-muted" style="font-weight:400;font-size:13px">(اختیاری)</span></h2><p>فقط روی قیمت همین درگاه اثر می‌گذارد و ربطی به کدهای تخفیف ندارد.</p></div></div>
							<div class="ipa-panel-b">
								<div class="ipa-field" style="margin-bottom:0">
									<label for="ipa-dval">مقدار تخفیف</label>
									<div class="ipa-money">
										<input type="text" id="ipa-dval" name="rule[discount_value]" class="ipa-ltr" inputmode="decimal" value="<?php echo esc_attr( $discount_val ); ?>" placeholder="خالی یعنی بدون تخفیف" />
										<div class="ipa-seg">
											<label><input type="radio" name="rule[discount_unit]" value="percent" <?php checked( $discount_unit, 'percent' ); ?> /><span>درصد ٪</span></label>
											<label><input type="radio" name="rule[discount_unit]" value="fixed" <?php checked( $discount_unit, 'fixed' ); ?> /><span><?php echo esc_html( $cur ); ?></span></label>
										</div>
									</div>
								</div>
							</div>
						</section>

						<details class="ipa-adv"<?php echo $has_adv ? ' open' : ''; ?>>
							<summary>تنظیمات بیشتر <span class="ipa-muted" style="font-weight:400;margin-inline-end:auto;padding-inline-start:10px">(اختیاری)</span></summary>
							<div class="ipa-adv-b">
								<div class="ipa-grid2">
									<div class="ipa-field">
										<label for="ipa-title">نام قانون <span class="ipa-muted" style="font-weight:400">— فقط برای یادآوری خودت</span></label>
										<input type="text" id="ipa-title" name="rule[title]" value="<?php echo esc_attr( $v['title'] ); ?>" placeholder="مثلاً: اقساطی لپ‌تاپ‌ها" />
									</div>
									<div class="ipa-field">
										<label for="ipa-prio">اولویت</label>
										<input type="number" id="ipa-prio" name="rule[priority]" value="<?php echo esc_attr( (int) $v['priority'] ); ?>" />
										<p class="ipa-help">اگر دو قانون هم‌سطح روی یک محصول بیفتند، عدد کوچک‌تر برنده است.</p>
									</div>
									<div class="ipa-field">
										<label for="ipa-preason">دلیل تغییر قیمت</label>
										<input type="text" id="ipa-preason" name="rule[price_reason]" value="<?php echo esc_attr( $v['price_reason'] ); ?>" placeholder="هزینه خدمات پرداخت اقساطی" />
									</div>
									<div class="ipa-field">
										<label for="ipa-dreason">دلیل تخفیف</label>
										<input type="text" id="ipa-dreason" name="rule[discount_reason]" value="<?php echo esc_attr( $v['discount_reason'] ); ?>" placeholder="تخفیف ویژه پرداخت با این روش" />
									</div>
								</div>
								<p class="ipa-help" style="margin:-6px 0 14px">دلیل‌ها فقط در سبد خرید، تسویه‌حساب و جزئیات سفارش دیده می‌شوند؛ در صفحه محصول نمایش داده نمی‌شوند.</p>
							</div>
						</details>
					</div>

					<aside class="ipa-rf-side" aria-label="محاسبه‌ی زنده">
						<div class="ipa-rc" id="ipa-receipt">
							<h2>محاسبه‌ی زنده</h2>
							<p>ببین این قانون روی یک محصول نمونه چه قیمتی می‌سازد.</p>
							<div class="ipa-field">
								<label for="ipa-sample">قیمت نمونه‌ی محصول (<?php echo esc_html( $cur ); ?>)</label>
								<input type="text" id="ipa-sample" class="ipa-ltr" inputmode="numeric" value="۱۰٬۰۰۰٬۰۰۰" />
							</div>
							<dl aria-live="polite">
								<div class="ipa-rc-r"><dt>قیمت اصلی</dt><dd id="rc-base"></dd></div>
								<div class="ipa-rc-r" id="rc-adj-row"><dt id="rc-adj-t">افزایش قیمت</dt><dd id="rc-adj"></dd></div>
								<div class="ipa-rc-r ipa-rc-r--sub"><dt>قیمت در این درگاه</dt><dd id="rc-gw"></dd></div>
								<div class="ipa-rc-r" id="rc-disc-row"><dt>تخفیف اختصاصی</dt><dd id="rc-disc"></dd></div>
							</dl>
							<div class="ipa-rc-tot"><span>مبلغ نهایی مشتری</span><b id="rc-final"></b></div>
							<div class="ipa-rc-inst" id="rc-inst" hidden><span id="rc-inst-n"></span><span id="rc-inst-v"></span></div>
							<p class="ipa-rc-note">رقم‌ها نمونه‌اند. گرد کردن طبق «تنظیمات ← محاسبه» اعمال می‌شود؛ مالیات در این نمونه لحاظ نشده است.</p>
						</div>
					</aside>
				</div>

				<div class="ipa-bar">
					<label class="ipa-swl">
						<span class="ipa-sw"><input type="checkbox" role="switch" name="rule[status]" value="1" <?php checked( (int) $v['status'], 1 ); ?> /><i></i></span>
						قانون فعال باشد
					</label>
					<span class="ipa-bar-msg" aria-live="polite"></span>
					<a class="ipa-btn ipa-btn--quiet" href="<?php echo esc_url( self::url( 'rules' ) ); ?>">انصراف</a>
					<button type="submit" class="ipa-btn"><?php echo $id ? 'ذخیره‌ی تغییرات' : 'ساخت قانون'; ?></button>
				</div>
			</form>
			<?php
		}

		/** چک‌باکس دسته‌بندی‌ها با ساختار درختی ووکامرس */
		private static function category_checkboxes( $selected, $parent = 0, $depth = 0 ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'parent'     => $parent,
					'orderby'    => 'name',
				)
			);
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				if ( 0 === $depth ) {
					echo '<span class="ipa-muted">هیچ دسته‌بندی محصولی پیدا نشد.</span>';
				}
				return;
			}
			foreach ( $terms as $term ) {
				printf(
					'<label style="padding-inline-start:%dpx"><input type="checkbox" name="rule[category_ids][]" value="%d" %s /> %s <span class="cnt">(%s)</span></label>',
					(int) ( $depth * 20 ),
					(int) $term->term_id,
					checked( in_array( (int) $term->term_id, $selected, true ), true, false ),
					esc_html( $term->name ),
					esc_html( number_format_i18n( $term->count ) )
				);
				self::category_checkboxes( $selected, $term->term_id, $depth + 1 );
			}
		}

		/* ---------- درگاه‌ها ---------- */

		private static function gateways_page() {
			$gateways = IPWC_GP_Helper::wc_gateways();
			$counts   = IPWC_GP_DB::count_by_gateway();
			?>
			<form method="post" action="<?php echo esc_url( self::url( 'gateways' ) ); ?>" data-watch>
				<?php wp_nonce_field( 'ipwc_gp_save_gateways' ); ?>
				<input type="hidden" name="ipwc_gp_action" value="save_gateways" />

				<div class="ipa-panel-h" style="border:0;padding:0 0 14px">
					<div>
						<h2 style="font-size:17px">درگاه‌های پرداخت</h2>
						<p>فهرست مستقیم از ووکامرس خوانده می‌شود. لوگو، اسم نمایشی و تعداد اقساط هر درگاه را از همین‌جا تنظیم کن.</p>
					</div>
				</div>

				<?php if ( empty( $gateways ) ) : ?>
					<section class="ipa-panel"><div class="ipa-empty"><?php echo self::tile( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><b>هیچ درگاهی پیدا نشد</b>اول از مسیر ووکامرس ← تنظیمات ← پرداخت‌ها، حداقل یک درگاه را فعال کن.</div></section>
				<?php else : ?>
					<div class="ipa-gwgrid">
						<?php foreach ( $gateways as $gid => $gw ) : ?>
							<?php
							$cfg   = IPWC_GP_Helper::gateway_config( $gid );
							$logo  = IPWC_GP_Helper::gateway_logo_url( $gid, 'thumbnail' );
							$wc_on = ( isset( $gw->enabled ) && 'yes' === $gw->enabled );
							$cnt   = isset( $counts[ $gid ] ) ? (int) $counts[ $gid ] : 0;
							$inst  = IPWC_GP_Helper::installments( $gid );
							$wtitle = IPWC_GP_Helper::wc_gateway_title( $gid );
							$e     = esc_attr( $gid );
							?>
							<article class="ipa-gwcard<?php echo $wc_on ? '' : ' is-off'; ?>" aria-label="<?php echo esc_attr( $wtitle ); ?>">
								<header class="ipa-gwc-h<?php echo $logo ? ' has-img' : ''; ?>">
									<div class="ipa-logo">
										<button type="button" class="ipa-logo-btn" aria-label="انتخاب لوگوی <?php echo esc_attr( $wtitle ); ?>" data-empty="<?php echo esc_attr( self::ico( 'image', 24 ) ); ?>">
											<?php echo $logo ? '<img src="' . esc_url( $logo ) . '" alt="" />' : self::ico( 'image', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</button>
										<input type="hidden" class="ipa-logo-id" name="gw[<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][logo_id]" value="<?php echo esc_attr( absint( $cfg['logo_id'] ) ); ?>" />
									</div>
									<div class="ipa-gwc-t">
										<h3><?php echo esc_html( $wtitle ); ?></h3>
										<div class="ipa-gwc-meta">
											<code><?php echo esc_html( $gid ); ?></code>
											<span class="ipa-pill<?php echo $wc_on ? ' ipa-pill--ok' : ''; ?>"><?php echo $wc_on ? 'فعال در ووکامرس' : 'غیرفعال در ووکامرس'; ?></span>
											<span data-badge class="ipa-pill<?php echo $inst ? ' ipa-pill--brand' : ''; ?>"><?php echo $inst ? esc_html( 'اقساطی · ' . number_format_i18n( $inst ) . ' قسط' ) : 'نقدی'; ?></span>
										</div>
										<div class="ipa-logo-acts">
											<button type="button" class="ipa-link ipa-logo-pick"><span class="ipa-lp-add">انتخاب لوگو</span><span class="ipa-lp-chg">تغییر لوگو</span><span class="screen-reader-text"> برای <?php echo esc_html( $wtitle ); ?></span></button>
											<button type="button" class="ipa-link ipa-link--danger ipa-logo-x"><span>حذف لوگو</span><span class="screen-reader-text"> برای <?php echo esc_html( $wtitle ); ?></span></button>
										</div>
									</div>
								</header>

								<div class="ipa-gwc-b">
									<div class="ipa-field">
										<label for="ipa-gwt-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">اسم نمایشی در سایت</label>
										<input type="text" id="ipa-gwt-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="gw[<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][title]" value="<?php echo esc_attr( $cfg['title'] ); ?>" placeholder="<?php echo esc_attr( $wtitle ); ?>" />
									</div>
									<div class="ipa-field">
										<label for="ipa-gwi-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">تعداد اقساط</label>
										<div class="ipa-stepper">
											<button type="button" class="ipa-stp" data-d="1" aria-label="یک قسط بیشتر">+</button>
											<input type="text" class="ipa-inst" inputmode="numeric" id="ipa-gwi-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="gw[<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][installments]" value="<?php echo $inst ? esc_attr( $inst ) : ''; ?>" placeholder="نقدی" />
											<button type="button" class="ipa-stp" data-d="-1" aria-label="یک قسط کمتر">−</button>
										</div>
										<p class="ipa-help">خالی بگذار تا این درگاه نقدی حساب شود. حداقل ۲ و حداکثر ۱۲۰ قسط.</p>
									</div>
									<div class="ipa-field">
										<label for="ipa-gwd-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">توضیح کوتاه زیر کارت</label>
										<input type="text" id="ipa-gwd-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="gw[<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][description]" value="<?php echo esc_attr( $cfg['description'] ); ?>" maxlength="200" placeholder="مثلاً: {count} قسط ماهانه، بدون بهره و بدون ضامن." />
										<div class="ipa-tokens">
											<span>درج در متن:</span>
											<button type="button" class="ipa-tok" data-for="ipa-gwd-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" data-token="{count}">تعداد قسط</button>
											<button type="button" class="ipa-tok" data-for="ipa-gwd-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" data-token="{each}">مبلغ هر قسط</button>
											<button type="button" class="ipa-tok" data-for="ipa-gwd-<?php echo $e; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" data-token="{total}">مبلغ کل</button>
										</div>
									</div>
								</div>

								<footer class="ipa-gwc-f">
									<span class="<?php echo $cnt ? '' : 'ipa-muted'; ?>"><?php echo $cnt ? esc_html( number_format_i18n( $cnt ) . ' قانون فعال دارد' ) : 'هنوز قانونی ندارد'; ?></span>
									<span>
										<?php if ( $cnt ) : ?><a href="<?php echo esc_url( self::url( 'rules', array( 'fgw' => $gid ) ) ); ?>">مشاهده‌ی قوانین</a> · <?php endif; ?>
										<a href="<?php echo esc_url( self::url( 'rules', array( 'action' => 'new', 'gateway' => $gid ) ) ); ?>">+ قانون تازه</a>
									</span>
								</footer>
							</article>
						<?php endforeach; ?>
					</div>

					<div class="ipa-bar">
						<span class="ipa-bar-msg" aria-live="polite">در صفحه محصول فقط درگاه‌هایی نشان داده می‌شوند که حداقل یک قانون فعال دارند.</span>
						<button type="submit" class="ipa-btn">ذخیره‌ی درگاه‌ها</button>
					</div>
				<?php endif; ?>
			</form>
			<?php
		}

		/* ---------- تنظیمات ---------- */

		/** ردیف کلید روشن/خاموش */
		private static function row_switch( $key, $title, $desc = '', $dep = '' ) {
			$s = IPWC_GP_Helper::settings();
			?>
			<label class="ipa-row ipa-row--sw"<?php echo $dep ? ' data-dep="' . esc_attr( $dep ) . '"' : ''; ?>>
				<span class="ipa-row-t"><b><?php echo esc_html( $title ); ?></b><?php echo $desc ? '<small>' . esc_html( $desc ) . '</small>' : ''; ?></span>
				<span class="ipa-sw"><input type="checkbox" role="switch" name="set[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( 'yes', $s[ $key ] ); ?> /><i></i></span>
			</label>
			<?php
		}

		/** ردیف با کنترل دلخواه (کنترل باید قبلاً escape شده باشد) */
		private static function row_control( $title, $desc, $control_html, $for = '', $dep = '', $block = false ) {
			?>
			<div class="ipa-row<?php echo $block ? ' ipa-row--block' : ''; ?>"<?php echo $dep ? ' data-dep="' . esc_attr( $dep ) . '"' : ''; ?>>
				<div class="ipa-row-t">
					<?php echo $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $title ) . '</label>' : '<b>' . esc_html( $title ) . '</b>'; ?>
					<?php echo $desc ? '<small>' . esc_html( $desc ) . '</small>' : ''; ?>
				</div>
				<div class="ipa-row-c"><?php echo $control_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- توسط فراخواننده escape شده. ?></div>
			</div>
			<?php
		}

		/** ساخت <select> امن */
		private static function select_html( $name, $id, $options, $current ) {
			$html = '<select id="' . esc_attr( $id ) . '" name="set[' . esc_attr( $name ) . ']">';
			foreach ( $options as $val => $label ) {
				$html .= '<option value="' . esc_attr( $val ) . '"' . selected( (string) $current, (string) $val, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $html . '</select>';
		}

		private static function sec_head( $id, $title, $desc, $icon = 'sliders' ) {
			echo '<div class="ipa-panel-h ipa-sec-h" id="' . esc_attr( $id ) . '-h"><span class="ipa-sec-i">' . self::ico( $icon, 20 ) . '</span><div><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $desc ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG ثابت.
		}

		private static function settings_page() {
			$s   = IPWC_GP_Helper::settings();
			$cur = IPWC_GP_Helper::currency();

			$toc = array(
				'ipa-s-status'  => array( 'وضعیت کلی', 'power' ),
				'ipa-s-product' => array( 'صفحه محصول', 'tag' ),
				'ipa-s-cart'    => array( 'سبد و تسویه‌حساب', 'cart' ),
				'ipa-s-calc'    => array( 'محاسبه', 'calc' ),
				'ipa-s-look'    => array( 'ظاهر', 'palette' ),
			);

			$gw_opts = array( '' => '— خاموش —' );
			foreach ( IPWC_GP_Helper::wc_gateways() as $gid => $gw ) {
				$gw_opts[ $gid ] = IPWC_GP_Helper::gateway_title( $gid );
			}
			?>
			<form method="post" action="<?php echo esc_url( self::url( 'settings' ) ); ?>" id="ipa-settings" data-watch>
				<?php wp_nonce_field( 'ipwc_gp_save_settings' ); ?>
				<input type="hidden" name="ipwc_gp_action" value="save_settings" />

				<div class="ipa-set">
					<nav class="ipa-toc" aria-label="بخش‌های تنظیمات">
						<?php foreach ( $toc as $id => $item ) : ?>
							<a href="#<?php echo esc_attr( $id ); ?>"><?php echo self::ico( $item[1], 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $item[0] ); ?></span></a>
						<?php endforeach; ?>
					</nav>

					<div>
						<section class="ipa-panel ipa-sec" id="ipa-s-status">
							<?php self::sec_head( 'ipa-s-status', 'وضعیت کلی', 'کل سیستم قیمت‌گذاری را از همین‌جا روشن یا خاموش کن.', 'power' ); ?>
							<?php self::row_switch( 'enabled', 'سیستم قیمت‌گذاری بر اساس درگاه فعال باشد', 'با خاموش‌بودنش، همه‌چیز دقیقاً مثل یک فروشگاه ووکامرسِ معمولی کار می‌کند.' ); ?>
							<?php self::row_switch( 'apply_pricing', 'قیمت درگاه روی مبلغ سبد و سفارش اثر بگذارد', 'وقتی خاموش است، قیمت‌ها فقط برای اطلاع در صفحه محصول دیده می‌شوند و مبلغ نهایی پرداخت تغییر نمی‌کند.' ); ?>
						</section>

						<section class="ipa-panel ipa-sec" id="ipa-s-product">
							<?php self::sec_head( 'ipa-s-product', 'صفحه محصول', 'هر درگاهی که قانون فعال دارد، یک کارت جدا می‌گیرد: لوگو، عبارت «هر قسط با …» و یک توضیح کوتاه.', 'tag' ); ?>
							<?php self::row_switch( 'show_on_product', 'در صفحه محصول نمایش داده شود' ); ?>
							<?php
							self::row_control(
								'جای نمایش',
								'پیش‌فرض همان جایگاهی است که ویجت‌های اقساطیِ درگاه‌ها معمولاً می‌نشینند.',
								self::select_html(
									'product_position',
									'ipa-f-pos',
									array(
										'after_cart'  => 'پایین دکمه‌ی افزودن به سبد (توصیه‌شده)',
										'before_cart' => 'بالای دکمه‌ی افزودن به سبد',
									),
									$s['product_position']
								),
								'ipa-f-pos'
							);
							?>
							<?php self::row_switch( 'show_logo', 'لوگوی درگاه نمایش داده شود' ); ?>
							<?php self::row_switch( 'show_installments', 'به‌صورت اقساطی نمایش داده شود', 'فقط برای درگاه‌هایی که در بخش «درگاه‌ها» برایشان تعداد قسط تعیین کرده‌ای.' ); ?>
							<?php self::row_switch( 'show_installment_amount', 'مبلغ هر قسط در عنوان دیده شود', 'روشن: «هر قسط با درگاه اقساطی ۱٬۳۳۳٬۷۵۰ تومان» — خاموش: «خرید اقساطی با این درگاه، جمعاً ۵٬۳۳۵٬۰۰۰ تومان».', 'show_installments=on' ); ?>
							<?php self::row_switch( 'show_old_price', 'قیمت پیش از تخفیف با خط‌خوردگی دیده شود', 'فقط برای درگاه‌های بدون قسط که رویشان تخفیف تعریف کرده‌ای.' ); ?>
							<?php
							self::row_control(
								'گزینه‌ی «نقدی / اقساطی» در صفحه محصول',
								'یک درگاه اقساطی انتخاب کن تا مشتری در باکس خرید بین نقدی و اقساطی یکی را برگزیند. قیمتِ ردیفِ محصول در سبد طبق همین انتخاب است و در صفحه پرداخت، قیمت دوباره بر اساس درگاهی که مشتری واقعاً انتخاب می‌کند محاسبه می‌شود.',
								self::select_html( 'price_box_gateway', 'ipa-f-pbg', $gw_opts, $s['price_box_gateway'] ),
								'ipa-f-pbg'
							);
							self::row_control(
								'برچسب این دو گزینه',
								'به‌جای اسم خودِ درگاه، این دو متن نشان داده می‌شود.',
								'<div class="ipa-pair"><input type="text" name="set[price_cash_label]" value="' . esc_attr( $s['price_cash_label'] ) . '" aria-label="عنوان گزینه‌ی نقدی" placeholder="پرداخت نقدی" /><input type="text" name="set[price_box_label]" value="' . esc_attr( $s['price_box_label'] ) . '" aria-label="عنوان گزینه‌ی اقساطی" placeholder="پرداخت اقساطی" /></div>'
							);
							?>
						</section>

						<section class="ipa-panel ipa-sec" id="ipa-s-cart">
							<?php self::sec_head( 'ipa-s-cart', 'سبد خرید و تسویه‌حساب', 'قیمتِ درگاه در سبد، تسویه‌حساب و سفارش چطور نمایش داده و اعمال شود.', 'cart' ); ?>
							<?php
							self::row_control(
								'طرز اعمال در سبد و سفارش',
								'در حالت توصیه‌شده، محصولات با قیمت اصلی می‌مانند و افزایش/تخفیفِ درگاه به‌صورت یک ردیف جدا در جمع کل، سفارش و ایمیل می‌آید. وقتی گزینه‌ی «نقدی/اقساطی در صفحه محصول» روشن باشد، قیمتِ خودِ محصول تغییر می‌کند.',
								self::select_html(
									'cart_mode',
									'ipa-f-cm',
									array(
										'fee'  => 'قیمت اصلی محصول + یک ردیف جدا (توصیه‌شده)',
										'item' => 'تغییر مستقیم قیمت خودِ محصول',
									),
									$s['cart_mode']
								),
								'ipa-f-cm'
							);
							?>
							<?php self::row_switch( 'show_cart_selector', 'انتخاب روش پرداخت از داخل سبد خرید', 'مشتری همان‌جا درگاه را انتخاب می‌کند و مبلغ سبد طبق آن محاسبه می‌شود؛ این انتخاب در تسویه‌حساب هم از قبل انتخاب‌شده می‌ماند.' ); ?>
							<?php self::row_switch( 'show_reasons', 'به‌جای اسم پیش‌فرض، از «دلیل‌ها» استفاده شود', 'دلیل تغییر قیمت و دلیل تخفیف هر قانون به‌جای نام ردیف می‌نشیند (مثلاً «مالیات بر ارزش افزوده»).' ); ?>
							<?php self::row_switch( 'show_on_cart', 'ریز محاسبات در سبد خرید دیده شود', 'فقط در حالت «تغییر مستقیم قیمت خودِ محصول» کاربرد دارد.', 'cart_mode=item' ); ?>
							<?php self::row_switch( 'show_on_checkout', 'ریز محاسبات در تسویه‌حساب دیده شود', 'فقط در حالت «تغییر مستقیم قیمت خودِ محصول» کاربرد دارد.', 'cart_mode=item' ); ?>
							<?php self::row_switch( 'show_breakdown', 'ردیف‌های ریز محاسبه نشان داده شود', 'یعنی ردیف‌های «قیمت پایه»، «افزایش/کاهش» و «تخفیف» — فقط در حالت «تغییر مستقیم قیمت خودِ محصول».', 'cart_mode=item' ); ?>
						</section>

						<section class="ipa-panel ipa-sec" id="ipa-s-calc">
							<?php self::sec_head( 'ipa-s-calc', 'محاسبه', 'برخورد با مالیات و گرد کردن مبلغ نهایی.', 'calc' ); ?>
							<?php
							self::row_control(
								'محاسبه نسبت به مالیات، کِی انجام شود؟',
								'در حالت «بعد از مالیات»، محاسبه روی قیمتِ شامل مالیات انجام می‌شود.',
								self::select_html(
									'tax_mode',
									'ipa-f-tax',
									array(
										'before_tax' => 'قبل از مالیات (توصیه‌شده)',
										'after_tax'  => 'بعد از مالیات',
									),
									$s['tax_mode']
								),
								'ipa-f-tax'
							);
							self::row_control(
								'گرد کردن قیمت درگاه',
								'مثلاً گرد کردن به نزدیک‌ترین ۱٬۰۰۰ تومان. عدد سمت چپ، گامِ گرد کردن است.',
								'<div class="ipa-pair">' . self::select_html(
									'round_mode',
									'ipa-f-rm',
									array(
										'none'    => 'گرد نشود',
										'nearest' => 'نزدیک‌ترین عدد',
										'up'      => 'رو به بالا',
										'down'    => 'رو به پایین',
									),
									$s['round_mode']
								) . '<input type="text" class="ipa-ltr" name="set[round_to]" value="' . esc_attr( IPWC_GP_Helper::clean_num( $s['round_to'] ) ) . '" placeholder="1000" aria-label="گام گرد کردن" inputmode="numeric" /></div>',
								'ipa-f-rm'
							);
							?>
						</section>

						<section class="ipa-panel ipa-sec" id="ipa-s-look">
							<?php self::sec_head( 'ipa-s-look', 'ظاهر', 'رنگ دکمه‌ها و قیمت‌ها در صفحه محصول.', 'palette' ); ?>
							<?php
							self::row_control(
								'رنگ اصلی',
								'روی دکمه و قیمت درگاه اعمال می‌شود.',
								'<div class="ipa-color"><input type="color" id="ipa-f-pc" name="set[primary_color]" value="' . esc_attr( $s['primary_color'] ) . '" /><code data-hex="primary_color"></code></div>',
								'ipa-f-pc'
							);
							self::row_control(
								'رنگ قیمتِ تخفیف‌دار',
								'',
								'<div class="ipa-color"><input type="color" id="ipa-f-dc" name="set[discount_color]" value="' . esc_attr( $s['discount_color'] ) . '" /><code data-hex="discount_color"></code></div>',
								'ipa-f-dc'
							);
							?>
							<div class="ipa-look" id="ipa-look" aria-hidden="true">
								<small>پیش‌نمایش (با همین رنگ‌ها، همین الان)</small>
								<div class="ipa-look-card">
									<span class="ipa-av">ن</span>
									<span class="ipa-look-name">هر قسط با درگاه اقساطی</span>
									<span><span class="ipa-look-old">۵٬۰۰۰٬۰۰۰</span><span class="ipa-look-price">۴٬۵۰۰٬۰۰۰ <?php echo esc_html( $cur ); ?></span> <span class="ipa-look-off">۱۰٪ تخفیف</span></span>
								</div>
							</div>
							<?php
							self::row_control(
								'CSS دلخواه',
								'کلاس‌های در دسترس: .hgp-toggle  .hgp-panel  .hgp-item  .hgp-name  .hgp-price',
								'<textarea id="ipa-f-css" name="set[custom_css]" spellcheck="false">' . esc_textarea( $s['custom_css'] ) . '</textarea>',
								'ipa-f-css',
								'',
								true
							);
							?>
						</section>

						<div class="ipa-bar">
							<span class="ipa-bar-msg" aria-live="polite">تغییرات بعد از ذخیره، همان لحظه روی سایت اعمال می‌شوند.</span>
							<button type="submit" class="ipa-btn">ذخیره‌ی تنظیمات</button>
						</div>
					</div>
				</div>
			</form>
			<?php
		}
	}

endif;

// --- End of includes/admin/class-ipwc-gp-admin.php · Developed by Ali Varshochi ---
