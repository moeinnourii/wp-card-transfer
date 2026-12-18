<?php
/** WooCommerce card transfer gateway and customer payment page. */
defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_payment_gateways', 'wpct_register_gateway' );
function wpct_register_gateway( $gateways ) { $gateways[] = 'WPCT_Gateway'; return $gateways; }
add_filter( 'query_vars', 'wpct_register_query_vars' );
function wpct_register_query_vars( $vars ) { $vars[] = 'wpct_pay'; $vars[] = 'wpct_key'; return $vars; }
add_action( 'template_redirect', 'wpct_render_payment_page', 1 );
add_action( 'woocommerce_admin_order_data_after_order_details', 'wpct_admin_order_payment_details' );

/** Display submitted payment details in a dedicated order panel. */
function wpct_admin_order_payment_details( $order ) {
	if ( ! $order instanceof WC_Order || 'wpct_card_transfer' !== $order->get_payment_method() || ! current_user_can( 'manage_woocommerce' ) ) { return; }
	$status = $order->get_meta( '_wpct_payment_status', true ); $text = $order->get_meta( '_wpct_transfer_text', true ); $file = $order->get_meta( '_wpct_receipt_url', true );
	echo '<div class="wpct-admin-payment" style="clear:both;margin:18px 0;padding:18px;background:#fff;border:1px solid #dcdcde;border-radius:8px;max-width:100%;"><h3 style="margin:0 0 14px;">اطلاعات کارت به کارت مشتری</h3>';
	echo '<p><strong>وضعیت پرداخت:</strong> ' . esc_html( $status ? $status : 'payment_started' ) . '</p>';
	if ( $file ) { $ext = strtolower( pathinfo( wp_parse_url( $file, PHP_URL_PATH ), PATHINFO_EXTENSION ) ); echo '<div style="margin:12px 0;"><strong>فیش پرداختی:</strong><br>'; if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) { echo '<a href="' . esc_url( $file ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $file ) . '" alt="فیش پرداختی مشتری" style="display:block;max-width:360px;width:100%;height:auto;margin-top:8px;border:1px solid #dcdcde;border-radius:6px;"></a>'; } else { echo '<a href="' . esc_url( $file ) . '" target="_blank" rel="noopener">مشاهده / دانلود فایل فیش پرداختی</a>'; } echo '</div>'; }
	if ( $text ) { echo '<div style="margin:12px 0;"><strong>متن انتقال وجه مشتری:</strong><p style="white-space:pre-wrap;margin:6px 0 0;">' . esc_html( $text ) . '</p></div>'; } if ( ! $file && ! $text ) { echo '<p>هنوز فیش یا توضیحی از سوی مشتری ارسال نشده است.</p>'; } echo '</div>';
}

