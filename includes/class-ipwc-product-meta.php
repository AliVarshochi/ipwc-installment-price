<?php
/**
 * @package    IPWC — Installment Price for WooCommerce
 * @author     Ali Varshochi
 * @copyright  Copyright (c) 2026 Ali Varshochi
 * @license    GPL-2.0-or-later
 * @file       includes/class-ipwc-product-meta.php
 */
/**
 * کلاس مدیریت فیلد «درصد اختصاصی قیمت اقساطی» در صفحه ویرایش محصول.
 *
 * - برای محصول ساده: یک فیلد در تب «General» محصول اضافه می‌شود.
 * - برای محصول متغیر: یک فیلد مشابه در سطح هر Variation اضافه می‌شود،
 *   تا هر رنگ/سایز بتواند درصد جدا داشته باشد. اگر خالی بماند، از درصد
 *   محصول والد (یا درصد سراسری) استفاده خواهد شد؛ منطق اولویت در
 *   IPWC_Price_Calculator::get_percentage() پیاده شده است.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWC_Product_Meta {

	/**
	 * نام فیلد nonce برای محصول ساده.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'ipwc_save_product_percentage';
	const NONCE_NAME   = 'ipwc_product_percentage_nonce';

	public function __construct() {
		// فیلد محصول ساده / محصول والد متغیر.
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_simple_product_field' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_simple_product_field' ) );

		// فیلد سطح هر Variation.
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_field' ), 10, 2 );
	}

	/**
	 * رندر فیلد درصد اختصاصی در تب General صفحه محصول (ساده یا والدِ متغیر).
	 */
	public function render_simple_product_field() {
		global $post;

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$value = get_post_meta( $post->ID, IPWC_META_PRODUCT_PERCENTAGE, true );

		woocommerce_wp_text_input(
			array(
				'id'                => IPWC_META_PRODUCT_PERCENTAGE,
				'label'             => __( 'درصد اختصاصی این محصول برای اقساط (٪)', 'ipwc' ),
				'description'       => __( 'این عدد به‌عنوان درصد پایه/جایگزینِ درگاه اقساطی کلاسیک به‌کار می‌رود، هر جا که برای این محصول در بخش «قیمت‌گذاری درگاه» قانون دقیق‌تری ثبت نشده باشد. خالی بگذاری، درصد پیش‌فرضِ کل سایت استفاده می‌شود.', 'ipwc' ),
				'desc_tip'          => true,
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
				'value'             => $value,
			)
		);
	}

	/**
	 * ذخیره فیلد درصد اختصاصی محصول ساده/والد پس از ارسال فرم محصول.
	 *
	 * @param int $post_id
	 */
	public function save_simple_product_field( $post_id ) {
		if (
			! isset( $_POST[ self::NONCE_NAME ] ) ||
			! wp_verify_nonce( wp_unslash( $_POST[ self::NONCE_NAME ] ), self::NONCE_ACTION )
		) {
			return;
		}

		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}

		$this->save_percentage_meta( $post_id, isset( $_POST[ IPWC_META_PRODUCT_PERCENTAGE ] ) ? wp_unslash( $_POST[ IPWC_META_PRODUCT_PERCENTAGE ] ) : '' );
	}

	/**
	 * رندر فیلد درصد اختصاصی برای هر ردیف Variation در محصول متغیر.
	 *
	 * @param int      $loop            شماره ردیف Variation.
	 * @param array    $variation_data  داده‌های تنوع.
	 * @param WP_Post  $variation       آبجکت پست Variation.
	 */
	public function render_variation_field( $loop, $variation_data, $variation ) {
		$value = get_post_meta( $variation->ID, IPWC_META_PRODUCT_PERCENTAGE, true );

		echo '<div class="form-row form-row-full">';
		woocommerce_wp_text_input(
			array(
				'id'                => IPWC_META_PRODUCT_PERCENTAGE . '_' . $loop,
				'name'              => IPWC_META_PRODUCT_PERCENTAGE . '[' . $loop . ']',
				'label'             => __( 'درصد اختصاصی همین مدل برای اقساط (٪)', 'ipwc' ),
				'description'       => __( 'خالی بگذاری، اول درصد محصول اصلی و در نهایت درصد پیش‌فرضِ کل سایت استفاده می‌شود.', 'ipwc' ),
				'desc_tip'          => true,
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
				'value'             => $value,
				'wrapper_class'     => 'form-row form-row-full',
			)
		);
		echo '</div>';
	}

	/**
	 * ذخیره فیلد درصد اختصاصی یک Variation مشخص.
	 * ووکامرس خودش nonce مربوط به ذخیره تنوع‌ها (woocommerce_save_variations_nonce)
	 * را قبل از فراخوانی این هوک بررسی می‌کند.
	 *
	 * @param int $variation_id
	 * @param int $loop
	 */
	public function save_variation_field( $variation_id, $loop ) {
		if ( ! current_user_can( 'edit_product', $variation_id ) ) {
			return;
		}

		$posted = isset( $_POST[ IPWC_META_PRODUCT_PERCENTAGE ][ $loop ] )
			? wp_unslash( $_POST[ IPWC_META_PRODUCT_PERCENTAGE ][ $loop ] )
			: '';

		$this->save_percentage_meta( $variation_id, $posted );
	}

	/**
	 * اعتبارسنجی و ذخیره یا حذف متای درصد اختصاصی برای یک شناسه محصول/تنوع مشخص.
	 *
	 * @param int    $object_id شناسه محصول یا تنوع.
	 * @param string $raw_value مقدار خام ارسالی از فرم.
	 */
	private function save_percentage_meta( $object_id, $raw_value ) {
		$raw_value = trim( (string) $raw_value );

		// اگر کاربر فیلد را خالی بگذارد، یعنی می‌خواهد از درصد پیش‌فرض/والد استفاده شود.
		if ( '' === $raw_value ) {
			delete_post_meta( $object_id, IPWC_META_PRODUCT_PERCENTAGE );
			return;
		}

		$raw_value = str_replace( ',', '.', $raw_value );

		if ( ! is_numeric( $raw_value ) ) {
			delete_post_meta( $object_id, IPWC_META_PRODUCT_PERCENTAGE );
			return;
		}

		$number = (float) $raw_value;
		if ( $number < 0 ) {
			$number = 0;
		}

		update_post_meta( $object_id, IPWC_META_PRODUCT_PERCENTAGE, (string) $number );
	}
}

// --- End of includes/class-ipwc-product-meta.php · Developed by Ali Varshochi ---
