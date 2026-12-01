<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-bnpl-compat.php
 */
/**
 * سازگاری با ویجت‌های «هر قسط با ...» افزونه‌های شخص‌ثالث ترب‌پی (TorobPay)
 * و اسنپ‌پی (SnappPay) در صفحه محصول.
 *
 * این دو افزونه یک ویجت نشان می‌دهند که مبلغ هر قسط را از روی «قیمت نقدی»
 * معمولی محصول (get_price() یا wc_get_price_to_display()، که هر دو در
 * نهایت از WC_Product::get_price() عبور می‌کنند) تقسیم‌بر‌۴ حساب می‌کنند.
 * طبق درخواست پروژه، باید به‌جای قیمت نقدی، از «قیمت اقساطی» محاسبه‌شده‌ی
 * همین افزونه (IPWC_Price_Calculator) استفاده کنند.
 *
 * چون نباید فایل‌های خودِ آن دو افزونه را مستقیم ویرایش کنیم (با هر آپدیت
 * از بین می‌رود)، این کلاس فقط زمانی مقدار get_price را تغییر می‌دهد که
 * فراخوانیِ فعلی دقیقاً از داخل یکی از توابع شناخته‌شده‌ی رندر همین دو
 * ویجت باشد؛ این تشخیص با بررسی call stack (debug_backtrace) انجام می‌شود،
 * نه با گیر انداختن یک بازه‌ی priority روی هوک‌ها (که چون هوک/اولویتِ
 * ویجتِ ترب‌پی از تنظیمات ادمین آن افزونه قابل‌تغییر است، غیرقابل‌اعتماد
 * بود). این‌طوری هیچ‌جای دیگری از سایت — قیمت اصلی محصول، سبد خرید،
 * محصولات مرتبط، و خودِ باکس این افزونه — دست‌نخورده می‌ماند.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWC_BNPL_Compat {

	/**
	 * نام دقیق توابعی از افزونه‌های ترب‌پی/اسنپ‌پی که برای ساخت ویجتِ
	 * «هر قسط با ...» قیمت محصول را می‌خوانند. اگر یکی از این‌ها در
	 * call stack فعلی باشد، یعنی همین حالا داریم برای همان ویجت قیمت
	 * می‌سازیم.
	 *
	 * توجه: این لیست به‌عنوان لایه‌ی اول تشخیص نگه داشته شده (اگر درست
	 * باشد، سریع‌تر و دقیق‌تر است)، ولی چون اسم دقیق توابعِ داخلیِ این
	 * افزونه‌ها می‌تواند بین نسخه‌ها فرق کند یا از اول درست حدس زده نشده
	 * باشد (دقیقاً همین مشکل باعث شد برای اسنپ‌پی کار نکند)، لایه‌ی دومِ
	 * قابل‌اعتمادتر «تشخیص بر اساس مسیر فایل» در is_called_from_bnpl_widget()
	 * اضافه شده که به اسم دقیق تابع اصلاً نیازی ندارد.
	 */
	const BNPL_PRICE_FUNCTIONS = array(
		// ترب‌پی (torobpay-woocommerce-gateway/includes/torobpay-widget.php)
		'torobpay_render_simple_widget',
		'torobpay_render_variable_widget',
		'torobpay_ajax_get_variation_widget',
		// اسنپ‌پی (snapppay-woocommerce-gateway/hooks.php)
		'snapppay_product_page_widget_price',
		'snapppay_variation_product_page_widget_price',
	);

	/**
	 * بخشی از مسیر فایل که نشان می‌دهد آن فریم از call stack، متعلق به
	 * پوشه/فایل‌های خودِ افزونه‌های ترب‌پی یا اسنپ‌پی است. این تشخیص به اسم
	 * دقیق تابع وابسته نیست: هر تابعی که در فایلی از این افزونه‌ها تعریف
	 * شده باشد (فارغ از این‌که اسمش دقیقاً چی است)، تشخیص داده می‌شود.
	 * چون پوشه/اسم افزونه ممکن است بین نسخه‌ها کمی فرق کند (مثلاً
	 * "snapppay" با سه پ یا "snapp-pay" با خط تیره)، چند حالت محتمل با هم
	 * چک می‌شوند.
	 */
	const BNPL_FILE_PATH_HINTS = array(
		'torobpay',
		'torob-pay',
		'torob_pay',
		'snapppay',
		'snapp-pay',
		'snapp_pay',
		'snappay',
	);

	public function __construct() {
		// فقط اگر حداقل یکی از این دو افزونه واقعاً فعال باشد، فیلتر وصل شود؛
		// در غیر این صورت هیچ سربار اضافه‌ای (حتی یک فیلتر خالی) روی سایت
		// اضافه نمی‌شود.
		if ( ! defined( 'TOROB_PAY_PLUGIN_FILE' ) && ! defined( 'SNAPP_PAY_PLUGIN_FILE' ) ) {
			return;
		}

		add_filter( 'woocommerce_product_get_price', array( $this, 'maybe_override_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'maybe_override_price' ), 10, 2 );
	}

	/**
	 * اگر فراخوانیِ فعلیِ get_price از داخل یکی از توابع شناخته‌شده‌ی ویجت
	 * ترب‌پی/اسنپ‌پی باشد، به‌جای قیمت نقدی، قیمتِ اقساطیِ محاسبه‌شده‌ی همین
	 * افزونه را برمی‌گرداند؛ در غیر این صورت مقدار اصلی را دست‌نخورده پس
	 * می‌دهد.
	 *
	 * @param string     $price   مقدار خام قیمت (رشته، طبق قرارداد ووکامرس).
	 * @param WC_Product $product شیء محصول یا تنوع.
	 * @return string
	 */
	public function maybe_override_price( $price, $product ) {
		// بهینه‌سازی کارایی: این دو ویجت فقط در صفحه‌ی تکی محصول (رندر مستقیم)
		// یا در پاسخ AJAX تغییر Variation (که هر بار فقط یک محصول را پردازش
		// می‌کند) صدا زده می‌شوند. woocommerce_product_get_price از داغ‌ترین
		// فیلترهای ووکامرس است و در صفحاتی مثل آرشیو فروشگاه/دسته‌بندی، سبد
		// خرید یا محصولات مرتبط، برای ده‌ها محصول پشت‌سرهم اجرا می‌شود؛ با این
		// شرطِ ارزان، در چنین صفحاتی اصلاً وارد debug_backtrace() (لایه‌ی سنگین
		// تشخیص) نمی‌شویم.
		if ( ! is_product() && ! wp_doing_ajax() ) {
			return $price;
		}

		if ( ! self::is_called_from_bnpl_widget() ) {
			return $price;
		}

		$installment_price = IPWC_Price_Calculator::calculate_installment_price( $product );

		return ( null !== $installment_price ) ? (string) $installment_price : $price;
	}

	/**
	 * بررسی می‌کند که آیا در همین لحظه، در میانه‌ی اجرای کد یکی از
	 * افزونه‌های ترب‌پی/اسنپ‌پی هستیم یا نه؛ با نگاه به کل زنجیره‌ی
	 * فراخوانی فعلی (نه فقط تابعی که مستقیماً get_price را صدا زده، چون
	 * معمولاً یک لایه‌ی واسط مثل wc_get_price_to_display() هم وسط این
	 * زنجیره است).
	 *
	 * دو لایه تشخیص، به ترتیب:
	 * ۱) تطبیق نام دقیق تابع با BNPL_PRICE_FUNCTIONS (سریع، ولی شکننده اگر
	 *    اسم تابع اشتباه حدس زده شده باشد یا در نسخه‌ی جدید عوض شده باشد).
	 * ۲) تطبیق مسیر فایلِ همان فریم با BNPL_FILE_PATH_HINTS (قوی‌تر، چون به
	 *    اسم دقیق تابع وابسته نیست؛ کافی‌ست تابع در پوشه‌ی همان افزونه
	 *    تعریف شده باشد). این لایه بود که برای اسنپ‌پی جواب نداده بود چون
	 *    اصلاً وجود نداشت؛ حالا اضافه شده.
	 *
	 * @return bool
	 */
	private static function is_called_from_bnpl_widget() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- تشخیص دقیق منشأ فراخوانی، نه دیباگ موقت.
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 25 );

		foreach ( $trace as $frame ) {
			if ( ! empty( $frame['function'] ) && in_array( $frame['function'], self::BNPL_PRICE_FUNCTIONS, true ) ) {
				return true;
			}

			if ( empty( $frame['file'] ) ) {
				continue;
			}

			$file_lower = strtolower( $frame['file'] );
			foreach ( self::BNPL_FILE_PATH_HINTS as $hint ) {
				if ( false !== strpos( $file_lower, $hint ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

// --- End of includes/class-ipwc-bnpl-compat.php · Developed by Ali Varshochi ---