/** Render the secure payment page and process receipt/text submission. */
function wpct_render_payment_page() {
	$order_id = absint( get_query_var( 'wpct_pay' ) );
	$key      = get_query_var( 'wpct_key' );
	if ( ! $order_id || ! $key ) { return; }
	$order = wc_get_order( $order_id );
	if ( ! $order || ! hash_equals( (string) $order->get_order_key(), (string) $key ) || 'wpct_card_transfer' !== $order->get_payment_method() ) {
		status_header( 404 ); nocache_headers(); wp_die( esc_html__( 'صفحه پرداخت معتبر نیست یا سفارش پیدا نشد.', 'wp-card-transfer' ) );
	}
	if ( $order->is_paid() ) { wp_safe_redirect( $order->get_checkout_order_received_url() ); exit; }
	$snapshot = $order->get_meta( '_wpct_bank_snapshot', true );
	if ( ! is_array( $snapshot ) || empty( $snapshot['card_number'] ) ) { wp_die( esc_html__( 'اطلاعات حساب مقصد برای این سفارش ثبت نشده است.', 'wp-card-transfer' ) ); }

	$settings = get_option( 'wpct_settings', array() );
	$timeout  = max( 1, absint( $settings['payment_timeout'] ?? 30 ) );
	$first    = absint( $order->get_meta( '_wpct_payment_page_first_view', true ) );
	if ( ! $first ) { $first = time(); $order->update_meta_data( '_wpct_payment_page_first_view', $first ); $order->save(); }
	$deadline = $first + ( $timeout * MINUTE_IN_SECONDS );
	$status   = (string) $order->get_meta( '_wpct_payment_status', true );
	$message  = '';
	$error    = '';

	if ( 'POST' === strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['wpct_cancel_payment'] ) ) {
		check_admin_referer( 'wpct_cancel_payment_' . $order_id, 'wpct_cancel_nonce' );
		if ( ! $order->is_paid() ) {
			// Cancel the unpaid order. WooCommerce handles stock restoration on the status transition.
			$order->update_status( 'cancelled', 'مشتری پرداخت کارت‌به‌کارت را لغو کرد.' );
			$order->update_meta_data( '_wpct_payment_status', 'cancelled' );
			$order->save();
			// The cart is intentionally kept intact until receipt submission. Restore only as a
			// fallback for sessions where the cart was emptied or lost (e.g. older plugin flow).
			if ( WC()->cart && WC()->cart->is_empty() ) {
				foreach ( $order->get_items() as $item ) {
					$product = $item->get_product();
					if ( ! $product || ! $product->is_purchasable() ) { continue; }
					$quantity = max( 1, (int) $item->get_quantity() );
					$variation_id = (int) $item->get_variation_id();
					if ( $variation_id && $product->is_type( 'variation' ) ) {
						$parent_id = (int) $product->get_parent_id();
						$variation = $product->get_variation_attributes();
						WC()->cart->add_to_cart( $parent_id, $quantity, $variation_id, $variation );
					} else {
						WC()->cart->add_to_cart( $product->get_id(), $quantity );
					}
				}
				foreach ( $order->get_coupon_codes() as $coupon_code ) { WC()->cart->add_discount( $coupon_code ); }
			}
		}
		wp_safe_redirect( wc_get_checkout_url() ); exit;
	}

	if ( 'POST' === strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['wpct_submit_payment'] ) ) {
		check_admin_referer( 'wpct_submit_payment_' . $order_id, 'wpct_payment_nonce' );
		if ( time() > $deadline ) {
			$order->update_status( 'cancelled', 'مهلت پرداخت کارت‌به‌کارت به پایان رسید.' );
			$order->update_meta_data( '_wpct_payment_status', 'expired' ); $order->save();
			$error = 'مهلت پرداخت به پایان رسیده است. لطفاً برای ثبت سفارش جدید اقدام کنید.';
		} elseif ( 'submitted' === $status || 'approved' === $status ) {
			$error = 'اطلاعات پرداخت این سفارش قبلاً ثبت شده است.';
		} else {
			$transfer_text = isset( $_POST['wpct_transfer_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wpct_transfer_text'] ) ) : '';
			$receipt_url   = '';
			$has_file      = isset( $_FILES['wpct_receipt'] ) && ! empty( $_FILES['wpct_receipt']['name'] );
			if ( $has_file ) {
				$file = $_FILES['wpct_receipt'];
				if ( ! empty( $file['error'] ) ) { $error = 'بارگذاری فایل با خطا مواجه شد. لطفاً دوباره تلاش کنید.'; }
				elseif ( (int) $file['size'] > 5 * MB_IN_BYTES ) { $error = 'حجم فایل رسید نباید بیشتر از ۵ مگابایت باشد.'; }
				else {
					$allowed = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf' );
					$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed );
					if ( empty( $check['type'] ) ) { $error = 'فرمت فایل مجاز نیست. فقط JPG، PNG، WEBP و PDF پذیرفته می‌شود.'; }
					else {
						require_once ABSPATH . 'wp-admin/includes/file.php';
						$upload = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => $allowed ) );
						if ( isset( $upload['error'] ) ) { $error = 'بارگذاری رسید ناموفق بود: ' . sanitize_text_field( $upload['error'] ); }
						else { $receipt_url = esc_url_raw( $upload['url'] ); $order->update_meta_data( '_wpct_receipt_url', $receipt_url ); $order->update_meta_data( '_wpct_receipt_file', sanitize_text_field( $upload['file'] ) ); }
					}
				}
			}
			if ( ! $error && ! $has_file && '' === trim( $transfer_text ) ) { $error = 'لطفاً تصویر فیش را بارگذاری کنید یا توضیحات انتقال موفق را وارد نمایید.'; }
			if ( ! $error ) {
				$count = absint( $order->get_meta( '_wpct_submission_count', true ) ) + 1;
				$max   = max( 1, absint( $settings['max_resubmissions'] ?? 3 ) + 1 );
				if ( $count > $max ) { $error = 'تعداد دفعات مجاز ارسال اطلاعات پرداخت به پایان رسیده است.'; }
				else {
					$order->update_meta_data( '_wpct_transfer_text', $transfer_text );
					$order->update_meta_data( '_wpct_submission_count', $count );
					$order->update_meta_data( '_wpct_payment_submitted_at', current_time( 'mysql', true ) );
					$order->update_meta_data( '_wpct_payment_status', 'submitted' );
					$order->update_status( 'on-hold', 'اطلاعات پرداخت توسط مشتری ارسال شد و در انتظار بررسی مدیر است.' );
					$order->save();
					// Keep cart contents available while payment is pending; clear only after
					// the customer has actually submitted transfer evidence/details.
					if ( WC()->cart ) { WC()->cart->empty_cart(); }
					$admin_email = get_option( 'admin_email' );
					wp_mail( $admin_email, 'اطلاعات پرداخت جدید - سفارش #' . $order->get_order_number(), 'مشتری اطلاعات پرداخت سفارش #' . $order->get_order_number() . ' را ارسال کرده است. لطفاً سفارش را بررسی کنید.' );
					$status = 'submitted'; $message = 'اطلاعات پرداخت شما با موفقیت ثبت شد. پس از بررسی مدیر فروشگاه، نتیجه اعلام خواهد شد.';
				}
			}
		}
	}

	if ( time() > $deadline && ! in_array( $status, array( 'submitted', 'approved', 'expired' ), true ) ) {
		$order->update_status( 'cancelled', 'مهلت پرداخت کارت‌به‌کارت به پایان رسید.' );
		$order->update_meta_data( '_wpct_payment_status', 'expired' ); $order->save(); $status = 'expired';
	}
	$remaining = max( 0, $deadline - time() );
	$can_submit = ! in_array( $status, array( 'submitted', 'approved', 'expired' ), true ) && $remaining > 0;
	status_header( 200 ); nocache_headers();
	get_header();
	?><style>
	.wpct-payment-page{direction:rtl;width:100%;box-sizing:border-box;padding:24px 16px}.wpct-payment-page *{box-sizing:border-box}.wpct-wrap{width:100%;max-width:760px;margin:20px auto;background:var(--wp--preset--color--base,#fff);color:inherit;padding:26px;border:1px solid rgba(127,127,127,.2);border-radius:14px;box-shadow:0 4px 24px #0000000d}.wpct-row{padding:12px 0;border-bottom:1px solid rgba(127,127,127,.2);display:flex;justify-content:space-between;gap:15px;align-items:center}.wpct-value{font-weight:bold;direction:ltr;text-align:left;overflow-wrap:anywhere}.wpct-total{font-size:20px;color:#0b6848;font-weight:bold}.wpct-note{background:#fff8e5;color:#58451b;padding:14px;border-radius:8px;line-height:2;margin:18px 0}.wpct-timer{background:#eef6ff;color:#174d7a;padding:15px;border-radius:9px;text-align:center;font-size:20px;font-weight:bold;margin:18px 0}.wpct-form{border-top:1px solid rgba(127,127,127,.2);margin-top:24px;padding-top:20px}.wpct-form label{display:block;font-weight:bold;margin:14px 0 7px}.wpct-form textarea{width:100%;min-height:110px;padding:10px;border:1px solid #ccd0d4;border-radius:7px}.wpct-upload{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;min-height:150px;padding:24px;border:2px dashed #9aa8b5;border-radius:12px;background:rgba(127,127,127,.045);text-align:center;cursor:pointer;transition:border-color .2s,background .2s}.wpct-upload:hover,.wpct-upload.wpct-dragover{border-color:#2271b1;background:rgba(34,113,177,.07)}.wpct-upload input[type=file]{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}.wpct-upload-hint,.wpct-file-name{font-size:12px;opacity:.75;overflow-wrap:anywhere}.wpct-copy{border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;border-radius:6px;padding:6px 9px;cursor:pointer;font-size:12px;white-space:nowrap}.wpct-copy:hover{background:rgba(127,127,127,.1)}.wpct-cancel-form{margin-top:12px}.wpct-cancel-btn{border:1px solid #b32d2e;background:transparent;color:#b32d2e;padding:10px 16px;border-radius:7px;cursor:pointer;font-size:14px}.wpct-cancel-btn:hover{background:#fff0f0}.wpct-btn{border:0;cursor:pointer;background:var(--wp--preset--color--contrast,#2271b1);color:var(--wp--preset--color--base,#fff);padding:13px 22px;border-radius:7px;margin-top:18px;font-size:15px}.wpct-alert{padding:14px;border-radius:8px;margin:16px 0;line-height:1.9}.wpct-success{background:#e8f7ee;color:#17643a}.wpct-error{background:#fff0f0;color:#9b2424}.wpct-muted{color:inherit;opacity:.72;font-size:13px;line-height:1.8}@media(max-width:600px){.wpct-payment-page{padding:12px 8px}.wpct-wrap{padding:18px 14px}.wpct-row{align-items:flex-start;flex-direction:column;gap:6px}}
	</style><div class="wpct-payment-page"><main class="wpct-wrap"><h1>پرداخت کارت به کارت</h1><p>لطفاً مبلغ سفارش را به حساب زیر واریز کنید. پس از انتقال وجه، رسید را بارگذاری یا توضیحات انتقال را وارد و ثبت نهایی کنید.</p>
	<div class="wpct-row"><span>شماره سفارش</span><strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong></div><div class="wpct-row"><span>مبلغ قابل پرداخت</span><strong class="wpct-total"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong></div><div class="wpct-row"><span>عنوان حساب</span><strong><?php echo esc_html( $snapshot['account_name'] ?? '' ); ?></strong></div><div class="wpct-row"><span>بانک</span><strong><?php echo esc_html( $snapshot['bank_name'] ?? '' ); ?></strong></div><div class="wpct-row"><span>صاحب حساب</span><strong><?php echo esc_html( $snapshot['owner_name'] ?? '' ); ?></strong></div><div class="wpct-row"><span>شماره کارت</span><span><strong class="wpct-value"><?php echo esc_html( $snapshot['card_number'] ); ?></strong> <button type="button" class="wpct-copy" data-copy="<?php echo esc_attr( $snapshot['card_number'] ); ?>">⧉ کپی</button></span></div><?php if ( ! empty( $snapshot['account_number'] ) ) : ?><div class="wpct-row"><span>شماره حساب</span><span><strong class="wpct-value"><?php echo esc_html( $snapshot['account_number'] ); ?></strong> <button type="button" class="wpct-copy" data-copy="<?php echo esc_attr( $snapshot['account_number'] ); ?>">⧉ کپی</button></span></div><?php endif; ?><?php if ( ! empty( $snapshot['iban'] ) ) : ?><div class="wpct-row"><span>شماره شبا</span><span><strong class="wpct-value"><?php echo esc_html( $snapshot['iban'] ); ?></strong> <button type="button" class="wpct-copy" data-copy="<?php echo esc_attr( $snapshot['iban'] ); ?>">⧉ کپی</button></span></div><?php endif; ?><?php if ( ! empty( $snapshot['notes'] ) ) : ?><div class="wpct-note"><?php echo nl2br( esc_html( $snapshot['notes'] ) ); ?></div><?php endif; ?>
	<?php if ( $message ) : ?><div class="wpct-alert wpct-success"><?php echo esc_html( $message ); ?></div><?php endif; ?><?php if ( $error ) : ?><div class="wpct-alert wpct-error"><?php echo esc_html( $error ); ?></div><?php endif; ?>
	<?php if ( $can_submit ) : ?><div class="wpct-timer">زمان باقی‌مانده: <span id="wpct-countdown" data-seconds="<?php echo esc_attr( $remaining ); ?>">--:--</span></div><form class="wpct-form" method="post" enctype="multipart/form-data"><h2>ثبت اطلاعات انتقال وجه</h2><label for="wpct_receipt">تصویر فیش واریزی (اختیاری)</label><label class="wpct-upload" id="wpct-upload-box" for="wpct_receipt"><strong>تصویر فیش خود را اینجا ارسال کنید</strong><span class="wpct-upload-hint">فایل را اینجا رها کنید یا برای انتخاب کلیک کنید</span><span class="wpct-file-name" id="wpct-file-name">هنوز فایلی انتخاب نشده است</span><input id="wpct_receipt" type="file" name="wpct_receipt" accept=".jpg,.jpeg,.png,.webp,.pdf"></label><p class="wpct-muted">فرمت‌های مجاز: JPG، PNG، WEBP و PDF — حداکثر حجم ۵ مگابایت</p><label for="wpct_transfer_text">یا توضیحات انتقال موفق کارت‌به‌کارت</label><textarea id="wpct_transfer_text" name="wpct_transfer_text" placeholder="مثلاً مبلغ ... در تاریخ ... ساعت ... از کارت ... انتقال داده شد."></textarea><?php wp_nonce_field( 'wpct_submit_payment_' . $order_id, 'wpct_payment_nonce' ); ?><button class="wpct-btn" type="submit" name="wpct_submit_payment" value="1">ثبت نهایی پرداخت</button></form><script>(function(){var el=document.getElementById('wpct-countdown');if(!el)return;var left=parseInt(el.getAttribute('data-seconds'),10)||0;function tick(){var m=Math.floor(left/60),s=left%60;el.textContent=String(m).padStart(2,'0')+':'+String(s).padStart(2,'0');if(left<=0){location.reload();return;}left--;setTimeout(tick,1000);}tick();})();var input=document.getElementById('wpct_receipt'),drop=document.getElementById('wpct-upload-box'),fileName=document.getElementById('wpct-file-name');if(input&&drop){input.addEventListener('change',function(){fileName.textContent=input.files&&input.files[0]?input.files[0].name:'هنوز فایلی انتخاب نشده است';});['dragenter','dragover'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.add('wpct-dragover');});});['dragleave','drop'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.remove('wpct-dragover');});});drop.addEventListener('drop',function(e){if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;fileName.textContent=input.files[0].name;}});}</script><form method="post" class="wpct-cancel-form" onsubmit="return confirm('آیا از لغو این پرداخت و بازگشت به تسویه‌حساب مطمئن هستید؟');"><?php wp_nonce_field( 'wpct_cancel_payment_' . $order_id, 'wpct_cancel_nonce' ); ?><button class="wpct-cancel-btn" type="submit" name="wpct_cancel_payment" value="1">لغو پرداخت و انتخاب روش دیگر</button></form>
	<?php elseif ( 'submitted' === $status ) : ?><?php elseif ( 'approved' === $status || $order->is_paid() ) : ?><div class="wpct-alert wpct-success">پرداخت این سفارش تأیید شده است.</div><?php else : ?><div class="wpct-alert wpct-error">مهلت پرداخت این سفارش به پایان رسیده است.</div><?php endif; ?>
	<p><a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">مشاهده سفارش</a></p></main></div>
	<script>(function(){document.querySelectorAll('.wpct-copy').forEach(function(btn){btn.addEventListener('click',function(){var value=btn.getAttribute('data-copy')||'',old=btn.textContent;var done=function(){btn.textContent='کپی شد ✓';setTimeout(function(){btn.textContent=old;},1500);};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(value).then(done);}else{var t=document.createElement('textarea');t.value=value;t.style.position='fixed';t.style.opacity='0';document.body.appendChild(t);t.select();try{document.execCommand('copy');done();}catch(e){}t.remove();}});});})();</script><?php
	get_footer();
	exit;
}

