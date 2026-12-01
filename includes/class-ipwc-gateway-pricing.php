<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-gateway-pricing.php
 */
/**
 * IPWC Gateway Pricing Engine — integrated gateway pricing, rules, cart selection and UI.
 * This module is bundled into IPWC and uses the IPWC namespace/options.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! defined( 'IPWC_GP_VERSION' ) ) define( 'IPWC_GP_VERSION', '2.0.0' );
if ( ! defined( 'IPWC_GP_DB_VERSION' ) ) define( 'IPWC_GP_DB_VERSION', '1.0.0' );
if ( ! defined( 'IPWC_GP_PAGE' ) ) define( 'IPWC_GP_PAGE', 'ipwc-gateway-pricing' );
if ( ! defined( 'IPWC_GP_OPT_SETTINGS' ) ) define( 'IPWC_GP_OPT_SETTINGS', 'ipwc_gateway_pricing_settings' );
if ( ! defined( 'IPWC_GP_OPT_GATEWAYS' ) ) define( 'IPWC_GP_OPT_GATEWAYS', 'ipwc_gateway_pricing_gateways' );
if ( ! defined( 'IPWC_GP_OPT_DBV' ) ) define( 'IPWC_GP_OPT_DBV', 'ipwc_gateway_pricing_db_version' );



	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 1) IPWC_GP_Helper — تنظیمات، درگاه‌ها و ابزارهای عمومی
	 * ================================================================== */
	final class IPWC_GP_Helper {

		private static $settings    = null;
		private static $gateways    = null;
		private static $wc_gateways = null;

		/** مقادیر پیش‌فرض تنظیمات عمومی */
		public static function default_settings() {
			return array(
				'enabled'          => 'yes',
				'apply_pricing'    => 'yes',
				'show_on_product'  => 'yes',
				'product_position' => 'after_cart',
				'price_box_gateway' => '',
				'price_box_label'   => 'پرداخت اقساطی',
				'price_cash_label'  => 'پرداخت نقدی',
				'show_logo'        => 'yes',
				'show_old_price'   => 'no',
				'show_installments'       => 'yes',
				'show_installment_amount' => 'yes',
				'show_cart_selector'      => 'yes',
				'cart_mode'               => 'fee',
				'show_on_cart'     => 'yes',
				'show_on_checkout' => 'yes',
				'show_breakdown'   => 'yes',
				'show_reasons'     => 'yes',
				'tax_mode'         => 'before_tax',
				'round_mode'       => 'none',
				'round_to'         => 1000,
				'primary_color'    => '#2563eb',
				'discount_color'   => '#16a34a',
				'custom_css'       => '',
			);
		}

		public static function settings() {
			if ( null === self::$settings ) {
				$saved          = get_option( IPWC_GP_OPT_SETTINGS, array() );
				$saved          = is_array( $saved ) ? $saved : array();
				self::$settings = array_merge( self::default_settings(), $saved );
			}
			return self::$settings;
		}

		public static function get( $key, $default = '' ) {
			$s = self::settings();
			return isset( $s[ $key ] ) ? $s[ $key ] : $default;
		}

		public static function is_on( $key ) {
			return 'yes' === self::get( $key, 'no' );
		}

		public static function save_settings( $data ) {
			update_option( IPWC_GP_OPT_SETTINGS, $data, false );
			self::$settings = null;
		}

		/** تنظیمات نمایشی هر درگاه: عنوان، لوگو و تعداد اقساط */
		public static function gateway_config( $gateway_id ) {
			if ( null === self::$gateways ) {
				$saved          = get_option( IPWC_GP_OPT_GATEWAYS, array() );
				self::$gateways = is_array( $saved ) ? $saved : array();
			}
			$cfg = isset( self::$gateways[ $gateway_id ] ) && is_array( self::$gateways[ $gateway_id ] ) ? self::$gateways[ $gateway_id ] : array();
			return array_merge( array( 'title' => '', 'logo_id' => 0, 'installments' => 0, 'description' => '' ), $cfg );
		}

		/** درگاه گزینه‌ی «قیمت اقساطی» صفحه محصول (خالی = این قابلیت خاموش است یا درگاه در ووکامرس غیرفعال است) */
		public static function choice_gateway() {
			$gid = (string) self::get( 'price_box_gateway', '' );
			if ( ! self::is_on( 'enabled' ) || ! self::is_on( 'apply_pricing' ) ) {
				return '';
			}
			$active = self::active_gateways();
			if ( '' !== $gid && isset( $active[ $gid ] ) ) {
				return $gid;
			}
			// Compatibility with the original IPWC gateway tagging system.
			$legacy = get_option( IPWC_OPTION_GATEWAY_TYPES, array() );
			if ( is_array( $legacy ) ) {
				foreach ( $legacy as $legacy_id => $type ) {
					if ( 'installment' === $type && isset( $active[ $legacy_id ] ) ) {
						return (string) $legacy_id;
					}
				}
			}
			return '';
		}

		/** تعداد اقساط درگاه (کمتر از ۲ یعنی درگاه اقساطی نیست) */
		public static function installments( $gateway_id ) {
			$cfg = self::gateway_config( $gateway_id );
			$n   = absint( $cfg['installments'] );
			return $n >= 2 ? $n : 0;
		}

		/** متن «۴ قسط · هر قسط X» برای نمایش کنار نام درگاه */
		public static function installment_html( $gateway_id, $total, $is_range = false ) {
			$n = self::installments( $gateway_id );
			if ( ! $n || ! self::is_on( 'show_installments' ) ) {
				return '';
			}
			$out = esc_html( number_format_i18n( $n ) . ' قسط' );
			if ( self::is_on( 'show_installment_amount' ) && $total > 0 && ! $is_range ) {
				$each = round( (float) $total / $n, wc_get_price_decimals() );
				$out .= ' · هر قسط ' . wp_kses_post( wc_price( $each ) );
			}
			return '<small class="hgp-inst">' . $out . '</small>';
		}

		public static function save_gateways_config( $data ) {
			update_option( IPWC_GP_OPT_GATEWAYS, $data, false );
			self::$gateways = null;
		}

		/** همه درگاه‌های ثبت‌شده ووکامرس — کاملاً داینامیک، بدون Hard Code */
		public static function wc_gateways() {
			if ( null !== self::$wc_gateways ) {
				return self::$wc_gateways;
			}
			$list = array();
			if ( function_exists( 'WC' ) && WC() && is_callable( array( WC(), 'payment_gateways' ) ) ) {
				$pg = WC()->payment_gateways();
				if ( $pg && is_callable( array( $pg, 'payment_gateways' ) ) ) {
					foreach ( (array) $pg->payment_gateways() as $id => $gw ) {
						if ( is_object( $gw ) ) {
							$list[ $id ] = $gw;
						}
					}
				}
			}
			self::$wc_gateways = $list;
			return $list;
		}

		/**
		 * درگاه‌هایی که در ووکامرس فعال هستند.
		 * عمداً از get_available_payment_gateways استفاده نمی‌کنیم تا
		 * داخل محاسبه‌ی سبد، حلقه‌ی بازگشتی (recursion) ایجاد نشود.
		 */
		public static function active_gateways() {
			$out = array();
			foreach ( self::wc_gateways() as $id => $gw ) {
				if ( isset( $gw->enabled ) && 'yes' === $gw->enabled ) {
					$out[ $id ] = $gw;
				}
			}
			return $out;
		}

		public static function wc_gateway_title( $gateway_id ) {
			$all = self::wc_gateways();
			if ( isset( $all[ $gateway_id ] ) ) {
				$t = $all[ $gateway_id ]->get_title();
				if ( '' !== trim( (string) $t ) ) {
					return $t;
				}
				if ( ! empty( $all[ $gateway_id ]->method_title ) ) {
					return $all[ $gateway_id ]->method_title;
				}
			}
			return $gateway_id;
		}

		public static function gateway_title( $gateway_id ) {
			$cfg = self::gateway_config( $gateway_id );
			if ( '' !== trim( (string) $cfg['title'] ) ) {
				return $cfg['title'];
			}
			return self::wc_gateway_title( $gateway_id );
		}

		public static function gateway_logo_url( $gateway_id, $size = 'thumbnail' ) {
			$cfg = self::gateway_config( $gateway_id );
			$id  = absint( $cfg['logo_id'] );
			if ( ! $id ) {
				return '';
			}
			$src = wp_get_attachment_image_url( $id, $size );
			return $src ? $src : '';
		}

		/** تبدیل ارقام فارسی/عربی و جداکننده‌ها به عدد اعشاری معتبر */
		public static function to_float( $value ) {
			$value = (string) $value;
			$fa    = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '٫' );
			$en    = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.' );
			$value = str_replace( $fa, $en, $value );
			$value = str_replace( array( ',', '،', '٬', ' ', "\xc2\xa0" ), '', $value );
			$value = preg_replace( '/[^0-9\.\-]/', '', $value );
			return (float) $value;
		}

		/** لیست شناسه‌ها از آرایه یا رشته‌ی کاما‌جدا */
		public static function id_list( $value ) {
			if ( is_array( $value ) ) {
				$list = $value;
			} else {
				$list = explode( ',', (string) $value );
			}
			return array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
		}

		/** نمایش عدد بدون صفرهای اضافه (برای input ها) */
		public static function clean_num( $value ) {
			$value = (float) $value;
			if ( 0.0 === $value ) {
				return '';
			}
			return rtrim( rtrim( number_format( $value, 4, '.', '' ), '0' ), '.' );
		}

		public static function currency() {
			$c = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '';
			$c = trim( wp_strip_all_tags( html_entity_decode( (string) $c, ENT_QUOTES, 'UTF-8' ) ) );
			return '' !== $c ? $c : 'تومان';
		}

		public static function target_labels() {
			return array(
				'all'      => 'همه محصولات',
				'category' => 'دسته‌بندی‌ها',
				'product'  => 'محصولات انتخابی',
			);
		}

		public static function source_labels() {
			return array(
				'product'  => 'قانون محصول',
				'category' => 'قانون دسته‌بندی',
				'all'      => 'قانون همه محصولات',
				'gateway'  => 'پیش‌فرض درگاه',
				'none'     => 'بدون قانون',
			);
		}

		public static function percent_label( $value ) {
			$value = (float) $value;
			$out   = rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
			return $out . '٪';
		}

		/** خلاصه‌ی متنی تغییر قیمت یک قانون */
		public static function price_summary( $r ) {
			$v = (float) $r['price_value'];
			switch ( $r['price_type'] ) {
				case 'percent':
					return ( 'decrease' === $r['price_op'] ? '−' : '+' ) . self::percent_label( $v );
				case 'fixed':
					return ( 'decrease' === $r['price_op'] ? '−' : '+' ) . wp_strip_all_tags( wc_price( $v ) );
				case 'exact':
					return '= ' . wp_strip_all_tags( wc_price( $v ) );
				default:
					return 'بدون تغییر';
			}
		}

		/** خلاصه‌ی متنی تخفیف یک قانون */
		public static function discount_summary( $r ) {
			$v = (float) $r['discount_value'];
			switch ( $r['discount_type'] ) {
				case 'percent':
					return self::percent_label( $v );
				case 'fixed':
					return wp_strip_all_tags( wc_price( $v ) );
				default:
					return '—';
			}
		}
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 2) IPWC_GP_DB — جدول اختصاصی قوانین + CRUD با Prepared SQL
	 * ================================================================== */
	final class IPWC_GP_DB {

		public static function table() {
			global $wpdb;
			return $wpdb->prefix . 'ipwc_gp_rules';
		}

		public static function maybe_install() {
			if ( get_option( IPWC_GP_OPT_DBV ) === IPWC_GP_DB_VERSION ) {
				return;
			}
			self::install();
			update_option( IPWC_GP_OPT_DBV, IPWC_GP_DB_VERSION, true );
			self::migrate();
		}

		public static function install() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$table   = self::table();
			$charset = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				title VARCHAR(191) NOT NULL DEFAULT '',
				target VARCHAR(20) NOT NULL DEFAULT 'all',
				product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				product_ids TEXT NULL,
				category_ids TEXT NULL,
				gateway_id VARCHAR(100) NOT NULL DEFAULT '',
				price_type VARCHAR(20) NOT NULL DEFAULT 'none',
				price_op VARCHAR(10) NOT NULL DEFAULT 'increase',
				price_value DECIMAL(20,6) NOT NULL DEFAULT 0,
				discount_type VARCHAR(20) NOT NULL DEFAULT 'none',
				discount_value DECIMAL(20,6) NOT NULL DEFAULT 0,
				price_reason VARCHAR(500) NOT NULL DEFAULT '',
				discount_reason VARCHAR(500) NOT NULL DEFAULT '',
				priority INT NOT NULL DEFAULT 10,
				status TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NULL DEFAULT NULL,
				updated_at DATETIME NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY gateway_id (gateway_id),
				KEY target (target),
				KEY product_id (product_id),
				KEY status (status)
			) {$charset};";

			dbDelta( $sql );
		}

		/** ارتقا از نسخه 1.0: محصول تکی → لیست محصولات، قانون پیش‌فرض درگاه → قانون «همه محصولات» */
		private static function migrate() {
			global $wpdb;
			$table = self::table();

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- بدون ورودی کاربر.
			$wpdb->query( "UPDATE {$table} SET product_ids = CAST(product_id AS CHAR) WHERE target = 'product' AND product_id > 0 AND (product_ids IS NULL OR product_ids = '')" );

			$cfgs = get_option( IPWC_GP_OPT_GATEWAYS, array() );
			if ( ! is_array( $cfgs ) || empty( $cfgs ) ) {
				return;
			}
			$clean = array();
			foreach ( $cfgs as $gid => $cfg ) {
				if ( ! is_array( $cfg ) ) {
					continue;
				}
				$pt = isset( $cfg['price_type'] ) ? $cfg['price_type'] : 'none';
				$dt = isset( $cfg['discount_type'] ) ? $cfg['discount_type'] : 'none';
				$on = ! isset( $cfg['enabled'] ) || 'yes' === $cfg['enabled'];
				if ( $on && ( 'none' !== $pt || 'none' !== $dt ) ) {
					self::save_rule(
						array(
							'title'           => 'پیش‌فرض درگاه (منتقل‌شده)',
							'target'          => 'all',
							'gateway_id'      => $gid,
							'price_type'      => $pt,
							'price_op'        => isset( $cfg['price_op'] ) ? $cfg['price_op'] : 'increase',
							'price_value'     => isset( $cfg['price_value'] ) ? $cfg['price_value'] : 0,
							'discount_type'   => $dt,
							'discount_value'  => isset( $cfg['discount_value'] ) ? $cfg['discount_value'] : 0,
							'price_reason'    => isset( $cfg['price_reason'] ) ? $cfg['price_reason'] : '',
							'discount_reason' => isset( $cfg['discount_reason'] ) ? $cfg['discount_reason'] : '',
							'priority'        => 100,
							'status'          => '1',
						),
						0
					);
				}
				$clean[ $gid ] = array(
					'title'   => isset( $cfg['title'] ) ? sanitize_text_field( $cfg['title'] ) : '',
					'logo_id' => isset( $cfg['logo_id'] ) ? absint( $cfg['logo_id'] ) : 0,
				);
			}
			IPWC_GP_Helper::save_gateways_config( $clean );
		}

		/**
		 * پاکسازی داده‌ی قانون.
		 * هم فرم ساده‌ی پنل (price_mode / price_unit / discount_unit) را می‌پذیرد
		 * و هم ساختار خام دیتابیس (برای کپی و انتقال).
		 */
		public static function sanitize_rule( $raw ) {
			$targets = array_keys( IPWC_GP_Helper::target_labels() );
			$target  = ( isset( $raw['target'] ) && in_array( $raw['target'], $targets, true ) ) ? $raw['target'] : 'all';

			// --- قیمت درگاه ---
			if ( isset( $raw['price_mode'] ) ) {
				$mode = in_array( $raw['price_mode'], array( 'none', 'increase', 'decrease', 'exact' ), true ) ? $raw['price_mode'] : 'none';
				$unit = ( isset( $raw['price_unit'] ) && 'fixed' === $raw['price_unit'] ) ? 'fixed' : 'percent';
				if ( 'none' === $mode ) {
					$price_type = 'none';
					$price_op   = 'increase';
				} elseif ( 'exact' === $mode ) {
					$price_type = 'exact';
					$price_op   = 'increase';
				} else {
					$price_type = $unit;
					$price_op   = $mode;
				}
			} else {
				$price_type = ( isset( $raw['price_type'] ) && in_array( $raw['price_type'], array( 'none', 'percent', 'fixed', 'exact' ), true ) ) ? $raw['price_type'] : 'none';
				$price_op   = ( isset( $raw['price_op'] ) && 'decrease' === $raw['price_op'] ) ? 'decrease' : 'increase';
			}
			$price_value = max( 0, IPWC_GP_Helper::to_float( isset( $raw['price_value'] ) ? $raw['price_value'] : 0 ) );
			if ( 'none' === $price_type ) {
				$price_value = 0;
			}
			if ( 'percent' === $price_type && 'decrease' === $price_op ) {
				$price_value = min( 100, $price_value );
			}

			// --- تخفیف درگاه ---
			$discount_value = max( 0, IPWC_GP_Helper::to_float( isset( $raw['discount_value'] ) ? $raw['discount_value'] : 0 ) );
			if ( isset( $raw['discount_unit'] ) ) {
				$discount_type = ( $discount_value > 0 ) ? ( 'fixed' === $raw['discount_unit'] ? 'fixed' : 'percent' ) : 'none';
			} else {
				$discount_type = ( isset( $raw['discount_type'] ) && in_array( $raw['discount_type'], array( 'none', 'percent', 'fixed' ), true ) ) ? $raw['discount_type'] : 'none';
			}
			if ( 'none' === $discount_type ) {
				$discount_value = 0;
			}
			if ( 'percent' === $discount_type ) {
				$discount_value = min( 100, $discount_value );
			}

			// --- محدوده ---
			$products = ( 'product' === $target && isset( $raw['product_ids'] ) ) ? IPWC_GP_Helper::id_list( $raw['product_ids'] ) : array();
			$cats     = ( 'category' === $target && isset( $raw['category_ids'] ) ) ? IPWC_GP_Helper::id_list( $raw['category_ids'] ) : array();

			return array(
				'title'           => isset( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '',
				'target'          => $target,
				'product_id'      => $products ? (int) $products[0] : 0,
				'product_ids'     => implode( ',', $products ),
				'category_ids'    => implode( ',', $cats ),
				'gateway_id'      => isset( $raw['gateway_id'] ) ? sanitize_text_field( $raw['gateway_id'] ) : '',
				'price_type'      => $price_type,
				'price_op'        => $price_op,
				'price_value'     => $price_value,
				'discount_type'   => $discount_type,
				'discount_value'  => $discount_value,
				'price_reason'    => isset( $raw['price_reason'] ) ? sanitize_text_field( $raw['price_reason'] ) : '',
				'discount_reason' => isset( $raw['discount_reason'] ) ? sanitize_text_field( $raw['discount_reason'] ) : '',
				'priority'        => ( isset( $raw['priority'] ) && '' !== (string) $raw['priority'] ) ? (int) IPWC_GP_Helper::to_float( $raw['priority'] ) : 10,
				'status'          => ( isset( $raw['status'] ) && '1' === (string) $raw['status'] ) ? 1 : 0,
			);
		}

		/** اعتبارسنجی سمت سرور — کد خطا یا رشته‌ی خالی */
		public static function validate( $d ) {
			if ( '' === $d['gateway_id'] || ! array_key_exists( $d['gateway_id'], IPWC_GP_Helper::wc_gateways() ) ) {
				return 'err_gateway';
			}
			if ( 'product' === $d['target'] && '' === $d['product_ids'] ) {
				return 'err_products';
			}
			if ( 'category' === $d['target'] && '' === $d['category_ids'] ) {
				return 'err_cats';
			}
			if ( 'none' === $d['price_type'] && 'none' === $d['discount_type'] ) {
				return 'err_empty';
			}
			return '';
		}

		private static function formats( $data ) {
			$map = array(
				'product_id'     => '%d',
				'priority'       => '%d',
				'status'         => '%d',
				'price_value'    => '%f',
				'discount_value' => '%f',
			);
			$out = array();
			foreach ( array_keys( $data ) as $k ) {
				$out[] = isset( $map[ $k ] ) ? $map[ $k ] : '%s';
			}
			return $out;
		}

		public static function save_rule( $raw, $id = 0 ) {
			global $wpdb;
			$data = self::sanitize_rule( $raw );
			$id   = absint( $id );
			$now  = current_time( 'mysql' );

			$data['updated_at'] = $now;
			if ( $id > 0 ) {
				$ok = $wpdb->update( self::table(), $data, array( 'id' => $id ), self::formats( $data ), array( '%d' ) );
				self::flush_cache();
				return ( false === $ok ) ? 0 : $id;
			}

			$data['created_at'] = $now;
			$ok                 = $wpdb->insert( self::table(), $data, self::formats( $data ) );
			self::flush_cache();
			return $ok ? (int) $wpdb->insert_id : 0;
		}

		public static function duplicate_rule( $id ) {
			$rule = self::get_rule( $id );
			if ( ! $rule ) {
				return 0;
			}
			unset( $rule['id'], $rule['created_at'], $rule['updated_at'] );
			$rule['title']  = trim( $rule['title'] . ' (کپی)' );
			$rule['status'] = '0';
			return self::save_rule( $rule, 0 );
		}

		public static function delete_rule( $id ) {
			global $wpdb;
			$ok = $wpdb->delete( self::table(), array( 'id' => absint( $id ) ), array( '%d' ) );
			self::flush_cache();
			return (bool) $ok;
		}

		public static function toggle_rule( $id, $status ) {
			global $wpdb;
			$ok = $wpdb->update(
				self::table(),
				array( 'status' => $status ? 1 : 0, 'updated_at' => current_time( 'mysql' ) ),
				array( 'id' => absint( $id ) ),
				array( '%d', '%s' ),
				array( '%d' )
			);
			self::flush_cache();
			return ( false !== $ok );
		}

		public static function get_rule( $id ) {
			global $wpdb;
			$table = self::table();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- نام جدول از $wpdb->prefix ساخته شده است.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ), ARRAY_A );
			return $row ? $row : null;
		}

		/** لیست صفحه‌بندی‌شده برای پنل */
		public static function list_rules( $args = array() ) {
			global $wpdb;
			$args = wp_parse_args(
				$args,
				array(
					'per_page' => 20,
					'page'     => 1,
					'gateway'  => '',
					'target'   => '',
				)
			);

			$table  = self::table();
			$where  = ' WHERE 1=1';
			$params = array();

			if ( '' !== $args['gateway'] ) {
				$where   .= ' AND gateway_id = %s';
				$params[] = $args['gateway'];
			}
			if ( '' !== $args['target'] ) {
				$where   .= ' AND target = %s';
				$params[] = $args['target'];
			}

			$count_sql = "SELECT COUNT(*) FROM {$table}" . $where;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = $params ? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : (int) $wpdb->get_var( $count_sql );

			$per_page = max( 1, absint( $args['per_page'] ) );
			$offset   = max( 0, ( absint( $args['page'] ) - 1 ) * $per_page );

			$sql      = "SELECT * FROM {$table}" . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d';
			$params[] = $per_page;
			$params[] = $offset;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

			return array(
				'rows'  => $rows ? $rows : array(),
				'total' => $total,
				'pages' => (int) ceil( $total / $per_page ),
			);
		}

		/** همه قوانین فعال — یک کوئری در هر ریکوئست، با Object Cache */
		public static function active_rules() {
			$cached = wp_cache_get( 'active_rules', 'ipwc_gp' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			global $wpdb;
			$table = self::table();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 1", ARRAY_A );
			$rows = $rows ? $rows : array();
			wp_cache_set( 'active_rules', $rows, 'ipwc_gp', HOUR_IN_SECONDS );
			return $rows;
		}

		public static function flush_cache() {
			wp_cache_delete( 'active_rules', 'ipwc_gp' );
			IPWC_GP_Engine::reset_runtime_cache();
		}

		/** تعداد قوانین فعال هر درگاه */
		public static function count_by_gateway() {
			$out = array();
			foreach ( self::active_rules() as $r ) {
				$g         = $r['gateway_id'];
				$out[ $g ] = isset( $out[ $g ] ) ? $out[ $g ] + 1 : 1;
			}
			return $out;
		}

		/** آمار داشبورد */
		public static function stats() {
			global $wpdb;
			$table = self::table();
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			$active = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 1" );
			$scopes = $wpdb->get_results( "SELECT target, product_ids, category_ids FROM {$table} WHERE target IN ('product','category')", ARRAY_A );
			$latest = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 5", ARRAY_A );
			// phpcs:enable

			$products = array();
			$cats     = array();
			foreach ( (array) $scopes as $s ) {
				if ( 'product' === $s['target'] ) {
					foreach ( IPWC_GP_Helper::id_list( $s['product_ids'] ) as $pid ) {
						$products[ $pid ] = true;
					}
				} else {
					foreach ( IPWC_GP_Helper::id_list( $s['category_ids'] ) as $cid ) {
						$cats[ $cid ] = true;
					}
				}
			}

			return array(
				'rules_total'  => $total,
				'rules_active' => $active,
				'products'     => count( $products ),
				'categories'   => count( $cats ),
				'gateways'     => count( IPWC_GP_Helper::wc_gateways() ),
				'gw_active'    => count( IPWC_GP_Helper::active_gateways() ),
				'latest'       => $latest ? $latest : array(),
			);
		}
	}


	/** Resolve the legacy IPWC installment gateway without coupling the new UI to the old filter class. */
	function IPWC_Helper_legacy_installment_gateway() {
		$legacy = get_option( IPWC_OPTION_GATEWAY_TYPES, array() );
		if ( is_array( $legacy ) ) {
			foreach ( $legacy as $id => $type ) {
				if ( 'installment' === $type ) { return (string) $id; }
			}
		}
		return IPWC_GP_Helper::get( 'price_box_gateway', '' );
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 3) IPWC_GP_Engine — موتور محاسبه (تنها منبع حقیقت قیمت)
	 * ================================================================== */
	final class IPWC_GP_Engine {

		private static $resolved = array();
		private static $cat_map  = array();

		public static function reset_runtime_cache() {
			self::$resolved = array();
			self::$cat_map  = array();
		}

		private static function target_rank( $target ) {
			switch ( $target ) {
				case 'product':
					return 1;
				case 'category':
					return 2;
				default:
					return 3;
			}
		}

		/** مرتب‌سازی: محصول > دسته > همه، سپس priority کمتر، سپس جدیدتر */
		public static function compare_rules( $a, $b ) {
			$ra = self::target_rank( $a['target'] );
			$rb = self::target_rank( $b['target'] );
			if ( $ra !== $rb ) {
				return ( $ra < $rb ) ? -1 : 1;
			}
			$pa = (int) $a['priority'];
			$pb = (int) $b['priority'];
			if ( $pa !== $pb ) {
				return ( $pa < $pb ) ? -1 : 1;
			}
			return ( (int) $a['id'] > (int) $b['id'] ) ? -1 : 1;
		}

		private static function product_cat_ids( $product_id ) {
			$product_id = absint( $product_id );
			if ( ! isset( self::$cat_map[ $product_id ] ) ) {
				$ids                          = function_exists( 'wc_get_product_cat_ids' ) ? wc_get_product_cat_ids( $product_id ) : array();
				self::$cat_map[ $product_id ] = array_map( 'absint', (array) $ids );
			}
			return self::$cat_map[ $product_id ];
		}

		/**
		 * قانون برنده برای یک محصول و یک درگاه.
		 * اولویت: قانون محصول → قانون دسته‌بندی → قانون همه محصولات.
		 * اگر قانونی نباشد null برمی‌گردد و قیمت دست‌نخورده می‌ماند.
		 */
		public static function find_rule( $product_id, $gateway_id ) {
			$product_id = absint( $product_id );
			$cache_key  = $product_id . '|' . $gateway_id;
			if ( array_key_exists( $cache_key, self::$resolved ) ) {
				return self::$resolved[ $cache_key ];
			}

			$product = wc_get_product( $product_id );
			$ids     = array( $product_id );
			$cat_src = $product_id;
			if ( $product && $product->get_parent_id() ) {
				$ids[]   = (int) $product->get_parent_id();
				$cat_src = (int) $product->get_parent_id();
			}
			$cats = self::product_cat_ids( $cat_src );

			$matches = array();
			foreach ( IPWC_GP_DB::active_rules() as $rule ) {
				if ( (string) $rule['gateway_id'] !== (string) $gateway_id ) {
					continue;
				}
				if ( 'product' === $rule['target'] ) {
					$list = IPWC_GP_Helper::id_list( isset( $rule['product_ids'] ) && '' !== (string) $rule['product_ids'] ? $rule['product_ids'] : $rule['product_id'] );
					if ( ! array_intersect( $list, $ids ) ) {
						continue;
					}
				} elseif ( 'category' === $rule['target'] ) {
					$list = IPWC_GP_Helper::id_list( $rule['category_ids'] );
					if ( ! $list || ! array_intersect( $list, $cats ) ) {
						continue;
					}
				} elseif ( 'all' !== $rule['target'] ) {
					continue;
				}
				$matches[] = $rule;
			}

			// If no explicit gateway rule exists, preserve the original IPWC
			// cash/installment behavior for the configured installment gateway.
			if ( ! $matches && $gateway_id === IPWC_Helper_legacy_installment_gateway() && class_exists( 'IPWC_Price_Calculator' ) && $product ) {
				$matches[] = array(
					'id' => 0,
					'target' => 'all',
					'gateway_id' => $gateway_id,
					'price_type' => 'percent',
					'price_op' => 'increase',
					'price_value' => IPWC_Price_Calculator::get_percentage( $product ),
					'discount_type' => 'none',
					'discount_value' => 0,
					'priority' => 9999,
					'source' => 'legacy_ipwc',
				);
			}

			$winner = null;
			if ( $matches ) {
				usort( $matches, array( __CLASS__, 'compare_rules' ) );
				$winner           = $matches[0];
				$winner['source'] = $winner['target'];
			}

			self::$resolved[ $cache_key ] = $winner;
			return $winner;
		}

		public static function round_price( $value ) {
			$value = (float) $value;
			$mode  = IPWC_GP_Helper::get( 'round_mode', 'none' );
			$step  = (float) IPWC_GP_Helper::get( 'round_to', 1000 );

			if ( 'none' === $mode || $step <= 0 ) {
				return round( $value, wc_get_price_decimals() );
			}
			switch ( $mode ) {
				case 'up':
					$value = ceil( $value / $step ) * $step;
					break;
				case 'down':
					$value = floor( $value / $step ) * $step;
					break;
				default:
					$value = round( $value / $step ) * $step;
			}
			return round( $value, wc_get_price_decimals() );
		}

		/**
		 * هسته محاسبه — ترتیب دقیق:
		 * قیمت پایه → تعدیل درگاه → قیمت درگاه → تخفیف اختصاصی → قیمت نهایی
		 */
		public static function calculate( $base, $rule ) {
			$base = max( 0, (float) $base );

			$out = array(
				'has_rule'        => false,
				'source'          => 'none',
				'rule_id'         => 0,
				'base'            => $base,
				'gateway_price'   => $base,
				'adjust'          => 0.0,
				'adjust_label'    => '',
				'price_type'      => 'none',
				'price_op'        => 'increase',
				'price_value'     => 0.0,
				'discount'        => 0.0,
				'discount_label'  => '',
				'discount_type'   => 'none',
				'discount_value'  => 0.0,
				'final'           => $base,
				'price_reason'    => '',
				'discount_reason' => '',
			);

			if ( ! is_array( $rule ) ) {
				$out['final']         = self::round_price( $base );
				$out['gateway_price'] = $out['final'];
				return $out;
			}

			$type = isset( $rule['price_type'] ) ? $rule['price_type'] : 'none';
			$op   = ( isset( $rule['price_op'] ) && 'decrease' === $rule['price_op'] ) ? -1 : 1;
			$val  = isset( $rule['price_value'] ) ? (float) $rule['price_value'] : 0.0;

			$gateway_price = $base;
			if ( 'exact' === $type ) {
				$gateway_price = max( 0, $val );
			} elseif ( 'percent' === $type ) {
				$gateway_price = $base + ( $base * $val / 100 * $op );
			} elseif ( 'fixed' === $type ) {
				$gateway_price = $base + ( $val * $op );
			}
			$gateway_price = self::round_price( max( 0, $gateway_price ) );

			// تخفیف اختصاصی — فقط روی قیمت همین درگاه
			$d_type   = isset( $rule['discount_type'] ) ? $rule['discount_type'] : 'none';
			$d_val    = isset( $rule['discount_value'] ) ? (float) $rule['discount_value'] : 0.0;
			$discount = 0.0;
			if ( 'percent' === $d_type ) {
				$discount = $gateway_price * $d_val / 100;
			} elseif ( 'fixed' === $d_type ) {
				$discount = $d_val;
			}
			$discount = min( max( 0, $discount ), $gateway_price );
			$final    = self::round_price( $gateway_price - $discount );
			$discount = $gateway_price - $final;

			$out['has_rule']        = true;
			$out['source']          = isset( $rule['source'] ) ? $rule['source'] : ( isset( $rule['target'] ) ? $rule['target'] : 'none' );
			$out['rule_id']         = isset( $rule['id'] ) ? (int) $rule['id'] : 0;
			$out['gateway_price']   = $gateway_price;
			$out['adjust']          = $gateway_price - $base;
			$out['price_type']      = $type;
			$out['price_op']        = ( -1 === $op ) ? 'decrease' : 'increase';
			$out['price_value']     = $val;
			$out['discount']        = $discount;
			$out['discount_type']   = $d_type;
			$out['discount_value']  = $d_val;
			$out['final']           = $final;
			$out['price_reason']    = isset( $rule['price_reason'] ) ? $rule['price_reason'] : '';
			$out['discount_reason'] = isset( $rule['discount_reason'] ) ? $rule['discount_reason'] : '';
			$out['adjust_label']    = ( 'none' === $type ) ? '' : IPWC_GP_Helper::price_summary( $out );
			$out['discount_label']  = ( 'none' === $d_type ) ? '' : IPWC_GP_Helper::discount_summary( $out );

			return $out;
		}

		/**
		 * محاسبه یک محصول برای یک درگاه با در نظر گرفتن حالت مالیات.
		 * set_price مبلغی است که روی Line Item سبد می‌نشیند.
		 */
		public static function price_for_product( $product, $gateway_id ) {
			if ( ! $product instanceof WC_Product ) {
				return null;
			}
			$catalog = max( 0, (float) $product->get_price() );

			$factor = 1.0;
			$base   = $catalog;
			if ( 'after_tax' === IPWC_GP_Helper::get( 'tax_mode', 'before_tax' ) && wc_tax_enabled() && ! wc_prices_include_tax() && $catalog > 0 ) {
				$incl = (float) wc_get_price_including_tax( $product, array( 'price' => $catalog, 'qty' => 1 ) );
				if ( $incl > 0 ) {
					$factor = $incl / $catalog;
					$base   = $incl;
				}
			}

			$data = self::calculate( $base, self::find_rule( $product->get_id(), $gateway_id ) );

			$data['catalog']       = $catalog;
			$data['tax_factor']    = $factor;
			$data['set_price']     = ( $factor > 0 ) ? round( $data['final'] / $factor, wc_get_price_decimals() ) : $data['final'];
			$data['gateway_id']    = $gateway_id;
			$data['gateway_title'] = IPWC_GP_Helper::gateway_title( $gateway_id );
			$data['product_id']    = $product->get_id();

			return $data;
		}

		/** جدول قیمت درگاه‌هایی که برای این محصول قانون دارند */
		public static function get_table( $product_id, $variation_id = 0 ) {
			$target_id = $variation_id ? absint( $variation_id ) : absint( $product_id );
			$product   = wc_get_product( $target_id );
			if ( ! $product ) {
				return array();
			}

			$is_range = false;
			if ( ! $variation_id && $product->is_type( 'variable' ) ) {
				$is_range = ( (float) $product->get_variation_price( 'max', true ) > (float) $product->get_variation_price( 'min', true ) );
			}

			$rows = array();
			foreach ( IPWC_GP_Helper::active_gateways() as $gid => $gw ) {
				$data = self::price_for_product( $product, $gid );
				if ( ! $data || ! $data['has_rule'] ) {
					continue;
				}
				$data['logo']     = IPWC_GP_Helper::gateway_logo_url( $gid, 'thumbnail' );
				$data['is_range'] = $is_range;
				$rows[ $gid ]     = $data;
			}

			return apply_filters( 'ipwc_price_table', $rows, $target_id, $variation_id );
		}
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 4) IPWC_GP_Cart — اعمال قیمت واقعی روی سبد و تسویه (سمت PHP)
	 * ================================================================== */
	final class IPWC_GP_Cart {

		private static $running    = false;
		private static $base_cache = array();
		private static $line_cache = array();
		private static $chosen     = null;
		private static $modified   = array();

		public static function init() {
			add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_prices' ), 1000, 1 );
			add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fees' ), 20, 1 );
			add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'capture_payment_method' ), 1 );
			add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'reset' ) );
			add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 20, 3 );
		}

		/**
		 * حالت «ردیف جداگانه»: قیمت محصولات دست‌نخورده می‌ماند و تفاوت قیمت درگاه
		 * به صورت Fee ووکامرس (افزایش مثبت / تخفیف منفی) به سبد و سفارش اضافه می‌شود.
		 * وقتی «انتخاب نقدی/اقساطی در صفحه محصول» فعال است، همیشه قیمت خود محصول تغییر می‌کند.
		 */
		public static function fee_mode() {
			return ! self::choice_mode() && 'item' !== IPWC_GP_Helper::get( 'cart_mode', 'fee' );
		}

		/** انتخاب «قیمت نقدی / قیمت اقساطی» در صفحه محصول فعال است؟ */
		public static function choice_mode() {
			return '' !== IPWC_GP_Helper::choice_gateway();
		}

		/** صفحه/درخواست تسویه‌حساب (شامل update_order_review و ثبت سفارش) */
		public static function in_checkout() {
			return function_exists( 'is_checkout' ) && is_checkout();
		}

		/**
		 * درگاهی که قیمت این محصول را تغییر نمی‌دهد (برای پیش‌انتخاب در تسویه
		 * وقتی «نقدی» انتخاب شده). اگر هیچ درگاه فعالی بدون قانونِ قیمت پیدا
		 * نشود، عمداً رشته‌ی خالی برمی‌گردانیم (نه اولین درگاهِ فعال) تا یک
		 * درگاهِ دارای قانون به‌اشتباه به‌عنوان «نقدی» پیش‌انتخاب نشود؛ در آن
		 * حالت، ووکامرس خودش طبق منطق پیش‌فرضش یک درگاه انتخاب می‌کند و مشتری
		 * هم‌چنان می‌تواند دستی درگاه دلخواه را در تسویه‌حساب انتخاب کند.
		 */
		public static function cash_gateway_for( $product ) {
			$inst = IPWC_GP_Helper::choice_gateway();
			foreach ( IPWC_GP_Helper::active_gateways() as $gid => $gw ) {
				if ( $gid === $inst ) {
					continue;
				}
				$d = $product instanceof WC_Product ? IPWC_GP_Engine::price_for_product( $product, $gid ) : null;
				if ( ! $d || ! $d['has_rule'] || abs( $d['final'] - $d['base'] ) < 0.001 ) {
					return $gid;
				}
			}
			return '';
		}

		/**
		 * ذخیره‌ی انتخاب صفحه محصول روی آیتم سبد + پیش‌انتخاب همان درگاه در تسویه‌حساب.
		 * مقدار فقط «cash» یا شناسه‌ی درگاه اقساطی تنظیم‌شده است؛ هر مقدار دیگری «نقدی» حساب می‌شود.
		 */
		public static function add_cart_item_data( $data, $product_id, $variation_id = 0 ) {
			$inst = IPWC_GP_Helper::choice_gateway();
			if ( '' === $inst || ! IPWC_GP_Helper::is_on( 'enabled' ) ) {
				return $data;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- بخشی از فرم افزودن به سبد ووکامرس است.
			$raw = isset( $_REQUEST['ipwc_price_option'] ) ? wc_clean( wp_unslash( $_REQUEST['ipwc_price_option'] ) ) : 'cash';
			$opt = ( $raw === $inst ) ? $inst : 'cash';

			$data['ipwc_option'] = $opt;

			if ( function_exists( 'WC' ) && WC()->session ) {
				$product = wc_get_product( $variation_id ? $variation_id : $product_id );
				$gid     = ( 'cash' === $opt ) ? self::cash_gateway_for( $product ) : $inst;
				if ( '' !== $gid ) {
					WC()->session->set( 'chosen_payment_method', $gid );
					self::$chosen = null;
				}
			}
			return $data;
		}

		public static function reset() {
			self::$base_cache = array();
			self::$line_cache = array();
			self::$chosen     = null;
			self::$modified   = array();
		}

		/** در زمان تغییر درگاه در چک‌اوت، مقدار جدید را ثبت می‌کنیم */
		public static function capture_payment_method( $post_data ) {
			$parsed = array();
			parse_str( (string) $post_data, $parsed );
			if ( ! empty( $parsed['payment_method'] ) && WC()->session ) {
				WC()->session->set( 'chosen_payment_method', wc_clean( $parsed['payment_method'] ) );
			}
			self::$chosen     = null;
			self::$line_cache = array();
		}

		/** درگاه انتخاب‌شده‌ی جاری (بدون فراخوانی is_available برای جلوگیری از recursion) */
		public static function chosen_gateway() {
			if ( null !== self::$chosen ) {
				return self::$chosen;
			}
			$enabled = array_keys( IPWC_GP_Helper::active_gateways() );

			$chosen = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce توسط خود ووکامرس بررسی می‌شود.
			if ( isset( $_POST['payment_method'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$chosen = wc_clean( wp_unslash( $_POST['payment_method'] ) );
			}
			if ( '' === $chosen && function_exists( 'WC' ) && WC()->session ) {
				$chosen = (string) WC()->session->get( 'chosen_payment_method' );
			}
			if ( '' === $chosen || ! in_array( $chosen, $enabled, true ) ) {
				$chosen = $enabled ? reset( $enabled ) : '';
			}

			self::$chosen = apply_filters( 'ipwc_chosen_gateway', $chosen );
			return self::$chosen;
		}

		/**
		 * قیمت پایه‌ی کاتالوگ همیشه از یک آبجکت تازه خوانده می‌شود،
		 * نه از آبجکت داخل سبد که ممکن است قبلاً تغییر کرده باشد.
		 * این کلید جلوگیری از Double Calculation است.
		 */
		private static function catalog_product( $product ) {
			$id = $product->get_id();
			if ( ! isset( self::$base_cache[ $id ] ) ) {
				$fresh                   = wc_get_product( $id );
				self::$base_cache[ $id ] = $fresh ? $fresh : $product;
			}
			return self::$base_cache[ $id ];
		}

		/** محاسبه یک ردیف سبد — قابل فراخوانی مکرر و بدون اثر جانبی */
		public static function line_data( $cart_item_key, $cart_item, $gateway_id = null ) {
			$gateway_id = ( null === $gateway_id ) ? self::chosen_gateway() : $gateway_id;
			if ( '' === $gateway_id ) {
				return null;
			}
			$ck = $cart_item_key . '|' . $gateway_id;
			if ( isset( self::$line_cache[ $ck ] ) ) {
				return self::$line_cache[ $ck ];
			}
			if ( empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				return null;
			}

			$data = IPWC_GP_Engine::price_for_product( self::catalog_product( $cart_item['data'] ), $gateway_id );
			if ( $data ) {
				$data['qty']           = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
				$data['cart_item_key'] = $cart_item_key;
				$data                  = apply_filters( 'ipwc_cart_line_data', $data, $cart_item, $gateway_id );
			}

			self::$line_cache[ $ck ] = $data;
			return $data;
		}

		/** حالت «ردیف جداگانه»: افزودن افزایش/تخفیف درگاه به صورت Fee (در هر محاسبه یک‌بار؛ ووکامرس Fee ها را قبل از هر محاسبه پاک می‌کند) */
		public static function add_fees( $cart ) {
			if ( is_admin() && ! wp_doing_ajax() ) {
				return;
			}
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || ! self::fee_mode() || ! $cart instanceof WC_Cart ) {
				return;
			}
			$gateway_id = self::chosen_gateway();
			if ( '' === $gateway_id ) {
				return;
			}

			$adjust   = 0.0;
			$discount = 0.0;
			$p_reason = '';
			$d_reason = '';
			foreach ( $cart->get_cart() as $key => $item ) {
				$d = self::line_data( $key, $item, $gateway_id );
				if ( ! $d || ! $d['has_rule'] ) {
					continue;
				}
				$qty    = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
				$factor = ( $d['tax_factor'] > 0 ) ? $d['tax_factor'] : 1;
				// در حالت «بعد از مالیات» مبلغ‌ها شامل مالیات‌اند؛ Fee ووکامرس همیشه بدون مالیات ثبت می‌شود
				$adjust   += $d['adjust'] * $qty / $factor;
				$discount += $d['discount'] * $qty / $factor;
				if ( '' === $p_reason && abs( $d['adjust'] ) > 0.001 ) {
					$p_reason = $d['price_reason'];
				}
				if ( '' === $d_reason && $d['discount'] > 0.001 ) {
					$d_reason = $d['discount_reason'];
				}
			}

			$dec      = wc_get_price_decimals();
			$adjust   = round( $adjust, $dec );
			$discount = round( $discount, $dec );
			$title    = IPWC_GP_Helper::gateway_title( $gateway_id );
			$reasons  = IPWC_GP_Helper::is_on( 'show_reasons' );
			// قیمت‌های شامل مالیات: مبلغ Fee خودش شامل مالیات است و نباید دوباره مالیات بگیرد
			$taxable = wc_tax_enabled() && ! wc_prices_include_tax();

			$adj_label = '';
			if ( abs( $adjust ) > 0.001 ) {
				$adj_label = ( $reasons && '' !== $p_reason ) ? $p_reason : ( ( $adjust > 0 ? 'هزینه‌ی خدمات ' : 'کاهش بهای ' ) . $title );
				$cart->add_fee( $adj_label, $adjust, $taxable );
			}
			if ( $discount > 0.001 ) {
				$dis_label = ( $reasons && '' !== $d_reason ) ? $d_reason : 'تخفیف ' . $title;
				if ( $dis_label === $adj_label ) {
					$dis_label = 'تخفیف ' . $title;
				}
				$cart->add_fee( $dis_label, -1 * $discount, $taxable );
			}
		}

		/** حالت «تغییر قیمت محصول»: اعمال قیمت نهایی درگاه روی هر Line Item */
		public static function apply_prices( $cart ) {
			if ( is_admin() && ! wp_doing_ajax() ) {
				return;
			}
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || self::fee_mode() ) {
				return;
			}
			if ( self::$running || ! $cart instanceof WC_Cart ) {
				return;
			}

			self::$running = true;
			$chosen        = self::chosen_gateway();
			// سبد/مینی‌سبد: قیمت هر ردیف طبق انتخاب صفحه محصول — تسویه‌حساب: طبق درگاه انتخاب‌شده
			$per_item = self::choice_mode() && ! self::in_checkout();
			$active   = IPWC_GP_Helper::active_gateways();

			foreach ( $cart->get_cart() as $key => $item ) {
				if ( ! isset( $cart->cart_contents[ $key ]['data'] ) ) {
					continue;
				}
				if ( $per_item ) {
					$opt = isset( $item['ipwc_option'] ) ? (string) $item['ipwc_option'] : 'cash';
					$gid = ( 'cash' !== $opt && isset( $active[ $opt ] ) ) ? $opt : '';
				} else {
					$gid = $chosen;
				}

				$data = ( '' !== $gid ) ? self::line_data( $key, $item, $gid ) : null;
				if ( $data && $data['has_rule'] ) {
					$cart->cart_contents[ $key ]['data']->set_price( $data['set_price'] );
					self::$modified[ $key ] = true;
				} elseif ( ! empty( self::$modified[ $key ] ) ) {
					// اگر همین درخواست قبلاً (مثلاً در زمینه‌ی سبد) قیمت را تغییر داده بود، به قیمت اصلی برگرد
					$cart->cart_contents[ $key ]['data']->set_price( self::catalog_product( $cart->cart_contents[ $key ]['data'] )->get_price() );
					unset( self::$modified[ $key ] );
				}
			}
			self::$running = false;
		}

		/** جمع‌بندی کل سبد برای نمایش و ثبت در سفارش */
		public static function totals() {
			$out = array(
				'gateway_id'      => '',
				'gateway_title'   => '',
				'base'            => 0.0,
				'gateway_price'   => 0.0,
				'adjust'          => 0.0,
				'discount'        => 0.0,
				'final'           => 0.0,
				'has_rule'        => false,
				'price_reason'    => '',
				'discount_reason' => '',
			);
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return $out;
			}
			$gateway_id = self::chosen_gateway();
			if ( '' === $gateway_id ) {
				return $out;
			}
			$out['gateway_id']    = $gateway_id;
			$out['gateway_title'] = IPWC_GP_Helper::gateway_title( $gateway_id );

			foreach ( WC()->cart->get_cart() as $key => $item ) {
				$data = self::line_data( $key, $item, $gateway_id );
				if ( ! $data ) {
					continue;
				}
				$qty                   = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
				$out['base']          += $data['base'] * $qty;
				$out['gateway_price'] += $data['gateway_price'] * $qty;
				$out['adjust']        += $data['adjust'] * $qty;
				$out['discount']      += $data['discount'] * $qty;
				$out['final']         += $data['final'] * $qty;

				if ( $data['has_rule'] ) {
					$out['has_rule'] = true;
					if ( '' === $out['price_reason'] && '' !== $data['price_reason'] ) {
						$out['price_reason'] = $data['price_reason'];
					}
					if ( '' === $out['discount_reason'] && '' !== $data['discount_reason'] ) {
						$out['discount_reason'] = $data['discount_reason'];
					}
				}
			}
			return $out;
		}
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 5) IPWC_GP_Order — Snapshot سفارش (HPOS-Safe) و نمایش در پنل
	 * ================================================================== */
	final class IPWC_GP_Order {

		public static function init() {
			add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save_line_meta' ), 20, 4 );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order_meta' ), 20, 2 );
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );
		}

		public static function save_line_meta( $item, $cart_item_key, $values, $order ) {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) ) {
				return;
			}
			$data = IPWC_GP_Cart::line_data( $cart_item_key, $values );
			if ( ! $data || ! $data['has_rule'] ) {
				return;
			}
			$dec = wc_get_price_decimals();
			$map = array(
				'_ipwc_gateway_id'      => $data['gateway_id'],
				'_ipwc_gateway_title'   => $data['gateway_title'],
				'_ipwc_gp_base_price'      => wc_format_decimal( $data['base'], $dec ),
				'_ipwc_gateway_price'   => wc_format_decimal( $data['gateway_price'], $dec ),
				'_ipwc_gp_adjust_type'     => $data['price_type'],
				'_ipwc_gp_adjust_op'       => $data['price_op'],
				'_ipwc_gp_adjust_value'    => wc_format_decimal( $data['price_value'], 4 ),
				'_ipwc_gp_adjust_amount'   => wc_format_decimal( $data['adjust'], $dec ),
				'_ipwc_gp_discount_type'   => $data['discount_type'],
				'_ipwc_gp_discount_value'  => wc_format_decimal( $data['discount_value'], 4 ),
				'_ipwc_gp_discount_amount' => wc_format_decimal( $data['discount'], $dec ),
				'_ipwc_gp_final_price'     => wc_format_decimal( $data['final'], $dec ),
				'_ipwc_gp_price_reason'    => $data['price_reason'],
				'_ipwc_gp_discount_reason' => $data['discount_reason'],
				'_ipwc_gp_rule_source'     => $data['source'],
				'_ipwc_gp_rule_id'         => (int) $data['rule_id'],
			);
			foreach ( $map as $k => $v ) {
				$item->add_meta_data( $k, $v, true );
			}
		}

		public static function save_order_meta( $order, $data ) {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || ! $order instanceof WC_Order ) {
				return;
			}
			$t = IPWC_GP_Cart::totals();
			if ( empty( $t['gateway_id'] ) || empty( $t['has_rule'] ) ) {
				return;
			}
			$dec = wc_get_price_decimals();
			$order->update_meta_data( '_ipwc_gp_version', IPWC_GP_VERSION );
			$order->update_meta_data( '_ipwc_gateway_id', $t['gateway_id'] );
			$order->update_meta_data( '_ipwc_gateway_title', $t['gateway_title'] );
			$order->update_meta_data( '_ipwc_gp_base_total', wc_format_decimal( $t['base'], $dec ) );
			$order->update_meta_data( '_ipwc_gateway_total', wc_format_decimal( $t['gateway_price'], $dec ) );
			$order->update_meta_data( '_ipwc_gp_adjust_total', wc_format_decimal( $t['adjust'], $dec ) );
			$order->update_meta_data( '_ipwc_gp_discount_total', wc_format_decimal( $t['discount'], $dec ) );
			$order->update_meta_data( '_ipwc_gp_final_total', wc_format_decimal( $t['final'], $dec ) );
			$order->update_meta_data( '_ipwc_gp_price_reason', $t['price_reason'] );
			$order->update_meta_data( '_ipwc_gp_discount_reason', $t['discount_reason'] );
			$order->update_meta_data( '_ipwc_gp_installments', IPWC_GP_Helper::installments( $t['gateway_id'] ) );
		}

		public static function register_metabox() {
			add_meta_box( 'ipwc_gp_order_pricing', 'جزئیات قیمت این سفارش در درگاه', array( __CLASS__, 'render_metabox' ), array( 'shop_order', 'woocommerce_page_wc-orders' ), 'normal', 'default' );
		}

		public static function render_metabox( $post_or_order ) {
			$order = ( $post_or_order instanceof WP_Post ) ? wc_get_order( $post_or_order->ID ) : $post_or_order;
			if ( ! $order instanceof WC_Order ) {
				return;
			}
			$gateway_id = $order->get_meta( '_ipwc_gateway_id' );
			if ( ! $gateway_id ) {
				echo '<p style="color:#64748b">برای این سفارش قیمت‌گذاری اختصاصیِ درگاهی ثبت نشده.</p>';
				return;
			}

			echo '<div style="direction:rtl;text-align:right">';
			echo '<table class="widefat striped" style="margin-bottom:14px"><tbody>';
			printf( '<tr><th style="width:190px">درگاه پرداخت</th><td><strong>%s</strong> <code>%s</code></td></tr>', esc_html( $order->get_meta( '_ipwc_gateway_title' ) ), esc_html( $gateway_id ) );
			$inst = absint( $order->get_meta( '_ipwc_gp_installments' ) );
			if ( $inst >= 2 ) {
				printf( '<tr><th>تعداد اقساط</th><td>%s قسط</td></tr>', esc_html( number_format_i18n( $inst ) ) );
			}
			$rows = array(
				'_ipwc_gp_base_total'     => 'جمع قیمت پایه',
				'_ipwc_gp_adjust_total'   => 'جمع افزایش/کاهش',
				'_ipwc_gateway_total'  => 'جمع قیمت این درگاه',
				'_ipwc_gp_discount_total' => 'جمع تخفیف این درگاه',
				'_ipwc_gp_final_total'    => 'مبلغ نهایی محصولات',
			);
			foreach ( $rows as $key => $label ) {
				printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $label ), wp_kses_post( wc_price( (float) $order->get_meta( $key ) ) ) );
			}
			foreach ( array( '_ipwc_gp_price_reason' => 'دلیل تغییر قیمت', '_ipwc_gp_discount_reason' => 'دلیل تخفیف' ) as $key => $label ) {
				$v = $order->get_meta( $key );
				if ( $v ) {
					printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $v ) );
				}
			}
			echo '</tbody></table>';

			echo '<table class="widefat striped"><thead><tr><th>محصول</th><th>تعداد</th><th>قیمت پایه</th><th>تغییر</th><th>قیمت در این درگاه</th><th>تخفیف</th><th>قیمت نهایی هر واحد</th></tr></thead><tbody>';
			foreach ( $order->get_items() as $item ) {
				if ( ! $item->get_meta( '_ipwc_gateway_id' ) ) {
					continue;
				}
				$snap = array(
					'price_type'     => $item->get_meta( '_ipwc_gp_adjust_type' ),
					'price_op'       => $item->get_meta( '_ipwc_gp_adjust_op' ),
					'price_value'    => (float) $item->get_meta( '_ipwc_gp_adjust_value' ),
					'discount_type'  => $item->get_meta( '_ipwc_gp_discount_type' ),
					'discount_value' => (float) $item->get_meta( '_ipwc_gp_discount_value' ),
				);
				echo '<tr>';
				printf( '<td>%s</td>', esc_html( $item->get_name() ) );
				printf( '<td>%s</td>', esc_html( (string) $item->get_quantity() ) );
				printf( '<td>%s</td>', wp_kses_post( wc_price( (float) $item->get_meta( '_ipwc_gp_base_price' ) ) ) );
				printf( '<td>%s</td>', esc_html( IPWC_GP_Helper::price_summary( $snap ) ) );
				printf( '<td>%s</td>', wp_kses_post( wc_price( (float) $item->get_meta( '_ipwc_gateway_price' ) ) ) );
				printf( '<td>%s<br><small>%s</small></td>', esc_html( IPWC_GP_Helper::discount_summary( $snap ) ), wp_kses_post( wc_price( (float) $item->get_meta( '_ipwc_gp_discount_amount' ) ) ) );
				printf( '<td><strong>%s</strong></td>', wp_kses_post( wc_price( (float) $item->get_meta( '_ipwc_gp_final_price' ) ) ) );
				echo '</tr>';
			}
			echo '</tbody></table>';
			echo '<p style="color:#64748b;margin-top:10px">این اطلاعات، عکس‌لحظه‌ای از زمان ثبت سفارش است؛ تغییر بعدیِ قوانین روی سفارش‌های قبلی اثر نمی‌گذارد.</p>';
			echo '</div>';
		}
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 6) IPWC_GP_Front — صفحه محصول، سبد و تسویه‌حساب
	 * ================================================================== */
	final class IPWC_GP_Front {

		private static $assets_done = false;

		public static function init() {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_assets' ), 20 );
			// انتخاب «قیمت نقدی / قیمت اقساطی»: دسکتاپ داخل باکس خرید بالای دکمه — موبایل جداگانه در صفحه (قبل از کارت‌ها)
			add_action( 'woocommerce_single_variation', array( __CLASS__, 'choice_variable' ), 15 );
			add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'choice_simple' ), 5 );
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'choice_mobile' ), 31 );
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_box' ), ( 'before_cart' === IPWC_GP_Helper::get( 'product_position' ) ) ? 25 : 31 );

			add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'cart_rows' ) );
			add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'checkout_rows' ) );
			add_action( 'woocommerce_after_cart_item_name', array( __CLASS__, 'cart_item_note' ), 10, 2 );

			add_action( 'wp_ajax_ipwc_gp_prices', array( __CLASS__, 'ajax_prices' ) );
			add_action( 'wp_ajax_nopriv_ipwc_gp_prices', array( __CLASS__, 'ajax_prices' ) );

			// انتخاب روش پرداخت در سبد خرید: جای اصلی داخل جعبه جمع کل؛ اگر قالب این هوک را نداشت، انتهای سبد
			add_action( 'woocommerce_before_cart_totals', array( __CLASS__, 'cart_selector_primary' ) );
			add_action( 'woocommerce_after_cart', array( __CLASS__, 'cart_selector_fallback' ) );
			add_action( 'wc_ajax_ipwc_gp_set_gateway', array( __CLASS__, 'ajax_set_gateway' ) );
			add_action( 'wc_ajax_ipwc_gp_cart_box', array( __CLASS__, 'ajax_cart_box' ) );

			add_shortcode( 'ipwc_gateway_prices', array( __CLASS__, 'shortcode' ) );
			add_shortcode( 'ipwc_gp_cart_gateways', array( __CLASS__, 'cart_shortcode' ) );
		}

		/** فقط در صفحات محصول، سبد و تسویه بارگذاری می‌شود */
		public static function maybe_assets() {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! function_exists( 'is_product' ) ) {
				return;
			}
			if ( is_product() || is_cart() || is_checkout() ) {
				self::assets();
			}
		}

		public static function assets() {
			if ( self::$assets_done ) {
				return;
			}
			self::$assets_done = true;

			wp_register_style( 'hgp-front', false, array(), IPWC_GP_VERSION );
			wp_enqueue_style( 'hgp-front' );
			wp_add_inline_style( 'hgp-front', self::css() );

			wp_register_script( 'hgp-front', false, array( 'jquery' ), IPWC_GP_VERSION, true );
			wp_enqueue_script( 'hgp-front' );
			$conf = array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'ipwc_gp_front' ),
				'reload'    => ( is_checkout() && IPWC_GP_Helper::is_on( 'apply_pricing' ) ) ? 1 : 0,
				'setGw'     => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'ipwc_gp_set_gateway' ) : '',
				'cartBox'   => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'ipwc_gp_cart_box' ) : '',
				'cartNonce' => wp_create_nonce( 'ipwc_gp_cart' ),
			);
			wp_add_inline_script( 'hgp-front', 'var IPWC_GP_FRONT = ' . wp_json_encode( $conf ) . ';', 'before' );
			wp_add_inline_script( 'hgp-front', self::js() );
		}

		private static function css() {
			$primary = sanitize_hex_color( IPWC_GP_Helper::get( 'primary_color' ) );
			$disc    = sanitize_hex_color( IPWC_GP_Helper::get( 'discount_color' ) );
			$vars    = ':root{--hgp-primary:' . ( $primary ? $primary : '#2563eb' ) . ';--hgp-discount:' . ( $disc ? $disc : '#16a34a' ) . ';}';

			$css = <<<'CSS'
.hgp-wrap{direction:rtl;text-align:right;margin:14px 0;width:100%;clear:both}
.hgp-wrap.hgp-empty{display:none}
.hgp-list{display:flex;flex-direction:column;gap:10px}
.hgp-card{display:flex;align-items:center;gap:10px;width:100%;box-sizing:border-box;margin:0;padding:16px;
 border:1px solid #ebecf2;border-radius:16px;background:#fff;color:#1a1c23}
.hgp-card-img{width:40px;height:40px;object-fit:contain;border-radius:12px;flex:0 0 auto;margin:0!important;padding:0;border:0}
.hgp-card-body{flex:1 1 auto;min-width:0}
.hgp-card-title{margin:0 0 2px;font-size:14px;font-weight:700;line-height:1.8;color:#1a1c23}
.hgp-card-title .woocommerce-Price-amount,.hgp-card-title bdi{color:inherit;font-weight:inherit;font-size:inherit}
.hgp-card-title del{margin-inline-end:4px;font-size:12px;font-weight:400;color:#9ca3af}
.hgp-card-desc{margin:0;font-size:12px;font-weight:300;line-height:1.8;letter-spacing:-.2px;color:#1a1c23}
.hgp-card .hgp-from{margin-inline-end:2px;font-size:12px;font-weight:400;color:#6b7280}
.hgp-logo{width:32px;height:32px;object-fit:contain;border-radius:7px;flex:0 0 auto;margin:0!important}
.hgp-name{flex:1 1 auto;min-width:0;font-weight:600;color:#1f2937;font-size:14px}
.hgp-inst{display:block;margin-top:2px;font-size:12px;font-weight:400;color:#6b7280;line-height:1.7}
.hgp-inst .woocommerce-Price-amount{font-weight:600;color:#374151}
.hgp-cart-gw{direction:rtl;text-align:right;border:1px solid #e5e7eb;border-radius:12px;background:#fff;margin:0 0 16px;overflow:hidden}
.hgp-cart-gw-h{padding:11px 14px;border-bottom:1px solid #f1f5f9;font-weight:700;font-size:14px;color:#1f2937}
.hgp-cart-gw-h small{display:block;margin-top:2px;font-size:12px;font-weight:400;color:#6b7280}
.hgp-cart-gw .hgp-cgw-item{display:flex;align-items:center;gap:10px;margin:0;padding:11px 14px;border-bottom:1px solid #f1f5f9;cursor:pointer;font-weight:400}
.hgp-cart-gw .hgp-cgw-item:last-child{border-bottom:0}
.hgp-cart-gw .hgp-cgw-item input{flex:0 0 auto;margin:0;width:16px;height:16px;accent-color:var(--hgp-primary);opacity:1;position:static;appearance:auto;-webkit-appearance:radio}
.hgp-cart-gw .hgp-cgw-item.is-active{background:#f8fafc;box-shadow:inset -3px 0 0 var(--hgp-primary)}
.hgp-cart-gw.is-loading{opacity:.55;pointer-events:none}
.hgp-price{flex:0 0 auto;text-align:left;white-space:nowrap;font-weight:800;color:var(--hgp-primary);font-size:15px;line-height:1.4}
.hgp-price del{display:block;font-size:12px;font-weight:400;color:#9ca3af;opacity:1}
.hgp-price.has-discount{color:var(--hgp-discount)}
.hgp-from{font-size:11px;font-weight:400;color:#9ca3af;margin-inline-end:4px}
.hgp-wrap.is-loading .hgp-list{opacity:.4}
.hgp-note{display:block;font-size:12px;color:#64748b;margin-top:3px}
.hgp-choice{direction:rtl;text-align:right;display:flex;flex-direction:column;gap:6px;width:100%;flex:0 0 100%;box-sizing:border-box;margin:12px 0}
.hgp-choice.hgp-empty{display:none!important}
.hgp-choice-opt{display:flex;align-items:center;gap:8px;margin:0;padding:8px 12px;border:1px solid transparent;border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;line-height:1.7;color:inherit;transition:border-color .15s}
.hgp-choice-opt.is-active{border-color:var(--hgp-primary)}
.hgp-choice-opt input{flex:0 0 auto;margin:0}
.hgp-choice-label{flex:1 1 auto;min-width:0}
.hgp-choice-amount{flex:0 0 auto;white-space:nowrap;font-weight:800}
.hgp-choice-amount .woocommerce-Price-amount,.hgp-choice-amount bdi{color:inherit;font-weight:inherit;font-size:inherit}
form.cart > .hgp-choice{order:-1}
form.cart:has(> .hgp-choice){flex-wrap:wrap}
.hgp-choice--mobile{display:none}
@media (min-width:768px){
 .single_variation_wrap:has(.hgp-choice--desktop:not(.hgp-empty)) .woocommerce-variation-price,
 .summary:has(form.cart > .hgp-choice--desktop:not(.hgp-empty)) p.price,
 .back_holder:has(.hgp-choice--desktop:not(.hgp-empty)) .price{display:none!important}
}
@media (max-width:767px){
 .hgp-choice--desktop{display:none!important}
 .hgp-choice--mobile{display:flex;padding:10px;border:1px solid #ebecf2;border-radius:16px;background:#fff;color:#1a1c23}
}
tr.hgp-total-row .hgp-reason-inline{display:block;font-size:11px;color:#94a3b8;font-weight:400}
CSS;
			return $vars . $css . wp_strip_all_tags( (string) IPWC_GP_Helper::get( 'custom_css', '' ) );
		}

		private static function js() {
			return <<<'JS'
(function($){
	// کارت‌های قیمت درگاه با تغییر Variation از سرور دوباره ساخته می‌شوند
	var cache = {};

	/* ---------- انتخاب «قیمت نقدی / قیمت اقساطی» ---------- */
	function choiceProduct(){ var $c = $('.hgp-choice').first(); return $c.length ? String($c.data('product')) : ''; }
	function currentChoice(){ var $r = $('.hgp-choice input[type="radio"]:checked').first(); return $r.length ? $r.val() : 'cash'; }
	function applyChoice(val){
		$('.hgp-choice input[type="radio"]').each(function(){ this.checked = (this.value === val); });
		$('.hgp-choice-opt').each(function(){ $(this).toggleClass('is-active', $(this).find('input').prop('checked')); });
		$('.hgp-choice-field').val(val);
	}
	$(document).on('change', '.hgp-choice input[type="radio"]', function(){ applyChoice(this.value); });
	// اگر قالب هوک داخل فرم را نداشت، فیلد مخفی را خودمان به فرم افزودن به سبد اضافه می‌کنیم
	$(function(){
		if (!$('.hgp-choice').length) { return; }
		var $f = $('form.variations_form, form.cart').first();
		if ($f.length && !$f.find('.hgp-choice-field').length) {
			$('<input type="hidden" name="ipwc_price_option" class="hgp-choice-field"/>').val(currentChoice()).appendTo($f);
		}
	});
	// افزودن به سبد با AJAX قالب: انتخاب را به همان درخواست (فقط برای همین محصول) اضافه کن
	function param(data, name){ var m = new RegExp('(?:^|&)' + name + '=([^&]*)').exec(data); return m ? decodeURIComponent(m[1].replace(/\+/g, ' ')) : null; }
	$.ajaxPrefilter(function(o){
		var pid = choiceProduct();
		if (!pid || !o.data) { return; }
		if (typeof o.data === 'string') {
			if (o.data.indexOf('ipwc_price_option=') > -1 || param(o.data, 'action') === 'ipwc_gp_prices') { return; }
			var p = param(o.data, 'add-to-cart') || param(o.data, 'product_id');
			if (p === pid) { o.data += '&ipwc_price_option=' + encodeURIComponent(currentChoice()); }
		} else if (window.FormData && o.data instanceof FormData && !o.data.has('ipwc_price_option')) {
			var q = o.data.get('add-to-cart') || o.data.get('product_id');
			if (String(q) === pid) { o.data.append('ipwc_price_option', currentChoice()); }
		}
	});
	function updateChoice(c){
		var $c = $('.hgp-choice');
		if (!$c.length || !c) { return; }
		if (!c.available) { $c.addClass('hgp-empty'); applyChoice('cash'); return; }
		$c.removeClass('hgp-empty');
		$c.find('[data-amount="inst"]').html(c.inst);
		$c.find('[data-amount="base"]').html(c.base);
	}

	/* ---------- به‌روزرسانی کارت‌ها و گزینه‌ها با تغییر مدل (Variation) ---------- */
	function render($w, html){
		$w.find('.hgp-list').html(html);
		$w.toggleClass('hgp-empty', $.trim(html) === '');
	}
	function applyData(d){
		var $w = $('.hgp-wrap[data-variable="1"]').first();
		if ($w.length && typeof d.html === 'string') { render($w, d.html); }
		if (d.choice) { updateChoice(d.choice); }
	}
	function load(variationId){
		var $w = $('.hgp-wrap[data-variable="1"]').first(), $c = $('.hgp-choice[data-variable="1"]').first();
		if (!$w.length && !$c.length) { return; }
		var pid = ($w.length ? $w : $c).data('product'), key = pid + ':' + variationId;
		if (cache.hasOwnProperty(key)) { applyData(cache[key]); return; }
		$w.addClass('is-loading');
		$.post(IPWC_GP_FRONT.ajax, {
			action: 'ipwc_gp_prices', nonce: IPWC_GP_FRONT.nonce,
			product_id: pid, variation_id: variationId
		}).done(function(res){
			if (res && res.success && res.data) {
				cache[key] = res.data;
				applyData(res.data);
			}
		}).always(function(){ $w.removeClass('is-loading'); });
	}
	$(document).on('found_variation', 'form.variations_form', function(e, v){
		if (v && v.variation_id) { load(parseInt(v.variation_id, 10)); }
	});
	$(document).on('reset_data', 'form.variations_form', function(){ load(0); });

	// نکته‌ی مهم: عمداً هیچ باند دستی روی change=«input[name="payment_method"]» برای
	// trigger('update_checkout') گذاشته نشده است. خودِ هسته‌ی ووکامرس
	// (assets/js/frontend/checkout.js) از قبل این کار را روی همین رویداد انجام
	// می‌دهد؛ اضافه‌کردن یک باند تکراری باعث دو بار (و گاهی هم‌پوشان) اجرا شدن
	// AJAX «update_checkout» به ازای هر کلیک می‌شود که مسابقه‌ی دو درخواست، لودر
	// همیشه‌چرخان و قفل‌شدنِ رادیوباتن‌های روش پرداخت (به‌خاطر blockUI که هرگز
	// به‌درستی باز نمی‌شود) را رقم می‌زند. اگر در آینده روی یک قالب/سناریوی خاص
	// (مثلاً بلوک‌های چک‌اوت ووکامرس) نیاز به این رفتار بود، باید طوری اضافه شود
	// که دستِ‌کم با یک debounce کوتاه (مثلاً ۳۰۰ میلی‌ثانیه) و فقط در نبودِ
	// باندِ بومیِ ووکامرس اجرا شود.

	// انتخاب روش پرداخت در سبد خرید: ثبت در سشن ووکامرس و بارگذاری مجدد سبد با قیمت همان درگاه
	$(document).on('change', '.hgp-cart-gw input[name="ipwc_gp_cart_gateway"]', function(){
		var $box = $(this).closest('.hgp-cart-gw');
		$box.find('.hgp-cgw-item').removeClass('is-active');
		$(this).closest('.hgp-cgw-item').addClass('is-active');
		$box.addClass('is-loading');
		$.post(IPWC_GP_FRONT.setGw, { nonce: IPWC_GP_FRONT.cartNonce, gateway: this.value }).done(function(r){
			if (r && r.success) { window.location.reload(); } else { $box.removeClass('is-loading'); }
		}).fail(function(){ $box.removeClass('is-loading'); });
	});

	// اگر قالب هوک جعبه‌ی جمع کل را ندارد، جعبه را به بالای جمع کل منتقل کن
	function placeCartBox(){
		var $b = $('.hgp-cart-gw[data-fallback="1"]'), $t = $('.cart_totals').first();
		if ($b.length && $t.length && !$.contains($t[0], $b[0])) { $b.prependTo($t); }
	}
	$(placeCartBox);
	// بعد از به‌روزرسانی AJAX سبد (تغییر تعداد/حمل‌ونقل) جعبه را با مبالغ جدید دوباره بساز
	$(document.body).on('updated_cart_totals updated_wc_div', function(){
		var $cur = $('.hgp-cart-gw');
		if (!IPWC_GP_FRONT.cartBox || ($cur.length && $cur.attr('data-fallback') !== '1')) { return; }
		$.post(IPWC_GP_FRONT.cartBox, { nonce: IPWC_GP_FRONT.cartNonce }).done(function(r){
			if (!r || !r.success) { return; }
			$('.hgp-cart-gw').remove();
			if (r.data.html) {
				var $n = $(r.data.html).attr('data-fallback', '1'), $t = $('.cart_totals').first();
				if ($t.length) { $n.prependTo($t); } else { $n.insertAfter('.woocommerce-cart-form'); }
			}
		});
	});
})(jQuery);
JS;
		}

		/* ---------- انتخاب «قیمت نقدی / قیمت اقساطی» در صفحه محصول ---------- */

		/** مبالغ گزینه‌ها برای یک محصول یا مدل (رندر اولیه + به‌روزرسانی AJAX بعد از تغییر مدل) */
		public static function choice_data( $product ) {
			$gid = IPWC_GP_Helper::choice_gateway();
			if ( '' === $gid || ! $product instanceof WC_Product ) {
				return null;
			}
			$d     = IPWC_GP_Engine::price_for_product( $product, $gid );
			$ok    = $d && $d['has_rule'] && $d['final'] > 0;
			$range = $product->is_type( 'variable' ) && ( (float) $product->get_variation_price( 'max', true ) > (float) $product->get_variation_price( 'min', true ) );
			$from  = $range ? esc_html( 'از' ) . ' ' : '';
			return array(
				'available' => $ok,
				'inst'      => $ok ? $from . wp_kses_post( wc_price( $d['final'] ) ) : '',
				'base'      => $d ? $from . wp_kses_post( wc_price( $d['base'] ) ) : '',
			);
		}

		/**
		 * دو گزینه با مبلغ: «قیمت نقدی» (پیش‌فرض) و «قیمت اقساطی». در دسکتاپ قیمت خود محصول در باکس خرید با CSS پنهان می‌شود.
		 * نسخه‌ی دسکتاپ داخل فرم افزودن به سبد است و مقدار را در فیلد مخفی ipwc_price_option می‌فرستد؛
		 * نسخه‌ی موبایل بیرون فرم است و با JS با همان فیلد هماهنگ می‌شود.
		 */
		private static function choice_html( $product, $variant ) {
			if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
				return '';
			}
			$c = self::choice_data( $product );
			if ( ! $c || ( ! $c['available'] && ! $product->is_type( 'variable' ) ) ) {
				return '';
			}
			$gid    = IPWC_GP_Helper::choice_gateway();
			$mobile = ( 'mobile' === $variant );
			$name   = 'ipwc_choice_ui_' . $variant;
			$cash_l = trim( (string) IPWC_GP_Helper::get( 'price_cash_label', '' ) );
			$inst_l = trim( (string) IPWC_GP_Helper::get( 'price_box_label', '' ) );
			$cash_l = '' !== $cash_l ? $cash_l : 'پرداخت نقدی';
			$inst_l = '' !== $inst_l ? $inst_l : 'پرداخت اقساطی';

			$html  = '<div class="hgp-choice hgp-choice--' . esc_attr( $variant ) . ( $c['available'] ? '' : ' hgp-empty' ) . '" data-product="' . esc_attr( $product->get_id() ) . '" data-variable="' . ( $product->is_type( 'variable' ) ? '1' : '0' ) . '" role="radiogroup">';
			$html .= '<label class="hgp-choice-opt is-active"><input type="radio" name="' . esc_attr( $name ) . '" value="cash" checked="checked" />';
			$html .= '<span class="hgp-choice-label">' . esc_html( $cash_l ) . '</span>';
			$html .= '<span class="hgp-choice-amount" data-amount="base">' . $c['base'] . '</span>';
			$html .= '</label>';
			$html .= '<label class="hgp-choice-opt"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $gid ) . '" />';
			$html .= '<span class="hgp-choice-label">' . esc_html( $inst_l ) . '</span>';
			$html .= '<span class="hgp-choice-amount" data-amount="inst">' . $c['inst'] . '</span>';
			$html .= '</label>';
			if ( ! $mobile ) {
				$html .= '<input type="hidden" name="ipwc_price_option" class="hgp-choice-field" value="cash" />';
			}
			return $html . '</div>';
		}

		private static function current_product() {
			global $product;
			return ( $product instanceof WC_Product ) ? $product : null;
		}

		/** محصول متغیر: بین قیمت مدل و دکمه‌ی افزودن به سبد (داخل فرم) */
		public static function choice_variable() {
			$p = self::current_product();
			if ( $p && $p->is_type( 'variable' ) ) {
				echo self::choice_html( $p, 'desktop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- اجزا اسکیپ شده‌اند.
			}
		}

		/** محصول ساده: ابتدای فرم افزودن به سبد، بالای تعداد و دکمه */
		public static function choice_simple() {
			$p = self::current_product();
			if ( $p && $p->is_type( 'simple' ) ) {
				echo self::choice_html( $p, 'desktop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		/** موبایل: بلوک جداگانه در صفحه (باکس خرید در موبایل نوار پایین صفحه است) */
		public static function choice_mobile() {
			$p = self::current_product();
			if ( $p ) {
				echo self::choice_html( $p, 'mobile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		public static function product_box() {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'show_on_product' ) ) {
				return;
			}
			global $product;
			if ( $product instanceof WC_Product ) {
				echo self::render_wrap( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی داخل render_wrap اسکیپ شده است.
			}
		}

		public static function shortcode( $atts ) {
			$atts = shortcode_atts( array( 'product_id' => 0 ), $atts, 'ipwc_gateway_prices' );
			$pid  = absint( $atts['product_id'] );
			if ( $pid ) {
				$product = wc_get_product( $pid );
			} else {
				global $product;
			}
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! $product instanceof WC_Product ) {
				return '';
			}
			self::assets();
			return self::render_wrap( $product );
		}

		public static function render_wrap( $product ) {
			$rows        = IPWC_GP_Engine::get_table( $product->get_id(), 0 );
			$is_variable = $product->is_type( 'variable' );
			if ( empty( $rows ) && ! $is_variable ) {
				return '';
			}
			return '<div class="hgp-wrap' . ( empty( $rows ) ? ' hgp-empty' : '' ) . '" data-product="' . esc_attr( $product->get_id() ) . '" data-variable="' . ( $is_variable ? '1' : '0' ) . '">'
				. '<div class="hgp-list">' . self::render_rows( $rows ) . '</div>'
				. '</div>';
		}

		/** مبلغ به صورت متن ساده (برای جایگذاری در توضیح کارت) */
		private static function plain_price( $amount ) {
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		private static function fa_digits( $s ) {
			return str_replace( array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), (string) $s );
		}

		/**
		 * یک کارت برای هر درگاه دارای قانون (مثل ویجت اقساطیِ درگاه‌های پرداخت):
		 * لوگو | «هر قسط: {مبلغ}» یا «قیمت این محصول با: {مبلغ}» + توضیح کوتاه.
		 * عمداً اسم خودِ درگاه در متن نمایش داده نمی‌شود؛ فقط لوگو (در صورت
		 * روشن بودن «نمایش لوگوی درگاه») تفاوت کارت‌ها را نشان می‌دهد.
		 */
		public static function render_rows( $rows ) {
			$show_logo = IPWC_GP_Helper::is_on( 'show_logo' );
			$show_old  = IPWC_GP_Helper::is_on( 'show_old_price' );
			$show_each = IPWC_GP_Helper::is_on( 'show_installment_amount' );
			$dec       = wc_get_price_decimals();
			ob_start();
			foreach ( $rows as $gid => $r ) {
				$n     = IPWC_GP_Helper::is_on( 'show_installments' ) ? IPWC_GP_Helper::installments( $gid ) : 0;
				$range = ! empty( $r['is_range'] );
				$name  = $r['gateway_title'];
				$from  = $range ? '<span class="hgp-from">از</span> ' : '';
				$each  = $n ? round( $r['final'] / $n, $dec ) : 0;

				if ( $n && $show_each ) {
					$title = esc_html( 'هر قسط:' ) . ' ' . $from . wp_kses_post( wc_price( $each ) );
				} elseif ( $n ) {
					$title = esc_html( 'پرداخت اقساطی:' ) . ' ' . $from . wp_kses_post( wc_price( $r['final'] ) );
				} else {
					$old   = ( $show_old && $r['discount'] > 0.001 ) ? '<del>' . wp_kses_post( wc_price( $r['gateway_price'] ) ) . '</del>' : '';
					$title = esc_html( 'قیمت این محصول با:' ) . ' ' . $from . $old . wp_kses_post( wc_price( $r['final'] ) );
				}

				// توضیح: متن دلخواه درگاه با جایگزین {count} {each} {total}؛ پیش‌فرض برای اقساطی «در ۴ قسط ماهانه»
				$cfg  = IPWC_GP_Helper::gateway_config( $gid );
				$desc = trim( (string) $cfg['description'] );
				if ( '' === $desc && $n ) {
					$desc = 'در {count} قسط ماهانه';
				}
				$desc = str_replace(
					array( '{count}', '{each}', '{total}' ),
					array( self::fa_digits( $n ), $n ? self::plain_price( $each ) : '', self::plain_price( $r['final'] ) ),
					$desc
				);

				echo '<div class="hgp-card" data-gateway="' . esc_attr( $gid ) . '">';
				if ( $show_logo && ! empty( $r['logo'] ) ) {
					echo '<img class="hgp-card-img" src="' . esc_url( $r['logo'] ) . '" alt="' . esc_attr( $name ) . '" width="40" height="40" loading="lazy" />';
				}
				echo '<div class="hgp-card-body"><div class="hgp-card-title">' . $title . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- اجزای $title جداگانه اسکیپ شده‌اند.
				if ( '' !== $desc ) {
					echo '<div class="hgp-card-desc">' . esc_html( $desc ) . '</div>';
				}
				echo '</div></div>';
			}
			return ob_get_clean();
		}

		/** AJAX عمومی و فقط-خواندنی برای تغییر Variation */
		public static function ajax_prices() {
			// داده‌ی این اندپوینت عمومی و فقط-خواندنی است؛ nonce بررسی می‌شود ولی به دلیل
			// سازگاری با کش کامل صفحه (nonce منقضی) باعث رد درخواست نمی‌شود.
			check_ajax_referer( 'ipwc_gp_front', 'nonce', false );
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) ) {
				wp_send_json_error();
			}
			$product_id   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
			if ( ! $product_id || ! wc_get_product( $product_id ) ) {
				wp_send_json_error();
			}
			if ( $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation || (int) $variation->get_parent_id() !== $product_id ) {
					$variation_id = 0;
				}
			}
			wp_send_json_success(
				array(
					'html'   => self::render_rows( IPWC_GP_Engine::get_table( $product_id, $variation_id ) ),
					'choice' => self::choice_data( wc_get_product( $variation_id ? $variation_id : $product_id ) ),
				)
			);
		}

		/* ---------- انتخاب روش پرداخت در سبد خرید ---------- */

		private static $cart_box_done = false;

		public static function cart_selector_primary() {
			if ( self::$cart_box_done ) {
				return;
			}
			$html = self::cart_box_html( false );
			if ( '' !== $html ) {
				self::$cart_box_done = true;
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- داخل cart_box_html اسکیپ شده است.
			}
		}

		public static function cart_selector_fallback() {
			if ( self::$cart_box_done ) {
				return;
			}
			$html = self::cart_box_html( true );
			if ( '' !== $html ) {
				self::$cart_box_done = true;
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		/** [ipwc_gp_cart_gateways] — برای قالب‌هایی که می‌خواهید جعبه را جای دیگری بگذارید */
		public static function cart_shortcode() {
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return '';
			}
			self::assets();
			self::$cart_box_done = true;
			return self::cart_box_html( false );
		}

		/** درگاه‌هایی که مشتری واقعاً می‌تواند با آن‌ها این سبد را پرداخت کند */
		private static function cart_gateways() {
			$active = IPWC_GP_Helper::active_gateways();
			$avail  = WC()->payment_gateways() ? (array) WC()->payment_gateways()->get_available_payment_gateways() : array();
			$out    = array();
			foreach ( $avail as $gid => $gw ) {
				if ( isset( $active[ $gid ] ) ) {
					$out[ $gid ] = $gw;
				}
			}
			return $out ? $out : $active;
		}

		/**
		 * جعبه‌ی «روش پرداخت» در سبد: هر درگاه با جمع کالاهای سبد با قیمت همان درگاه.
		 * مبالغ فقط برای نمایش است؛ قیمت واقعی همیشه در woocommerce_before_calculate_totals اعمال می‌شود.
		 */
		public static function cart_box_html( $fallback = false ) {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || ! IPWC_GP_Helper::is_on( 'show_cart_selector' ) || IPWC_GP_Cart::choice_mode() ) {
				return '';
			}
			if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
				return '';
			}
			$gateways = self::cart_gateways();
			if ( count( $gateways ) < 2 ) {
				return '';
			}

			$rows     = array();
			$any_rule = false;
			foreach ( $gateways as $gid => $gw ) {
				$total  = 0.0;
				$before = 0.0;
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					$d = IPWC_GP_Cart::line_data( $key, $item, $gid );
					if ( ! $d ) {
						continue;
					}
					$qty     = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
					$total  += $d['final'] * $qty;
					$before += $d['gateway_price'] * $qty;
					if ( $d['has_rule'] ) {
						$any_rule = true;
					}
				}
				$rows[ $gid ] = array( 'total' => $total, 'before' => $before );
			}
			if ( ! $any_rule ) {
				return '';
			}

			$chosen    = IPWC_GP_Cart::chosen_gateway();
			$show_logo = IPWC_GP_Helper::is_on( 'show_logo' );
			$show_old  = IPWC_GP_Helper::is_on( 'show_old_price' );
			ob_start();
			?>
			<div class="hgp-cart-gw"<?php echo $fallback ? ' data-fallback="1"' : ''; ?>>
				<div class="hgp-cart-gw-h">روش پرداخت<small>مبلغ سبد بر اساس روش پرداختی که انتخاب می‌کنید محاسبه می‌شود.</small></div>
				<?php foreach ( $rows as $gid => $r ) : ?>
					<?php
					$is_active = ( $gid === $chosen );
					$logo      = $show_logo ? IPWC_GP_Helper::gateway_logo_url( $gid, 'thumbnail' ) : '';
					$has_dis   = ( $r['before'] - $r['total'] > 0.001 );
					?>
					<label class="hgp-cgw-item<?php echo $is_active ? ' is-active' : ''; ?>">
						<input type="radio" name="ipwc_gp_cart_gateway" value="<?php echo esc_attr( $gid ); ?>" <?php checked( $is_active ); ?> />
						<?php if ( $logo ) : ?>
							<img class="hgp-logo" src="<?php echo esc_url( $logo ); ?>" alt="" loading="lazy" />
						<?php endif; ?>
						<span class="hgp-name"><?php echo esc_html( IPWC_GP_Helper::gateway_title( $gid ) ) . IPWC_GP_Helper::installment_html( $gid, $r['total'] ); // phpcs:ignore ?></span>
						<span class="hgp-price<?php echo ( $show_old && $has_dis ) ? ' has-discount' : ''; ?>">
							<?php if ( $show_old && $has_dis ) : ?>
								<del><?php echo wp_kses_post( wc_price( $r['before'] ) ); ?></del>
							<?php endif; ?>
							<?php echo wp_kses_post( wc_price( $r['total'] ) ); ?>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php
			return ob_get_clean();
		}

		/** ثبت روش پرداخت انتخاب‌شده در سبد (فقط پیش‌انتخاب؛ مبلغ واقعی در تسویه دوباره محاسبه می‌شود) */
		public static function ajax_set_gateway() {
			if ( ! check_ajax_referer( 'ipwc_gp_cart', 'nonce', false ) ) {
				wp_send_json_error( null, 403 );
			}
			$gid    = isset( $_POST['gateway'] ) ? wc_clean( wp_unslash( $_POST['gateway'] ) ) : '';
			$active = IPWC_GP_Helper::active_gateways();
			if ( '' === $gid || ! isset( $active[ $gid ] ) || ! WC()->session ) {
				wp_send_json_error( null, 400 );
			}
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->session->set( 'chosen_payment_method', $gid );
			wp_send_json_success();
		}

		/** بازسازی جعبه بعد از به‌روزرسانی AJAX سبد (فقط-خواندنی) */
		public static function ajax_cart_box() {
			if ( ! check_ajax_referer( 'ipwc_gp_cart', 'nonce', false ) ) {
				wp_send_json_error( null, 403 );
			}
			wp_send_json_success( array( 'html' => self::cart_box_html( true ) ) );
		}

		public static function cart_item_note( $cart_item, $cart_item_key ) {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || ! IPWC_GP_Helper::is_on( 'show_on_cart' ) || IPWC_GP_Cart::fee_mode() || IPWC_GP_Cart::choice_mode() ) {
				return;
			}
			$data = IPWC_GP_Cart::line_data( $cart_item_key, $cart_item );
			if ( $data && $data['has_rule'] ) {
				echo '<small class="hgp-note">' . esc_html( 'قیمت بر اساس ' . $data['gateway_title'] ) . '</small>';
			}
		}

		public static function cart_rows() {
			if ( IPWC_GP_Helper::is_on( 'show_on_cart' ) ) {
				self::breakdown_rows();
			}
		}

		public static function checkout_rows() {
			if ( IPWC_GP_Helper::is_on( 'show_on_checkout' ) ) {
				self::breakdown_rows();
			}
		}

		/** ریز محاسبه در جدول جمع کل سبد/تسویه (فقط حالت «تغییر قیمت محصول»؛ در حالت Fee خود ووکامرس ردیف را نشان می‌دهد) */
		private static function breakdown_rows() {
			if ( ! IPWC_GP_Helper::is_on( 'enabled' ) || ! IPWC_GP_Helper::is_on( 'apply_pricing' ) || ! IPWC_GP_Helper::is_on( 'show_breakdown' ) || IPWC_GP_Cart::fee_mode() ) {
				return;
			}
			// در سبد، قیمت هر ردیف طبق انتخاب صفحه محصول است و درگاهی انتخاب نشده؛ ریز محاسبه فقط در تسویه‌حساب
			if ( IPWC_GP_Cart::choice_mode() && ! IPWC_GP_Cart::in_checkout() ) {
				return;
			}
			$t = IPWC_GP_Cart::totals();
			if ( empty( $t['has_rule'] ) ) {
				return;
			}
			$reasons = IPWC_GP_Helper::is_on( 'show_reasons' );

			if ( abs( $t['adjust'] ) > 0.001 || $t['discount'] > 0.001 ) {
				echo '<tr class="hgp-total-row"><th>قیمت پایه‌ی محصولات</th><td>' . wp_kses_post( wc_price( $t['base'] ) ) . '</td></tr>';
			}
			if ( abs( $t['adjust'] ) > 0.001 ) {
				echo '<tr class="hgp-total-row"><th>' . esc_html( ( $t['adjust'] > 0 ? 'هزینه‌ی خدمات ' : 'کاهش بهای ' ) . $t['gateway_title'] );
				if ( $reasons && '' !== $t['price_reason'] ) {
					echo '<span class="hgp-reason-inline">' . esc_html( $t['price_reason'] ) . '</span>';
				}
				echo '</th><td>' . esc_html( ( $t['adjust'] > 0 ? '+' : '−' ) . wp_strip_all_tags( wc_price( abs( $t['adjust'] ) ) ) ) . '</td></tr>';
			}
			if ( $t['discount'] > 0.001 ) {
				echo '<tr class="hgp-total-row"><th>' . esc_html( 'تخفیف ' . $t['gateway_title'] );
				if ( $reasons && '' !== $t['discount_reason'] ) {
					echo '<span class="hgp-reason-inline">' . esc_html( $t['discount_reason'] ) . '</span>';
				}
				echo '</th><td>' . esc_html( '−' . wp_strip_all_tags( wc_price( $t['discount'] ) ) ) . '</td></tr>';
			}
		}
	}

	// [Ali Varshochi] IPWC Gateway Pricing Engine — © Ali Varshochi
	/* =====================================================================
	 * 8) Bootstrap
	 * ================================================================== */
	final class IPWC_GP_Bootstrap {

		private static $booted = false;

		public static function init() {
			if ( self::$booted ) {
				return;
			}
			self::$booted = true;

			if ( ! class_exists( 'WooCommerce' ) ) {
				add_action(
					'admin_notices',
					function () {
						echo '<div class="notice notice-error"><p><b>پرداخت اقساطی:</b> این افزونه بدون WooCommerce کار نمی‌کند؛ لطفاً اول آن را نصب و فعال کن.</p></div>';
					}
				);
				return;
			}

			IPWC_GP_DB::maybe_install();
			IPWC_GP_Cart::init();
			IPWC_GP_Front::init();
			IPWC_GP_Order::init();
			if ( is_admin() ) {
				require_once IPWC_PLUGIN_DIR . 'includes/admin/class-ipwc-gp-admin.php';
				IPWC_GP_Admin::init();
			}
		}
	}

	if ( did_action( 'plugins_loaded' ) ) {
		IPWC_GP_Bootstrap::init();
	} else {
		add_action( 'plugins_loaded', array( 'IPWC_GP_Bootstrap', 'init' ), 20 );
	}

// --- End of includes/class-ipwc-gateway-pricing.php · Developed by Ali Varshochi ---
