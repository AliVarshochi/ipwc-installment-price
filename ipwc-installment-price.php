<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       ipwc-installment-price.php
 */
/**
 * Plugin Name: پرداخت اقساطی برای ووکامرس (Installment Price for WooCommerce)
 * Plugin URI:  https://github.com/AliVarshochi/ipwc-installment-price
 * Description: قیمت نقدی و اقساطی هر محصول را کنار هم نشان می‌دهد، جداگانه برای هر درگاه پرداخت. برای هر درگاه می‌توانی تعداد قسط و میزان افزایش قیمتش را تعیین کنی، و با قوانین اختصاصی (یک محصول، یک دسته‌بندی یا کل فروشگاه) دقیق‌ترش کنی. مشتری در صفحه محصول بین نقدی و اقساطی یکی را انتخاب می‌کند و همان انتخاب تا سبد خرید، تسویه‌حساب و جزئیات سفارش همراهش می‌ماند. با ویجت‌های اقساطیِ درگاه‌های پرداخت رایج سازگار است و تنظیمات نسخه‌های قبلیِ خودِ افزونه را هم بدون نیاز به کار دستی حفظ می‌کند.
 * Version:     1.0.0
 * Author:      Ali Varshochi
 * Author URI:  https://github.com/AliVarshochi
 * Text Domain: ipwc
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * === معماری فعلی (از نسخه‌ی ۳.۰.۰ به بعد) ===
 * افزونه یک موتور فعال برای قیمت‌گذاری دارد: IPWC_GP_* در
 * includes/class-ipwc-gateway-pricing.php (قوانین، محاسبه‌ی قیمت، سبد،
 * تسویه‌حساب، Snapshot سفارش، و کل پنل مدیریت). بقیه‌ی کلاس‌ها نقش
 * پشتیبان یا سازگاری دارند:
 *
 *  - IPWC_Product_Meta و IPWC_Price_Calculator: درصد اختصاصی هر محصول/تنوع؛
 *    وقتی برای محصولی در بخش «قوانین» چیزی تعریف نشده، همین‌ها به‌عنوان
 *    Fallback کلاسیک وارد عمل می‌شوند.
 *  - IPWC_Gateway_Filter: اگر از نسخه‌های قدیمی‌تر، داده‌ی نقدی/اقساطی
 *    برای درگاه‌ها باقی مانده باشد، همان را در تسویه‌حساب واقعی اعمال
 *    می‌کند؛ دیگر هیچ صفحه‌ی تنظیماتی نمی‌سازد (بخش «برچسب‌گذاری سادهٔ
 *    درگاه‌ها» که قبلاً زیرمنوی جداگانه‌ای بود حذف شده — تنظیم درگاه‌ها
 *    اکنون فقط از زیرمنوی «درگاه‌ها»ی همین پنل انجام می‌شود).
 *  - IPWC_BNPL_Compat: سازگاری با ویجت‌های اقساط ترب‌پی/اسنپ‌پی.
 *  - IPWC_Legacy_Migration: فقط یک‌بار (روی فعال‌سازی/آپدیت) تنظیمات و
 *    قوانین یک نسخه‌ی خیلی قدیمی‌تر (ipwc_settings / ipwc_rules /
 *    ipwc_gateway_types) را به موتور جدید منتقل می‌کند تا پیکربندی قبلی
 *    از دست نرود.
 */

// جلوگیری از دسترسی مستقیم به فایل.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ثابت‌های اصلی افزونه.
define( 'IPWC_VERSION', '1.0.0' );
define( 'IPWC_AUTHOR', 'Ali Varshochi' ); // Developed by Ali Varshochi
define( 'IPWC_PLUGIN_FILE', __FILE__ );
define( 'IPWC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'IPWC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// نام کلید تنظیم درصد پیش‌فرض در وردپرس (wp_options) — مسیر Fallback کلاسیک.
define( 'IPWC_OPTION_DEFAULT_PERCENTAGE', 'ipwc_default_percentage' );

// نام متاکی درصد اختصاصیِ هر محصول/تنوع — مسیر Fallback کلاسیک.
define( 'IPWC_META_PRODUCT_PERCENTAGE', '_ipwc_percentage_override' );

// نام کلید تنظیم تگ‌گذاری درگاه‌های پرداخت (نقدی/اقساطی) در وردپرس (wp_options).
define( 'IPWC_OPTION_GATEWAY_TYPES', 'ipwc_gateway_types' );

/**
 * بررسی فعال بودن ووکامرس. این افزونه بدون ووکامرس کار نمی‌کند.
 *
 * @return bool
 */
function ipwc_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * نمایش پیام ادمین در صورت غیرفعال بودن ووکامرس.
 */
function ipwc_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php esc_html_e( 'افزونه «پرداخت اقساطی برای ووکامرس» بدون نصب و فعال‌بودنِ ووکامرس کار نمی‌کند.', 'ipwc' ); ?>
		</p>
	</div>
	<?php
}