/** WooCommerce gateway class. */
class WPCT_Gateway extends WC_Payment_Gateway {
	public function __construct() {
		$this->id = 'wpct_card_transfer'; $this->method_title = __( 'کارت به کارت', 'wp-card-transfer' );
		$this->method_description = __( 'پرداخت کارت به کارت با نمایش اطلاعات حساب بانکی و تأیید دستی مدیر.', 'wp-card-transfer' );
		$this->has_fields = false; $this->supports = array( 'products' ); $this->init_form_fields(); $this->init_settings();
		$this->title = $this->get_option( 'title', 'کارت به کارت' ); $this->description = $this->get_option( 'description', 'پرداخت از طریق کارت به کارت' ); $this->enabled = $this->get_option( 'enabled', 'no' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}
	public function init_form_fields() { $this->form_fields = array( 'enabled' => array( 'title' => __( 'فعال‌سازی', 'wp-card-transfer' ), 'type' => 'checkbox', 'label' => __( 'فعال‌سازی پرداخت کارت به کارت', 'wp-card-transfer' ), 'default' => 'no' ), 'title' => array( 'title' => __( 'عنوان درگاه', 'wp-card-transfer' ), 'type' => 'text', 'default' => 'کارت به کارت' ), 'description' => array( 'title' => __( 'توضیحات', 'wp-card-transfer' ), 'type' => 'textarea', 'default' => 'پرداخت از طریق کارت به کارت' ) ); }
	public function is_available() { return 'yes' === $this->enabled && parent::is_available() && (bool) self::get_default_account(); }
	public static function get_default_account() {
		$settings = WPCT_Bank_Accounts::get_settings(); $default = $settings['default_bank_account'] ?? '';
		foreach ( WPCT_Bank_Accounts::get_accounts() as $account ) { if ( ! empty( $account['active'] ) && ! empty( $account['id'] ) && (string) $default === (string) $account['id'] ) { return $account; } }
		return false;
	}
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id ); $account = self::get_default_account();
		if ( ! $order || ! $account ) { wc_add_notice( __( 'در حال حاضر حساب بانکی فعالی برای پرداخت تعریف نشده است.', 'wp-card-transfer' ), 'error' ); return array( 'result' => 'failure' ); }
		$snapshot = array( 'account_id' => sanitize_text_field( $account['id'] ), 'account_name' => sanitize_text_field( $account['account_name'] ?? '' ), 'bank_name' => sanitize_text_field( $account['bank_name'] ?? '' ), 'owner_name' => sanitize_text_field( $account['owner_name'] ?? '' ), 'card_number' => preg_replace( '/\D+/', '', $account['card_number'] ?? '' ), 'account_number' => preg_replace( '/\D+/', '', $account['account_number'] ?? '' ), 'iban' => strtoupper( preg_replace( '/\s+/', '', $account['iban'] ?? '' ) ), 'notes' => sanitize_textarea_field( $account['notes'] ?? '' ), 'snapshot_at' => current_time( 'mysql', true ) );
		$order->set_payment_method( $this ); $order->set_status( 'pending', __( 'در انتظار پرداخت کارت به کارت.', 'wp-card-transfer' ) );
		$order->update_meta_data( '_wpct_bank_snapshot', $snapshot ); $order->update_meta_data( '_wpct_payment_status', 'payment_started' ); $order->update_meta_data( '_wpct_payment_page_first_view', 0 ); $order->update_meta_data( '_wpct_submission_count', 0 ); $order->save();
		// Do not empty the cart here. It must remain available if the customer cancels payment.
		wc_reduce_stock_levels( $order_id );
		return array( 'result' => 'success', 'redirect' => add_query_arg( array( 'wpct_pay' => $order->get_id(), 'wpct_key' => $order->get_order_key() ), home_url( '/' ) ) );
	}
}
