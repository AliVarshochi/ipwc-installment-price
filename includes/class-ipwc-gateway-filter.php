<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-gateway-filter.php
 */
/**
 * فیلتر درگاه‌های پرداخت در تسویه‌حساب، بر اساس نوع پرداخت انتخابی سبد
 * (نقدی/اقساطی).
 *
 * این کلاس دیگر هیچ صفحه‌ی تنظیماتی نمی‌سازد. پنل مدیریت جدید («درگاه‌ها»
 * و «قوانین» در منوی «قیمت اقساطی») تنها مرجع تنظیم است. آن‌چه اینجا باقی
 * مانده صرفاً «اجرای» یک قابلیت قدیمی‌تر است: اگر روی یک سایت از پیش داده‌ای
 * در گزینه‌ی ipwc_gateway_types (تگ نقدی/اقساطی/بدون‌محدودیت هر درگاه) ذخیره
 * شده باشد — چه از نسخه‌های قبلی افزونه، چه از طریق فیلتر ipwc_gateway_types
 * توسط کد دیگری — همان تگ‌ها در تسویه‌حساب واقعی اعمال می‌شوند. نصب تازه
 * بدون این داده، هیچ محدودیتی نمی‌بیند.
 *
 * آیدی درگاه‌ها هاردکد نیست؛ این کلاس با هر درگاهی که در ووکامرس ثبت باشد
 * (سامان، ترب‌پی، اسنپ‌پی، مانیسا و غیره) کار می‌کند.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWC_Gateway_Filter {

	/**
	 * مقادیر مجاز برای نوع تگ هر درگاه.
	 *
	 * @var array
	 */
	const ALLOWED_TYPES = array( 'cash', 'installment' );

	public function __construct() {
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_gateways' ), 9999 );

		// محافظ اضطراری برای یک باگ شناخته‌شده در یکی از درگاه‌های پرداخت
		// شخص‌ثالث (اسنپ‌پی): آن افزونه گاهی، در همین هوک، روی یک درگاه که
		// خودش قبلاً unset کرده دوباره تلاش می‌کند بنویسد و باعث
		// «Attempt to assign property on null» می‌شود. چون ویرایش مستقیم آن
		// افزونه با هر آپدیت از بین می‌رود، همه‌ی کال‌بک‌های ثبت‌شده روی این
		// هوک (نه فقط کال‌بک خودمان) را در try/catch می‌پیچیم تا خطای یک
		// درگاه، صفحه محصول/سبد/پرداخت کل سایت را از کار نیندازد.
		add_action( 'plugins_loaded', array( $this, 'harden_third_party_gateway_filters' ), 9999 );
	}

	/**
	 * همه‌ی کال‌بک‌های ثبت‌شده روی woocommerce_available_payment_gateways
	 * (به‌جز کال‌بک خودمان) را در try/catch می‌پیچد.
	 *
	 * با اولویت ۹۹۹۹ روی plugins_loaded اجرا می‌شود تا مطمئن شویم همه‌ی
	 * افزونه‌های دیگر قبلاً فرصت ثبت کال‌بک‌شان را داشته‌اند.
	 */
	public function harden_third_party_gateway_filters() {
		global $wp_filter;

		$hook = 'woocommerce_available_payment_gateways';

		if ( empty( $wp_filter[ $hook ] ) || ! ( $wp_filter[ $hook ] instanceof WP_Hook ) ) {
			return;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback_id => $callback ) {
				$function = $callback['function'];

				if ( is_array( $function ) && $function[0] instanceof self ) {
					continue; // کال‌بک خودمان نیاز به این محافظ ندارد.
				}

				$wp_filter[ $hook ]->callbacks[ $priority ][ $callback_id ]['function'] = function ( $gateways ) use ( $function ) {
					try {
						return call_user_func( $function, $gateways );
					} catch ( \Throwable $e ) {
						if ( function_exists( 'wc_get_logger' ) ) {
							wc_get_logger()->error(
								sprintf(
									'IPWC: filter on woocommerce_available_payment_gateways threw an error and was skipped: %s',
									$e->getMessage()
								),
								array( 'source' => 'ipwc-installment-price' )
							);
						}
						return $gateways;
					}
				};
			}
		}
	}

	/**
	 * نوع پرداختِ فعلیِ سبد خرید («نقدی»/«اقساطی») را از داده‌ی موتور
	 * اصلی قیمت‌گذاری (IPWC_GP_Helper / IPWC_GP_Cart) می‌خواند. هر آیتم
	 * سبد، انتخاب نقدی/اقساطیِ خودش را در کلید ipwc_option نگه می‌دارد:
	 * مقدار 'cash' یا شناسه‌ی همان درگاه اقساطیِ انتخاب‌شده.
	 *
	 * @return string|null 'cash'، 'installment'، یا null (بدون محدودیت).
	 */
	private function get_cart_payment_type() {
		if ( ! class_exists( 'IPWC_GP_Helper' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}

		$installment_gateway = IPWC_GP_Helper::choice_gateway();
		if ( '' === $installment_gateway ) {
			return null; // انتخابگر نقدی/اقساطی خاموش است؛ چیزی برای فیلتر کردن نیست.
		}

		$found = false;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! isset( $cart_item['ipwc_option'] ) ) {
				continue;
			}
			$found = true;
			if ( (string) $cart_item['ipwc_option'] === $installment_gateway ) {
				return 'installment';
			}
		}

		return $found ? 'cash' : null;
	}

	/**
	 * درگاه‌های نمایش‌داده‌شده در تسویه‌حساب را بر اساس نوع پرداخت انتخابی
	 * سبد فیلتر می‌کند. درگاهی که در ipwc_gateway_types تگ نخورده، همیشه
	 * نمایش داده می‌شود (تصمیم ایمن، تا فراموش‌کردن تگ‌گذاری یک درگاه باعث
	 * قطع کامل امکان پرداخت نشود).
	 *
	 * @param array $gateways آرایه [gateway_id => WC_Payment_Gateway].
	 * @return array
	 */
	public function filter_gateways( $gateways ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return $gateways; // فقط در فرانت (تسویه‌حساب واقعی مشتری) اعمال شود.
		}

		$cart_payment_type = $this->get_cart_payment_type();

		if ( null === $cart_payment_type ) {
			return $gateways; // سبد خالی است یا هیچ آیتمی نوع پرداخت ثبت‌شده ندارد.
		}

		$assignments = get_option( IPWC_OPTION_GATEWAY_TYPES, array() );

		foreach ( $gateways as $gateway_id => $gateway ) {
			if ( ! isset( $assignments[ $gateway_id ] ) ) {
				continue; // بدون محدودیت.
			}

			if ( $assignments[ $gateway_id ] !== $cart_payment_type ) {
				unset( $gateways[ $gateway_id ] );
			}
		}

		return $gateways;
	}
}

// --- End of includes/class-ipwc-gateway-filter.php · Developed by Ali Varshochi ---
