<?php
/**
 * First-run guide.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Health;
use Dealroot\Kses;
use Dealroot\Settings;
use Dealroot\Visits;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on the overview until the first lead arrives. Once visits are counted, the overview
 * shows its report above a short list of the steps, which each user can hide.
 */
class Onboarding {

	/**
	 * User meta key of users who hid the steps.
	 */
	const HIDDEN = 'dealroot_hide_first_steps';

	/**
	 * Panel output.
	 *
	 * @param bool $short Only the steps, below the report.
	 */
	public function render( $short = false ) {
		if ( $short && get_user_meta( get_current_user_id(), self::HIDDEN, true ) ) {
			return;
		}

		$integrations = Health::active_integrations();
		$test_url     = self::test_url();
		$telegram     = Settings::get( 'telegram_enabled' ) && Settings::get( 'telegram_token' );
		$webhook      = '' !== Settings::get( 'webhook_url' );
		$scanned      = null !== Form_Scan::last();
		?>
		<section class="dealroot-panel dealroot-onboarding<?php echo $short ? ' dealroot-onboarding--short' : ''; ?>">
			<?php if ( $short ) : ?>
				<div class="dealroot-onboarding__head">
					<h2><?php esc_html_e( 'First steps', 'dealroot' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a href="<?php echo esc_url( Setup_Page::url() ); ?>"><?php esc_html_e( 'Setup assistant', 'dealroot' ); ?></a>
						<?php endif; ?>
						<input type="hidden" name="action" value="dealroot_hide_first_steps">
						<?php wp_nonce_field( 'dealroot_hide_first_steps' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Hide', 'dealroot' ); ?></button>
					</form>
				</div>
			<?php else : ?>
				<h2><?php esc_html_e( 'Get your first tracked lead', 'dealroot' ); ?></h2>
				<p class="dealroot-muted"><?php esc_html_e( 'Dealroot is active. Every form submission from now on is saved here together with how the visitor found you.', 'dealroot' ); ?></p>
				<p class="dealroot-muted"><?php esc_html_e( 'The reports work without any ad account: you see which search engines, social networks, AI assistants and websites bring you enquiries, and which of them become customers.', 'dealroot' ); ?></p>
				<?php $this->visits(); ?>
				<?php if ( current_user_can( 'manage_options' ) && ! Setup_Page::finished() ) : ?>
					<div class="dealroot-onboarding__setup">
						<div>
							<strong><?php esc_html_e( 'Set up in about three minutes', 'dealroot' ); ?></strong>
							<span><?php esc_html_e( 'The assistant finds your forms, checks a test enquiry with you and connects Telegram.', 'dealroot' ); ?></span>
						</div>
						<?php echo wp_kses( Shell::button( __( 'Start setup', 'dealroot' ), Setup_Page::url(), 'primary' ), Kses::screen() ); ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<ol class="dealroot-steps">
				<li class="<?php echo $scanned ? 'is-done' : ''; ?>">
					<strong><?php esc_html_e( 'Your forms', 'dealroot' ); ?></strong>
					<?php if ( $integrations ) : ?>
						<span>
							<?php
							/* translators: %s: list of form plugins. */
							echo esc_html( sprintf( __( 'Connected automatically: %s.', 'dealroot' ), implode( ', ', $integrations ) ) );
							?>
						</span>
					<?php endif; ?>
					<span><?php esc_html_e( 'Scan your site to see every form, the pages it is on, and choose which forms count as leads. Forms built without a form plugin are found too.', 'dealroot' ); ?></span>
					<a class="button<?php echo $scanned ? '' : ' button-primary'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Forms_Page::PAGE ) ); ?>"><?php echo $scanned ? esc_html__( 'Show forms', 'dealroot' ) : esc_html__( 'Scan site', 'dealroot' ); ?></a>
				</li>
				<li>
					<strong><?php esc_html_e( 'Send a test enquiry', 'dealroot' ); ?></strong>
					<span><?php esc_html_e( 'Open your site through the test link, submit one of your forms, then reload this page. The lead should appear with the campaign “setup-check”.', 'dealroot' ); ?></span>
					<a class="button<?php echo $scanned ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $test_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open test link', 'dealroot' ); ?></a>
				</li>
				<li class="<?php echo $telegram || $webhook ? 'is-done' : ''; ?>">
					<strong><?php esc_html_e( 'Get notified', 'dealroot' ); ?></strong>
					<span><?php esc_html_e( 'Receive new leads on Telegram, or forward them to WhatsApp, Slack or your CRM with a webhook.', 'dealroot' ); ?></span>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_PAGE ) ); ?>"><?php esc_html_e( 'Open settings', 'dealroot' ); ?></a>
				</li>
				<li class="<?php echo 'none' !== Settings::get( 'consent_mode' ) ? 'is-done' : ''; ?>">
					<strong><?php esc_html_e( 'Cookie consent', 'dealroot' ); ?></strong>
					<span><?php esc_html_e( 'If your visitors are in the EU or the UK, connect Dealroot to your cookie banner in the settings.', 'dealroot' ); ?></span>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_PAGE . '#dealroot-section-tracking' ) ); ?>"><?php esc_html_e( 'Open settings', 'dealroot' ); ?></a>
				</li>
			</ol>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<p class="dealroot-onboarding__more">
					<a href="<?php echo esc_url( Features_Page::url() ); ?>"><?php esc_html_e( 'See everything Dealroot can do, and switch it on in one click', 'dealroot' ); ?></a>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Address of the site that marks the next enquiry as a test, with the campaign setup-check.
	 *
	 * @return string
	 */
	public static function test_url() {
		return add_query_arg(
			array(
				'utm_source'   => 'dealroot',
				'utm_medium'   => 'test',
				'utm_campaign' => Setup_Page::TEST_CAMPAIGN,
			),
			home_url( '/' )
		);
	}

	/**
	 * A button that opens the site for a test enquiry, with what happens next.
	 */
	public static function test_button() {
		?>
		<p class="dealroot-empty-action">
			<a class="dealroot-button" href="<?php echo esc_url( self::test_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Send a test enquiry', 'dealroot' ); ?></a>
			<span class="dealroot-muted"><?php esc_html_e( 'Opens your site in a new tab. Send any of your forms there, then reload this page.', 'dealroot' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Hides the steps for the current user.
	 */
	public static function handle_hide() {
		check_admin_referer( 'dealroot_hide_first_steps' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to edit leads.', 'dealroot' ), 403 );
		}

		update_user_meta( get_current_user_id(), self::HIDDEN, 1 );

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::PAGE ) );
		exit;
	}

	/**
	 * Whether the tracker runs on the site: visits are counted before the first lead arrives,
	 * so this shows at once whether a cache or an optimization plugin holds the script back.
	 */
	private function visits() {
		if ( ! Settings::get( 'count_visits' ) ) {
			return;
		}

		$visits = Visits::recent( 7 );

		if ( $visits ) {
			?>
			<p class="dealroot-onboarding__check is-ok">
				<?php
				/* translators: %s: number of visits */
				echo esc_html( sprintf( _n( 'Tracking works: %s visit counted in the last 7 days. Visits alone are not leads; a lead appears here when a visitor sends a form.', 'Tracking works: %s visits counted in the last 7 days. Visits alone are not leads; a lead appears here when a visitor sends a form.', $visits, 'dealroot' ), number_format_i18n( $visits ) ) );
				?>
			</p>
			<?php
			return;
		}
		?>
		<p class="dealroot-onboarding__check">
			<?php esc_html_e( 'No visit counted yet. Open your site in a private window and reload this page: the visit is counted at once. If it is not, a caching or optimization plugin may still serve your pages without the Dealroot script; empty its cache.', 'dealroot' ); ?>
		</p>
		<?php
	}
}
