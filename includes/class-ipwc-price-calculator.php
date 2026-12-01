<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-price-calculator.php
 */
/**
 * کلاس محاسبه قیمت اقساطی.
 *
 * منطق اصلی:
 * ۱) درصد افزایش = درصد اختصاصی محصول (در صورت تنظیم) وگرنه درصد پیش‌فرض سراسری.
 * ۲) قیمت پایه اقساطی = قیمت اصلی (regular_price) × (۱ + درصد/۱۰۰).
 * ۳) اگر محصول تخفیف فعال داشته باشد، همان نسبت تخفیف روی قیمت پایه اقساطی
 *    هم اعمال می‌شود، تا تخفیف به‌صورت هماهنگ روی هر دو قیمت بنشیند.
 *
 * این کلاس فقط «محاسبه» می‌کند و هیچ HTML/خروجی تولید نمی‌کند؛ استفاده از آن
 * در تمپلیت صفحه محصول (فاز بعدی) خواهد بود.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWC_Price_Calculator {

	/**
	 * دریافت درصد افزایش قیمت اقساطی برای یک محصول یا تنوع مشخص.
	 * اگر محصول درصد اختصاصی تنظیم‌شده داشته باشد همان استفاده می‌شود،
	 * در غیر این صورت درصد پیش‌فرض سراسری از تنظیمات ادمین برگردانده می‌شود.
	 *
	 * @param WC_Product $product شیء محصول یا تنوع (WC_Product_Variation).
	 * @return float درصد افزایش (مثلاً ۱۲.۰).
	 */
	public static function get_percentage( WC_Product $product ) {
		$override = get_post_meta( $product->get_id(), IPWC_META_PRODUCT_PERCENTAGE, true );

		// اگر محصول تنوع (variation) باشد و خودش درصد نداشت، درصد محصول والد را بررسی کن.
		if ( '' === $override && $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			if ( $parent_id ) {
				$override = get_post_meta( $parent_id, IPWC_META_PRODUCT_PERCENTAGE, true );
			}
		}

		if ( '' !== $override && is_numeric( $override ) ) {
			return (float) $override;
		}

		$default = get_option( IPWC_OPTION_DEFAULT_PERCENTAGE, '12' );
		return is_numeric( $default ) ? (float) $default : 12.0;
	}

	/**
	 * محاسبه قیمت اقساطی نهایی برای یک محصول (خام، بدون فرمت نمایشی).
	 * تخفیف فعال محصول به‌صورت خودکار لحاظ می‌شود.
	 *
	 * @param WC_Product $product شیء محصول یا تنوع.
	 * @return float|null قیمت اقساطی خام، یا null اگر قیمت اصلی محصول موجود نباشد.
	 */
	public static function calculate_installment_price( WC_Product $product ) {
		$regular_price = $product->get_regular_price();

		if ( '' === $regular_price || null === $regular_price || ! is_numeric( $regular_price ) ) {
			// برای محصول متغیر، وقتی این متد روی خودِ محصول والد (نه یک
			// Variation مشخص) صدا زده می‌شود - مثلاً توسط ویجت‌های شخص‌ثالثی
			// مثل اسنپ‌پی/ترب‌پی که global $product را مستقیم می‌خوانند -
			// معمولاً «_regular_price» روی خودِ والد ذخیره نشده (فقط
			// Variation ها آن را دارند). در این حالت به‌جای شکست کامل، از
			// get_price() که ووکامرس آن را با کمینه قیمت بین Variation ها
			// همگام نگه می‌دارد استفاده می‌کنیم.
			//
			// نکته امنیتی مهم: get_price() به‌صورت عادی از فیلتر
			// woocommerce_product_get_price عبور می‌کند، و اگر جایی (مثل
			// IPWC_BNPL_Compat) به همین فیلتر گوش داده و از داخلش دوباره
			// همین تابع را صدا بزند، بازگشتِ بی‌نهایت رخ می‌دهد. برای
			// جلوگیری از این حلقه، context را 'edit' می‌دهیم که مقدار خام
			// را بدون عبور از آن فیلتر برمی‌گرداند.
			$regular_price = $product->get_price( 'edit' );
		}

		if ( '' === $regular_price || null === $regular_price || ! is_numeric( $regular_price ) ) {
			return null;
		}

		$regular_price = (float) $regular_price;
		$percentage    = self::get_percentage( $product );

		// قیمت پایه اقساطی: قیمت اصلی + درصد افزایش.
		$installment_base = $regular_price * ( 1 + ( $percentage / 100 ) );

		// اگر محصول به‌صورت فعال در حال تخفیف است، همان نسبت تخفیف را روی
		// قیمت اقساطی هم اعمال کن.
		if ( $product->is_on_sale() ) {
			$sale_price = $product->get_sale_price();

			if ( '' !== $sale_price && is_numeric( $sale_price ) && $regular_price > 0 ) {
				$sale_price     = (float) $sale_price;
				$discount_ratio = $sale_price / $regular_price; // مثلا ۰.۸ برای ۲۰٪ تخفیف.
				$installment_base = $installment_base * $discount_ratio;
			}
		}

		/**
		 * فیلتر برای تغییر قیمت نهایی اقساطی توسط سایر افزونه‌ها یا کدهای سفارشی.
		 *
		 * @param float      $installment_base قیمت خام محاسبه‌شده.
		 * @param WC_Product $product          شیء محصول.
		 * @param float      $percentage       درصد افزایش استفاده‌شده.
		 */
		$installment_base = apply_filters( 'ipwc_installment_price_raw', $installment_base, $product, $percentage );

		return self::round_to_wc_decimals( $installment_base );
	}

	/**
	 * دریافت قیمت اقساطی به‌صورت فرمت‌شده و آماده نمایش (با واحد پول).
	 *
	 * @param WC_Product $product شیء محصول یا تنوع.
	 * @return string|null رشته HTML قیمت فرمت‌شده، یا null اگر قابل محاسبه نبود.
	 */
	public static function get_formatted_installment_price( WC_Product $product ) {
		$price = self::calculate_installment_price( $product );

		if ( null === $price ) {
			return null;
		}

		return wc_price( $price );
	}

	/**
	 * گرد کردن مبلغ بر اساس تعداد اعشار تنظیم‌شده در ووکامرس
	 * (برای ارزهایی مثل تومان/ریال معمولاً صفر اعشار است).
	 *
	 * @param float $amount
	 * @return float
	 */
	private static function round_to_wc_decimals( $amount ) {
		$decimals = wc_get_price_decimals();
		return round( (float) $amount, $decimals );
	}
}

// --- End of includes/class-ipwc-price-calculator.php · Developed by Ali Varshochi ---
