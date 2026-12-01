<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-legacy-migration.php
 */
/**
 * انتقال یک‌بارِ داده‌های نسخه‌ی کلاسیک افزونه (قوانین/تنظیمات/تگ‌گذاری
 * درگاه) به موتور جدید «قیمت‌گذاری بر اساس درگاه» (IPWC_GP_*).
 *
 * این کار طوری طراحی شده که:
 * ۱) فقط یک‌بار اجرا شود (با یک option پرچم) — تغییرات بعدیِ مدیر در پنل
 *    جدید هرگز توسط این مهاجرت رونویسی نمی‌شود.
 * ۲) اگر سایتی از قبل تنظیمات موتور جدید را داشته باشد (مثلاً افزونه از اول
 *    با همین نسخه نصب شده)، هیچ داده‌ای رونویسی نکند.
 * ۳) قوانین قدیمی (ipwc_rules) فقط زمانی به قانونِ درگاه تبدیل می‌شوند که
 *    بشود فهمید این قوانین برای کدام درگاه پرداخت بوده‌اند — یعنی وقتی در
 *    جدول «برچسب‌گذاری ساده درگاه‌ها» دقیقاً یک درگاه به‌عنوان «اقساطی»
 *    مشخص شده باشد. اگر چنین چیزی مشخص نباشد، قوانین منتقل نمی‌شوند، ولی
 *    درصدِ پیش‌فرض/اختصاصیِ قدیمی هم‌چنان از طریق مسیر «Fallback کلاسیک»یِ
 *    خودِ موتور جدید (IPWC_GP_Engine::find_rule) به‌صورت زنده کار می‌کند، پس
 *    هیچ قیمتی از دست نمی‌رود؛ فقط در پنل جدید به‌صورت «قانون» دیده نمی‌شود.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IPWC_Legacy_Migration {

	const DONE_OPTION = 'ipwc_legacy_migration_done';

	/**
	 * نقطه‌ی ورود. باید بعد از راه‌اندازی کامل موتور جدید (IPWC_GP_Bootstrap::init)
	 * فراخوانی شود تا هم جدول دیتابیس GP ساخته شده باشد و هم کلاس‌های آن دردسترس باشند.
	 */
	public static function maybe_run() {
		if ( 'yes' === get_option( self::DONE_OPTION, '' ) ) {
			return;
		}
		if ( ! class_exists( 'IPWC_GP_DB' ) || ! class_exists( 'IPWC_GP_Helper' ) ) {
			return;
		}

		self::migrate_settings();
		$installment_gateway = self::migrate_gateway_tagging();
		self::migrate_rules( $installment_gateway );

		update_option( self::DONE_OPTION, 'yes', true );
	}

	/**
	 * تنظیمات نمایشی قدیمی (ipwc_settings) → تنظیمات موتور جدید. فقط وقتی
	 * موتور جدید هنوز هیچ تنظیمی ذخیره نکرده باشد اجرا می‌شود.
	 */
	private static function migrate_settings() {
		$old = get_option( 'ipwc_settings', array() );
		if ( ! is_array( $old ) || empty( $old ) ) {
			return;
		}

		$already = get_option( IPWC_GP_OPT_SETTINGS, array() );
		if ( is_array( $already ) && ! empty( $already ) ) {
			return; // موتور جدید از قبل تنظیمات مخصوص خودش را دارد؛ چیزی رونویسی نکن.
		}

		$map = array();
		if ( isset( $old['round_mode'] ) ) {
			$map['round_mode'] = $old['round_mode'];
		}
		if ( isset( $old['round_to'] ) ) {
			$map['round_to'] = $old['round_to'];
		}
		if ( isset( $old['tax_mode'] ) ) {
			$map['tax_mode'] = $old['tax_mode'];
		}
		if ( ! empty( $old['label_cash'] ) ) {
			$map['price_cash_label'] = $old['label_cash'];
		}
		if ( ! empty( $old['label_installment'] ) ) {
			$map['price_box_label'] = $old['label_installment'];
		}
		if ( ! empty( $old['accent_color'] ) ) {
			$map['primary_color'] = $old['accent_color'];
		}
		if ( isset( $old['show_installment_amount'] ) ) {
			$map['show_installment_amount'] = $old['show_installment_amount'];
		}
		if ( isset( $old['show_breakdown'] ) ) {
			$map['show_breakdown'] = $old['show_breakdown'];
		}
		if ( isset( $old['custom_css'] ) ) {
			$map['custom_css'] = $old['custom_css'];
		}

		if ( empty( $map ) ) {
			return;
		}

		$merged = array_merge( IPWC_GP_Helper::default_settings(), $map );
		IPWC_GP_Helper::save_settings( $merged );
	}

	/**
	 * تگ‌گذاری قدیمی درگاه‌ها (ipwc_gateway_types) → گزینه‌ی «درگاه انتخابگر
	 * نقدی/اقساطی صفحه محصول» (price_box_gateway) در تنظیمات موتور جدید، و
	 * انتقال «تعداد اقساط نمایشی» قدیمی به تنظیمات همان درگاه.
	 *
	 * @return string شناسه‌ی درگاهی که قبلاً «اقساطی» تگ‌گذاری شده بود، یا رشته‌ی خالی.
	 */
	private static function migrate_gateway_tagging() {
		$legacy               = get_option( IPWC_OPTION_GATEWAY_TYPES, array() );
		$installment_gateway  = '';

		if ( is_array( $legacy ) ) {
			foreach ( $legacy as $gateway_id => $type ) {
				if ( 'installment' === $type ) {
					$installment_gateway = (string) $gateway_id;
					break;
				}
			}
		}

		if ( '' === $installment_gateway ) {
			return '';
		}

		if ( '' === IPWC_GP_Helper::get( 'price_box_gateway', '' ) ) {
			$settings                       = IPWC_GP_Helper::settings();
			$settings['price_box_gateway']  = $installment_gateway;
			IPWC_GP_Helper::save_settings( $settings );
		}

		$old   = get_option( 'ipwc_settings', array() );
		$count = isset( $old['installment_count'] ) ? absint( $old['installment_count'] ) : 0;

		if ( $count >= 2 ) {
			$cfg = get_option( IPWC_GP_OPT_GATEWAYS, array() );
			$cfg = is_array( $cfg ) ? $cfg : array();

			$existing = isset( $cfg[ $installment_gateway ] ) && is_array( $cfg[ $installment_gateway ] ) ? $cfg[ $installment_gateway ] : array();
			if ( empty( $existing['installments'] ) ) {
				$cfg[ $installment_gateway ] = array_merge(
					array(
						'title'   => '',
						'logo_id' => 0,
					),
					$existing,
					array( 'installments' => $count )
				);
				IPWC_GP_Helper::save_gateways_config( $cfg );
			}
		}

		return $installment_gateway;
	}

	/**
	 * قوانین قدیمی (ipwc_rules، فقط محصول/دسته‌بندی/همه‌محصولات، بدون درگاه)
	 * → ردیف‌های جدول قوانینِ درگاهِ موتور جدید، برای همان یک درگاهی که در
	 * تگ‌گذاری قدیمی «اقساطی» بوده است.
	 *
	 * @param string $installment_gateway شناسه‌ی درگاه اقساطی قدیمی، یا خالی.
	 */
	private static function migrate_rules( $installment_gateway ) {
		if ( '' === $installment_gateway ) {
			// بدون یک درگاه مشخص، معنی ندارد که قانون قدیمی را به کدام درگاه
			// نسبت بدهیم؛ در این حالت درصد پیش‌فرض/اختصاصی هر محصول هم‌چنان
			// از مسیر Fallback کلاسیکِ خودِ موتور جدید اعمال می‌شود.
			return;
		}

		$old_rules = get_option( 'ipwc_rules', array() );
		if ( ! is_array( $old_rules ) || empty( $old_rules ) ) {
			return;
		}

		foreach ( $old_rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$mode = isset( $rule['mode'] ) && in_array( $rule['mode'], array( 'percent', 'fixed', 'exact' ), true )
				? $rule['mode']
				: 'percent';

			$raw = array(
				'title'        => ( isset( $rule['title'] ) && '' !== trim( (string) $rule['title'] ) )
					? $rule['title']
					: __( 'قانون منتقل‌شده از نسخه کلاسیک', 'ipwc' ),
				'target'       => isset( $rule['target'] ) ? $rule['target'] : 'all',
				'product_ids'  => isset( $rule['product_ids'] ) ? implode( ',', (array) $rule['product_ids'] ) : '',
				'category_ids' => isset( $rule['category_ids'] ) ? implode( ',', (array) $rule['category_ids'] ) : '',
				'gateway_id'   => $installment_gateway,
				'price_type'   => $mode,
				'price_op'     => ( isset( $rule['op'] ) && 'decrease' === $rule['op'] ) ? 'decrease' : 'increase',
				'price_value'  => isset( $rule['value'] ) ? $rule['value'] : 0,
				'priority'     => isset( $rule['priority'] ) ? (int) $rule['priority'] : 10,
				'status'       => ( isset( $rule['status'] ) && 1 === (int) $rule['status'] ) ? '1' : '0',
			);

			IPWC_GP_DB::save_rule( $raw, 0 );
		}
	}
}

// --- End of includes/class-ipwc-legacy-migration.php · Developed by Ali Varshochi ---
