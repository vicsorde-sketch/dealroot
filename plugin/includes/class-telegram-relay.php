<?php
/**
 * Telegram with one click, through the Dealroot bot.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Instead of creating a bot of their own with @BotFather, the owner clicks "Connect Telegram",
 * presses Start in the Dealroot bot, and is done. Messages then go through Dealroot Cloud,
 * which holds the bot's token and passes them only to the chat that pressed Start; replies and
 * button presses come back to this site exactly as from a bot of its own, so every Telegram
 * feature of Dealroot works the same way.
 *
 * A bot of one's own still works and takes precedence once its token is entered.
 */
class Telegram_Relay {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_ajax_dealroot_telegram_link', array( __CLASS__, 'ajax_link' ) );
		add_action( 'wp_ajax_dealroot_telegram_status', array( __CLASS__, 'ajax_status' ) );
		add_action( 'admin_post_dealroot_telegram_unlink', array( __CLASS__, 'handle_unlink' ) );
	}

	/**
	 * Whether Telegram goes through the Dealroot bot.
	 *
	 * @return bool
	 */
	public static function linked() {
		return ! empty( Settings::get( 'telegram_relay' ) ) && '' === (string) Settings::get( 'telegram_token' ) && '' !== (string) Settings::get( 'telegram_chat_id' );
	}

	/**
	 * A Bot API call to the linked chat.
	 *
	 * @param string $method Method, e.g. sendMessage.
	 * @param array  $params Parameters.
	 * @return array|\WP_Error Result.
	 */
	public static function call( $method, array $params ) {
		$response = Ai::cloud(
			'POST',
			'/v1/telegram/api',
			array(
				'method' => (string) $method,
				'params' => $params,
			),
			15
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'dealroot_telegram', $response->get_error_message() );
		}

		return is_array( $response['result'] ?? null ) ? $response['result'] : array();
	}

	/**
	 * A file someone sent to the bot.
	 *
	 * @param string $file_id   Telegram file ID.
	 * @param int    $max_bytes Largest file accepted.
	 * @return string|\WP_Error Bytes.
	 */
	public static function file( $file_id, $max_bytes ) {
		$response = Ai::cloud( 'POST', '/v1/telegram/file', array( 'file_id' => (string) $file_id ), 40 );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'dealroot_telegram_file', $response->get_error_message() );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The file comes as base64 in JSON.
		$bytes = base64_decode( (string) ( $response['data'] ?? '' ), true );

		if ( false === $bytes || '' === $bytes ) {
			return new \WP_Error( 'dealroot_telegram_file', __( 'The file could not be fetched from Telegram. Please send it again.', 'dealroot' ) );
		}

		return strlen( $bytes ) > $max_bytes ? new \WP_Error( 'dealroot_telegram_file', __( 'This file is too large.', 'dealroot' ) ) : $bytes;
	}

	/**
	 * The link that opens the Dealroot bot with a one-time code.
	 */
	public static function ajax_link() {
		check_ajax_referer( 'dealroot_setup', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$response = Ai::cloud( 'POST', '/v1/telegram/link', array() );

		if ( is_wp_error( $response ) || empty( $response['url'] ) ) {
			wp_send_json_error( array( 'message' => is_wp_error( $response ) ? $response->get_error_message() : __( 'Something went wrong. Please reload the page and try again.', 'dealroot' ) ) );
		}

		wp_send_json_success(
			array(
				'url' => esc_url_raw( (string) $response['url'], array( 'https' ) ),
				'bot' => sanitize_text_field( (string) ( $response['bot'] ?? '' ) ),
			)
		);
	}

	/**
	 * Whether Start was pressed; then the chat is saved, greeted and set up for buttons.
	 */
	public static function ajax_status() {
		check_ajax_referer( 'dealroot_setup', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$response = Ai::cloud( 'POST', '/v1/telegram/status', array() );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		if ( empty( $response['linked'] ) || ! preg_match( '/^-?\d{1,20}$/', (string) ( $response['chat_id'] ?? '' ) ) ) {
			wp_send_json_success( array( 'linked' => false ) );
		}

		// A bot of one's own stops calling this site before the Dealroot bot takes over.
		if ( '' !== (string) Settings::get( 'telegram_token' ) ) {
			Telegram_Bot::disconnect();
		}

		$settings                     = Settings::all();
		$settings['telegram_relay']   = 1;
		$settings['telegram_token']   = '';
		$settings['telegram_chat_id'] = (string) $response['chat_id'];
		$settings['telegram_enabled'] = 1;
		update_option( Settings::OPTION, $settings );

		// Replies and buttons come back through the cloud to this address.
		Telegram_Bot::connect();

		wp_send_json_success(
			array(
				'linked' => true,
				'title'  => sanitize_text_field( (string) ( $response['chat_title'] ?? '' ) ),
			)
		);
	}

	/**
	 * Disconnects the Dealroot bot.
	 */
	public static function handle_unlink() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'dealroot_telegram_unlink' );

		Ai::cloud( 'POST', '/v1/telegram/unlink', array() );

		$settings                     = Settings::all();
		$settings['telegram_relay']   = 0;
		$settings['telegram_chat_id'] = '';
		$settings['telegram_enabled'] = 0;
		update_option( Settings::OPTION, $settings );
		delete_option( Telegram_Bot::OPTION );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Admin\Admin::SETTINGS_PAGE ) );
		exit;
	}

	/**
	 * The button, or the linked chat with the way to disconnect it.
	 */
	public static function box() {
		if ( self::linked() ) {
			?>
			<div class="dealroot-telegram-oneclick is-linked">
				<p>
					<span class="dealroot-telegram-oneclick__ok" aria-hidden="true">✓</span>
					<?php esc_html_e( 'Connected through the Dealroot bot. New leads arrive in your Telegram.', 'dealroot' ); ?>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dealroot_telegram_unlink' ), 'dealroot_telegram_unlink' ) ); ?>"><?php esc_html_e( 'Disconnect', 'dealroot' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		$own = '' !== (string) Settings::get( 'telegram_token' );
		?>
		<div class="dealroot-telegram-oneclick" data-telegram-oneclick>
			<p>
				<button type="button" class="button<?php echo $own ? '' : ' button-primary'; ?>" data-telegram-oneclick-start><?php $own ? esc_html_e( 'Switch to the Dealroot bot', 'dealroot' ) : esc_html_e( 'Connect Telegram', 'dealroot' ); ?></button>
				<span class="dealroot-telegram-oneclick__status" data-telegram-oneclick-status role="status"></span>
			</p>
			<p class="description">
				<?php
				$own
					? esc_html_e( 'Your own bot is connected. To use the Dealroot bot instead, click and press Start in it; your bot is then no longer used.', 'dealroot' )
					: esc_html_e( 'Opens the Dealroot bot in Telegram. Press Start there, and you are connected. No bot of your own needed.', 'dealroot' );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Texts of the button's script.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'dealroot_setup' ),
			'opening'   => __( 'Opening Telegram…', 'dealroot' ),
			'waiting'   => __( 'Press Start in the Dealroot bot. This page connects by itself.', 'dealroot' ),
			/* translators: %s: name of the Telegram chat */
			'connected' => __( 'Connected to %s. A message from the bot is in Telegram.', 'dealroot' ),
			'timeout'   => __( 'No Start from Telegram yet. Click the button again to get a new link.', 'dealroot' ),
			'failed'    => __( 'Something went wrong. Please reload the page and try again.', 'dealroot' ),
		);
	}
}
