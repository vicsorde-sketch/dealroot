<?php
/**
 * A request for a review, once Dealroot has shown what it is worth.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Installer;
use Dealroot\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the site owner for a review on WordPress.org, quietly and at most twice: right after an
 * enquiry from the site is marked as won, or on the overview after two weeks with ten enquiries.
 * Each request is shown on one page view only, and the next one not before a month later.
 */
class Review_Ask {

	const META = 'dealroot_review';

	const SHOWN = 'dealroot_review_shown';

	const URL = 'https://wordpress.org/support/plugin/dealroot/reviews/#new-post';

	/**
	 * Leads that did not come from a visitor's form: a sale there says nothing about Dealroot.
	 */
	const NOT_ENQUIRIES = array( 'manual', 'order', 'woocommerce' );

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_overview_top', array( $this, 'render' ), 5 );
		add_action( 'admin_post_dealroot_review', array( $this, 'handle' ) );
	}

	/**
	 * Whether to ask the current user now.
	 *
	 * @return bool
	 */
	public static function due() {
		if ( ! self::may_ask() || ! self::used_for( 14 ) ) {
			return false;
		}

		$counts = Leads::status_counts();
		$shown  = ! empty( $counts['won'] ) || array_sum( array_diff_key( $counts, array( 'spam' => 0 ) ) ) >= 10;

		/** This filter is documented in includes/admin/class-review-ask.php */
		return (bool) apply_filters( 'dealroot_review_ask', $shown );
	}

	/**
	 * Whether to ask on the page of a lead that was just saved as won.
	 *
	 * @param object $lead Lead.
	 * @return bool
	 */
	public static function due_for( $lead ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether the page follows a save.
		if ( ! isset( $_GET['updated'] ) || 'won' !== $lead->status || in_array( (string) $lead->form_plugin, self::NOT_ENQUIRIES, true ) ) {
			return false;
		}

		if ( ! self::may_ask() || ! self::used_for( 3 ) ) {
			return false;
		}

		/**
		 * Filters whether Dealroot asks for a review, e.g. off under a white label.
		 *
		 * @param bool $shown Whether to ask.
		 */
		return (bool) apply_filters( 'dealroot_review_ask', true );
	}

	/**
	 * Whether the current user may be asked at all: not answered, not asked in the last month,
	 * asked less than twice.
	 *
	 * @return bool
	 */
	private static function may_ask() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$user  = get_current_user_id();
		$state = (string) get_user_meta( $user, self::META, true );

		if ( 'done' === $state || ( is_numeric( $state ) && time() < (int) $state ) ) {
			return false;
		}

		return (int) get_user_meta( $user, self::SHOWN, true ) < 2;
	}

	/**
	 * Whether the first enquiry from the site came in at least so many days ago.
	 *
	 * @param int $days Days.
	 * @return bool
	 */
	private static function used_for( $days ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$first = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_at) FROM %i WHERE form_plugin <> 'manual'", Installer::table() ) );

		return $first && strtotime( $first . ' UTC' ) <= time() - $days * DAY_IN_SECONDS;
	}

	/**
	 * Notes that the request was shown: it is not shown again for a month, and after the second
	 * time never.
	 */
	private static function shown() {
		$user  = get_current_user_id();
		$count = (int) get_user_meta( $user, self::SHOWN, true ) + 1;

		update_user_meta( $user, self::SHOWN, $count );
		update_user_meta( $user, self::META, $count >= 2 ? 'done' : (string) ( time() + 30 * DAY_IN_SECONDS ) );
	}

	/**
	 * The short request on the page of a lead just marked as won.
	 *
	 * @param object $lead Lead.
	 */
	public static function after_sale( $lead ) {
		if ( ! self::due_for( $lead ) ) {
			return;
		}

		self::shown();
		?>
		<div class="dealroot-review-note" role="note">
			<p>
				<?php esc_html_e( 'Congratulations on the sale. If Dealroot helped you follow this enquiry to it, a short review on WordPress.org helps other businesses find it. You need a free WordPress.org account for it.', 'dealroot' ); ?>
			</p>
			<div class="dealroot-review-ask__actions">
				<a class="dealroot-review-note__link" href="<?php echo esc_url( self::URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Write a review', 'dealroot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'dealroot' ); ?></span></a>
				<?php self::button( 'never', __( 'Do not ask again', 'dealroot' ), 'button-link' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The request.
	 */
	public function render() {
		if ( ! self::due() ) {
			return;
		}

		self::shown();

		$counts = Leads::status_counts();
		$won    = (int) ( $counts['won'] ?? 0 );
		?>
		<section class="dealroot-panel dealroot-review-ask" aria-labelledby="dealroot-review-title">
			<h2 id="dealroot-review-title"><?php esc_html_e( 'Does Dealroot help you?', 'dealroot' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					$won
						/* translators: %s: number of won deals */
						? sprintf( _n( 'Dealroot has followed %s enquiry to a sale on your site so far.', 'Dealroot has followed %s enquiries to a sale on your site so far.', $won, 'dealroot' ), number_format_i18n( $won ) )
						: __( 'Dealroot has been saving your enquiries with their source for two weeks now.', 'dealroot' )
				);
				echo ' ';
				esc_html_e( 'A short review on WordPress.org helps other businesses find it, and it helps a small team a lot. You need a free WordPress.org account for it.', 'dealroot' );
				?>
			</p>
			<div class="dealroot-review-ask__actions">
				<?php self::button( 'done', __( 'Write a review', 'dealroot' ), 'button button-primary', true ); ?>
				<?php self::button( 'never', __( 'Do not ask again', 'dealroot' ), 'button-link' ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * One answer.
	 *
	 * @param string $answer done, later or never.
	 * @param string $label  Text.
	 * @param string $classes Classes.
	 * @param bool   $opens  Whether it opens the review form in a new tab.
	 */
	private static function button( $answer, $label, $classes, $opens = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo $opens ? ' target="_blank"' : ''; ?> class="dealroot-review-ask__form">
			<input type="hidden" name="action" value="dealroot_review">
			<input type="hidden" name="answer" value="<?php echo esc_attr( $answer ); ?>">
			<?php wp_nonce_field( 'dealroot_review' ); ?>
			<button type="submit" class="<?php echo esc_attr( $classes ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Stores the answer; "Write a review" goes on to WordPress.org.
	 */
	public function handle() {
		check_admin_referer( 'dealroot_review' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}

		$answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';

		update_user_meta( get_current_user_id(), self::META, 'later' === $answer ? (string) ( time() + 30 * DAY_IN_SECONDS ) : 'done' );

		if ( 'done' === $answer ) {
			wp_redirect( self::URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- WordPress.org, not a user-given address.
			exit;
		}

		$back = wp_get_referer();

		wp_safe_redirect( $back ? remove_query_arg( 'updated', $back ) : admin_url( 'admin.php?page=' . Admin::PAGE ) );
		exit;
	}
}