/**
 * بارگذاری فایل‌های کلاس افزونه.
 *
 * ترتیب بارگذاری عمداً رعایت شده: کلاس‌های پایه (محاسبه‌گر، متای محصول) قبل
 * از فایل‌هایی که ممکن است در زمان bootstrap به آن‌ها اشاره کنند بارگذاری
 * می‌شوند؛ موتور اصلی (gateway-pricing) و مهاجرت نسخه‌ی قدیمی، آخر از همه.
 */
function ipwc_load_includes() {
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-price-calculator.php';
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-product-meta.php';
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-bnpl-compat.php';
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-gateway-filter.php';
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-gateway-pricing.php';
	require_once IPWC_PLUGIN_DIR . 'includes/class-ipwc-legacy-migration.php';
}

/**
 * راه‌اندازی افزونه پس از اطمینان از فعال بودن ووکامرس.
 */
function ipwc_init_plugin() {
	if ( ! ipwc_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'ipwc_woocommerce_missing_notice' );
		return;
	}

	ipwc_load_includes();

	// متاباکس درصد اختصاصی هر محصول/تنوع (Fallback کلاسیک برای موتور جدید).
	new IPWC_Product_Meta();

	// سازگاری با ویجت‌های اقساط ترب‌پی/اسنپ‌پی: قیمتِ نمایشی این دو ویجت را
	// از قیمت نقدی به قیمت اقساطیِ محاسبه‌شده تغییر می‌دهد.
	new IPWC_BNPL_Compat();

	// فیلتر درگاه‌های نمایش‌داده‌شده در تسویه‌حساب، بر اساس داده‌ی نقدی/
	// اقساطیِ باقی‌مانده از نسخه‌های قدیمی‌تر افزونه (در نصب تازه، بدون این
	// داده، هیچ محدودیتی اعمال نمی‌شود؛ تنظیم درگاه‌ها از زیرمنوی «درگاه‌ها» انجام می‌شود).
	new IPWC_Gateway_Filter();

	// موتور اصلیِ «قیمت‌گذاری بر اساس درگاه»: قوانین، محاسبه، سبد/تسویه،
	// UI صفحه محصول، Snapshot سفارش و کل پنل مدیریت یکپارچه.
	IPWC_GP_Bootstrap::init();

	// انتقال یک‌بارِ تنظیمات/قوانین نسخه‌ی قدیمی‌تر به موتور جدید (فقط اگر
	// قبلاً اجرا نشده باشد و موتور جدید هنوز پیکربندی نشده باشد).
	if ( class_exists( 'IPWC_Legacy_Migration' ) ) {
		IPWC_Legacy_Migration::maybe_run();
	}
}
// از هوک plugins_loaded استفاده می‌کنیم تا مطمئن شویم کلاس WooCommerce قبلاً بارگذاری شده است.
add_action( 'plugins_loaded', 'ipwc_init_plugin' );

/**
 * فعال‌سازی: تنظیم مقدار پیش‌فرض درصد (۱۲٪) در صورت نبود مقدار قبلی.
 */
function ipwc_on_activate() {
	if ( false === get_option( IPWC_OPTION_DEFAULT_PERCENTAGE, false ) ) {
		update_option( IPWC_OPTION_DEFAULT_PERCENTAGE, '12' );
	}
}
register_activation_hook( __FILE__, 'ipwc_on_activate' );

/**
 * اعلام سازگاری با HPOS (جداول سفارش سفارشی ووکامرس). افزونه فقط از APIهای
 * CRUD ووکامرس برای داده‌ی سفارش استفاده می‌کند.
 */
function ipwc_declare_hpos_compatibility() {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', IPWC_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'ipwc_declare_hpos_compatibility' );

/**
 * لینک‌های میانبر در لیست افزونه‌ها: مستقیم به پنل یکپارچه‌ی جدید.
 *
 * @param array $links
 * @return array
 */
function ipwc_plugin_action_links( $links ) {
	$custom = array(
		'<a href="' . esc_url( admin_url( 'admin.php?page=ipwc-gateway-pricing' ) ) . '">' . esc_html__( 'نمای کلی', 'ipwc' ) . '</a>',
		'<a href="' . esc_url( admin_url( 'admin.php?page=hgp-gateway-rules' ) ) . '">' . esc_html__( 'قوانین قیمت', 'ipwc' ) . '</a>',
	);
	return array_merge( $custom, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'ipwc_plugin_action_links' );

// --- End of ipwc-installment-price.php · Developed by Ali Varshochi ---
