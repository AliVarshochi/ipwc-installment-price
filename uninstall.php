<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       uninstall.php
 */
/**
 * پاک‌سازی هنگام «حذف» افزونه (نه غیرفعال‌سازی).
 *
 * فقط option ها و جدول اختصاصیِ خودِ افزونه حذف می‌شوند: تنظیمات نسخه‌ی
 * کلاسیک، تنظیمات/جدول قوانینِ موتور جدید «قیمت‌گذاری بر اساس درگاه»، و
 * پرچم مهاجرت. عمداً متای محصولات (درصد اختصاصی) و داده‌ی سفارش‌ها
 * (Snapshot قیمت، نوع پرداخت، جزئیات قیمت‌گذاری درگاه) پاک نمی‌شوند تا
 * سابقه‌ی سفارش‌ها و تنظیمات محصولات از بین نرود.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// --- تنظیمات نسخه‌ی کلاسیک ---
delete_option( 'ipwc_default_percentage' );
delete_option( 'ipwc_gateway_types' );
delete_option( 'ipwc_settings' );
delete_option( 'ipwc_rules' );

// --- تنظیمات و پرچمِ موتور جدید «قیمت‌گذاری بر اساس درگاه» ---
delete_option( 'ipwc_gateway_pricing_settings' );
delete_option( 'ipwc_gateway_pricing_gateways' );
delete_option( 'ipwc_gateway_pricing_db_version' );
delete_option( 'ipwc_legacy_migration_done' );

// --- جدول اختصاصیِ قوانین قیمت‌گذاری درگاه ---
$table = $wpdb->prefix . 'ipwc_gp_rules';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- نام جدول از $wpdb->prefix ساخته شده است، بدون ورودی کاربر.
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

// --- کش آبجکت مرتبط با قوانین (در صورت وجود Object Cache پایدار) ---
wp_cache_delete( 'active_rules', 'ipwc_gp' );

// --- End of uninstall.php · Developed by Ali Varshochi ---
