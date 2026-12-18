<?php
/**
 * Bank account administration and validation.
 *
 * @package WP_Card_Transfer
 */

defined( 'ABSPATH' ) || exit;

class WPCT_Bank_Accounts {
	const OPTION_KEY = 'wpct_settings';

	/** Register administration hooks. */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_wpct_save_bank_account', array( $this, 'handle_save' ) );
		add_action( 'admin_post_wpct_delete_bank_account', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_wpct_toggle_bank_account', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_wpct_set_default_bank_account', array( $this, 'handle_set_default' ) );
	}

	/** Add submenu under WooCommerce. */
	public function register_menu() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			'woocommerce',
			__( 'حساب‌های بانکی کارت به کارت', 'wp-card-transfer' ),
			__( 'حساب‌های کارت به کارت', 'wp-card-transfer' ),
			'manage_woocommerce',
			'wpct-bank-accounts',
			array( $this, 'render_page' )
		);
	}

	/** Get normalized plugin settings. */
	public static function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/** Get all bank accounts. */
	public static function get_accounts() {
		$settings = self::get_settings();
		$accounts = isset( $settings['bank_accounts'] ) && is_array( $settings['bank_accounts'] ) ? $settings['bank_accounts'] : array();
		return $accounts;
	}

	/** Save bank accounts while preserving unrelated settings. */
	private static function save_accounts( $accounts, $default_id ) {
		$settings = self::get_settings();
		$settings['bank_accounts'] = array_values( $accounts );
		$settings['default_bank_account'] = $default_id;
		update_option( self::OPTION_KEY, $settings, false );
	}

	/** Handle add/update form submission. */
	public function handle_save() {
		$this->authorize_request( 'wpct_save_bank_account' );

		$name       = isset( $_POST['account_name'] ) ? sanitize_text_field( wp_unslash( $_POST['account_name'] ) ) : '';
		$bank       = isset( $_POST['bank_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bank_name'] ) ) : '';
		$owner      = isset( $_POST['owner_name'] ) ? sanitize_text_field( wp_unslash( $_POST['owner_name'] ) ) : '';
		$card       = isset( $_POST['card_number'] ) ? preg_replace( '/\D+/', '', wp_unslash( $_POST['card_number'] ) ) : '';
		$account_no = isset( $_POST['account_number'] ) ? preg_replace( '/\D+/', '', wp_unslash( $_POST['account_number'] ) ) : '';
		$iban       = isset( $_POST['iban'] ) ? strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['iban'] ) ) ) ) : '';
		$notes      = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		$edit_id    = isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '';

		$errors = array();
		if ( '' === $name ) {
			$errors[] = 'عنوان حساب الزامی است.';
		}
		if ( ! self::is_valid_iranian_card( $card ) ) {
			$errors[] = 'شماره کارت باید ۱۶ رقم معتبر و دارای رقم کنترل صحیح باشد.';
		}
		if ( ! self::is_valid_iranian_iban( $iban ) ) {
			$errors[] = 'شماره شبا باید با IR شروع شود و checksum معتبر داشته باشد.';
		}
		if ( '' !== $account_no && ( strlen( $account_no ) < 5 || strlen( $account_no ) > 30 ) ) {
			$errors[] = 'شماره حساب باید بین ۵ تا ۳۰ رقم باشد.';
		}
		if ( $errors ) {
			$this->redirect_with_notice( 'error', implode( ' ', $errors ), $edit_id );
		}

		$accounts = self::get_accounts();
		$found    = false;
		$id       = $edit_id ? $edit_id : wp_generate_uuid4();
		$new      = array(
			'id'             => $id,
			'account_name'   => $name,
			'bank_name'      => $bank,
			'owner_name'     => $owner,
			'card_number'    => $card,
			'account_number' => $account_no,
			'iban'           => $iban,
			'notes'          => $notes,
			'active'         => true,
			'created_at'     => current_time( 'mysql', true ),
		);

		foreach ( $accounts as $index => $existing ) {
			if ( isset( $existing['id'] ) && hash_equals( (string) $existing['id'], (string) $id ) ) {
				$new['active']     = ! empty( $existing['active'] );
				$new['created_at'] = isset( $existing['created_at'] ) ? $existing['created_at'] : $new['created_at'];
				$accounts[ $index ] = $new;
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			$accounts[] = $new;
		}

		$settings  = self::get_settings();
		$default   = isset( $settings['default_bank_account'] ) ? $settings['default_bank_account'] : '';
		$default   = $default ? $default : $id;
		self::save_accounts( $accounts, $default );
		$this->redirect_with_notice( 'success', $found ? 'اطلاعات حساب بانکی ویرایش شد.' : 'حساب بانکی جدید با موفقیت اضافه شد.' );
	}

	/** Handle account deletion. */
	public function handle_delete() {
		$this->authorize_request( 'wpct_delete_bank_account' );
		$id       = isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '';
		$accounts = self::get_accounts();
		$accounts = array_values( array_filter( $accounts, function( $account ) use ( $id ) {
			return empty( $account['id'] ) || ! hash_equals( (string) $account['id'], (string) $id );
		} ) );
		$settings = self::get_settings();
		$default  = isset( $settings['default_bank_account'] ) ? $settings['default_bank_account'] : '';
		if ( $default === $id ) {
			$default = '';
			foreach ( $accounts as $account ) {
				if ( ! empty( $account['active'] ) ) {
					$default = $account['id'];
					break;
				}
			}
		}
		self::save_accounts( $accounts, $default );
		$this->redirect_with_notice( 'success', 'حساب بانکی حذف شد.' );
	}

	/** Toggle account availability. */
	public function handle_toggle() {
		$this->authorize_request( 'wpct_toggle_bank_account' );
		$id       = isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '';
		$accounts = self::get_accounts();
		$settings = self::get_settings();
		$default  = isset( $settings['default_bank_account'] ) ? $settings['default_bank_account'] : '';
		foreach ( $accounts as &$account ) {
			if ( isset( $account['id'] ) && hash_equals( (string) $account['id'], (string) $id ) ) {
				$account['active'] = empty( $account['active'] );
				if ( ! $account['active'] && $default === $id ) {
					$default = '';
				}
				break;
			}
		}
		unset( $account );
		self::save_accounts( $accounts, $default );
		$this->redirect_with_notice( 'success', 'وضعیت حساب بانکی تغییر کرد.' );
	}

	/** Set an active account as default. */
	public function handle_set_default() {
		$this->authorize_request( 'wpct_set_default_bank_account' );
		$id       = isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '';
		$valid    = false;
		foreach ( self::get_accounts() as $account ) {
			if ( isset( $account['id'] ) && $account['id'] === $id && ! empty( $account['active'] ) ) {
				$valid = true;
				break;
			}
		}
		if ( ! $valid ) {
			$this->redirect_with_notice( 'error', 'فقط یک حساب فعال می‌تواند حساب پیش‌فرض باشد.' );
		}
		self::save_accounts( self::get_accounts(), $id );
		$this->redirect_with_notice( 'success', 'حساب پیش‌فرض تغییر کرد.' );
	}

	/** Verify capability and nonce for admin actions. */
	private function authorize_request( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'شما اجازه انجام این عملیات را ندارید.', 'wp-card-transfer' ), 403 );
		}
		check_admin_referer( $action );
	}

	/** Redirect with a one-time admin notice. */
	private function redirect_with_notice( $type, $message, $edit_id = '' ) {
		$url = add_query_arg(
			array(
				'page'        => 'wpct-bank-accounts',
				'wpct_notice' => $type,
				'wpct_msg'    => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		if ( $edit_id ) {
			$url = add_query_arg( 'edit', rawurlencode( $edit_id ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** Iranian bank card checksum (Luhn). */
	public static function is_valid_iranian_card( $card ) {
		if ( ! preg_match( '/^\d{16}$/', $card ) || preg_match( '/^(\d)\1{15}$/', $card ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 16; $i++ ) {
			$digit = (int) $card[ $i ];
			if ( 0 === $i % 2 ) {
				$digit *= 2;
				if ( $digit > 9 ) {
					$digit -= 9;
				}
			}
			$sum += $digit;
		}
		return 0 === $sum % 10;
	}

	/** Iranian IBAN validation using ISO 13616 MOD-97. */
	public static function is_valid_iranian_iban( $iban ) {
		if ( ! preg_match( '/^IR\d{24}$/', $iban ) ) {
			return false;
		}
		$rearranged = substr( $iban, 4 ) . '1827' . substr( $iban, 2, 2 );
		$remainder  = '0';
		for ( $i = 0; $i < strlen( $rearranged ); $i++ ) {
			$remainder = (string) ( ( (int) $remainder * 10 + (int) $rearranged[ $i ] ) % 97 );
		}
		return '1' === $remainder;
	}

	/** Render the bank account management screen. */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$accounts = self::get_accounts();
		$settings = self::get_settings();
		$default  = isset( $settings['default_bank_account'] ) ? $settings['default_bank_account'] : '';
		$edit_id  = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		$editing  = null;
		foreach ( $accounts as $account ) {
			if ( $edit_id && isset( $account['id'] ) && hash_equals( (string) $account['id'], (string) $edit_id ) ) {
				$editing = $account;
				break;
			}
		}
		?>
		<div class="wrap wpct-admin-wrap">
			<h1><?php esc_html_e( 'مدیریت حساب‌های بانکی کارت به کارت', 'wp-card-transfer' ); ?></h1>
			<p><?php esc_html_e( 'حساب‌های مقصد پرداخت را مدیریت کنید. اطلاعات هر سفارش در زمان ثبت به‌صورت snapshot ذخیره خواهد شد.', 'wp-card-transfer' ); ?></p>
			<?php if ( isset( $_GET['wpct_notice'], $_GET['wpct_msg'] ) ) : ?>
				<div class="notice notice-<?php echo 'success' === sanitize_key( wp_unslash( $_GET['wpct_notice'] ) ) ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['wpct_msg'] ) ) ) ); ?></p></div>
			<?php endif; ?>
			<div class="card" style="max-width:900px;padding:20px;margin-top:20px;">
				<h2><?php echo $editing ? esc_html__( 'ویرایش حساب بانکی', 'wp-card-transfer' ) : esc_html__( 'افزودن حساب بانکی جدید', 'wp-card-transfer' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="wpct_save_bank_account">
					<input type="hidden" name="account_id" value="<?php echo esc_attr( $editing['id'] ?? '' ); ?>">
					<?php wp_nonce_field( 'wpct_save_bank_account' ); ?>
					<table class="form-table" role="presentation"><tbody>
						<tr><th><label for="wpct-account-name">عنوان حساب *</label></th><td><input class="regular-text" id="wpct-account-name" name="account_name" required value="<?php echo esc_attr( $editing['account_name'] ?? '' ); ?>" placeholder="مثلاً حساب اصلی فروشگاه"></td></tr>
						<tr><th><label for="wpct-bank-name">نام بانک</label></th><td><input class="regular-text" id="wpct-bank-name" name="bank_name" value="<?php echo esc_attr( $editing['bank_name'] ?? '' ); ?>"></td></tr>
						<tr><th><label for="wpct-owner-name">نام صاحب حساب</label></th><td><input class="regular-text" id="wpct-owner-name" name="owner_name" value="<?php echo esc_attr( $editing['owner_name'] ?? '' ); ?>"></td></tr>
						<tr><th><label for="wpct-card-number">شماره کارت *</label></th><td><input class="regular-text" id="wpct-card-number" name="card_number" inputmode="numeric" maxlength="19" required value="<?php echo esc_attr( $editing['card_number'] ?? '' ); ?>"><p class="description">۱۶ رقم؛ اعتبارسنجی رقم کنترل کارت انجام می‌شود.</p></td></tr>
						<tr><th><label for="wpct-account-number">شماره حساب</label></th><td><input class="regular-text" id="wpct-account-number" name="account_number" inputmode="numeric" value="<?php echo esc_attr( $editing['account_number'] ?? '' ); ?>"></td></tr>
						<tr><th><label for="wpct-iban">شماره شبا *</label></th><td><input class="regular-text" id="wpct-iban" name="iban" maxlength="26" required value="<?php echo esc_attr( $editing['iban'] ?? '' ); ?>" placeholder="IRxxxxxxxxxxxxxxxxxxxxxxxx"><p class="description">IR به‌علاوه ۲۴ رقم؛ اعتبارسنجی MOD-97 انجام می‌شود.</p></td></tr>
						<tr><th><label for="wpct-notes">توضیحات</label></th><td><textarea class="large-text" rows="3" id="wpct-notes" name="notes"><?php echo esc_textarea( $editing['notes'] ?? '' ); ?></textarea></td></tr>
					</tbody></table>
					<?php submit_button( $editing ? 'ذخیره تغییرات' : 'افزودن حساب بانکی' ); ?>
					<?php if ( $editing ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wpct-bank-accounts' ) ); ?>">انصراف</a><?php endif; ?>
				</form>
			</div>
			<h2 style="margin-top:30px;">حساب‌های ثبت‌شده</h2>
			<table class="widefat striped" style="max-width:1200px;"><thead><tr><th>عنوان</th><th>بانک / صاحب حساب</th><th>شماره کارت</th><th>شبا</th><th>وضعیت</th><th>پیش‌فرض</th><th>عملیات</th></tr></thead><tbody>
			<?php if ( empty( $accounts ) ) : ?><tr><td colspan="7">هنوز حساب بانکی ثبت نشده است.</td></tr><?php else : foreach ( $accounts as $account ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $account['account_name'] ?? '' ); ?></strong></td>
					<td><?php echo esc_html( trim( ( $account['bank_name'] ?? '' ) . ' / ' . ( $account['owner_name'] ?? '' ), ' /' ) ); ?></td>
					<td dir="ltr"><?php echo esc_html( $account['card_number'] ?? '' ); ?></td>
					<td dir="ltr"><?php echo esc_html( $account['iban'] ?? '' ); ?></td>
					<td><?php echo ! empty( $account['active'] ) ? '<span style="color:green">فعال</span>' : '<span style="color:#b32d2e">غیرفعال</span>'; ?></td>
					<td><?php echo ( $default && isset( $account['id'] ) && $default === $account['id'] ) ? '★ پیش‌فرض' : '—'; ?></td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => 'wpct-bank-accounts', 'edit' => $account['id'] ), admin_url( 'admin.php' ) ) ); ?>">ویرایش</a>
						<?php $this->action_form( 'wpct_toggle_bank_account', $account['id'], ! empty( $account['active'] ) ? 'غیرفعال‌سازی' : 'فعال‌سازی' ); ?>
						<?php if ( ! empty( $account['active'] ) && $default !== $account['id'] ) : $this->action_form( 'wpct_set_default_bank_account', $account['id'], 'انتخاب پیش‌فرض' ); endif; ?>
						<?php $this->action_form( 'wpct_delete_bank_account', $account['id'], 'حذف', true ); ?>
					</td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody></table>
			<p class="description" style="margin-top:12px;">حذف یا ویرایش حساب بانکی، snapshot اطلاعات ذخیره‌شده در سفارش‌های قبلی را تغییر نمی‌دهد.</p>
		</div>
		<?php
	}

	/** Render a protected row action form. */
	private function action_form( $action, $id, $label, $confirm = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:2px;" <?php echo $confirm ? 'onsubmit="return confirm(\'از حذف این حساب مطمئن هستید؟\');"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="account_id" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="button button-small"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
