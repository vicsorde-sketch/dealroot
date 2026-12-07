<?php
/**
 * A check of the site's time zone against the one of the person looking at Dealroot.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Many sites keep the time zone WordPress starts with, UTC, so "today" in Dealroot begins at
 * midnight in London rather than where the business is. When the browser of an administrator
 * is in another time zone, the overview offers to set the site's time zone to it in one click,
 * or to keep it as it is.
 */
class Time_Zone_Check {

	const META = 'dealroot_time_zone_kept';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_overview_top', array( $this, 'render' ), 4 );
		add_action( 'admin_post_dealroot_time_zone', array( $this, 'handle' ) );
	}

	/**
	 * Whether the site uses no real time zone: UTC, or a fixed offset chosen in the settings.
	 *
	 * @return bool
	 */
	private static function unset_zone() {
		$zone = (string) get_option( 'timezone_string' );

		return '' === $zone || 'UTC' === $zone || 0 === strpos( $zone, 'Etc/' );
	}

	/**
	 * The offer, hidden until the browser shows that its time zone differs.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) || ! self::unset_zone() || get_user_meta( get_current_user_id(), self::META, true ) ) {
			return;
		}

		$offset = (int) wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) ) / 60;
		$site   = wp_timezone_string();
		?>
		<section class="dealroot-panel dealroot-time-zone" id="dealroot-time-zone" data-offset="<?php echo esc_attr( (string) $offset ); ?>" hidden>
			<h2><?php esc_html_e( 'Your site runs on another clock', 'dealroot' ); ?></h2>
			<p>
				<?php
				/* translators: 1: time zone of the site, e.g. UTC, 2: time zone of the browser, e.g. Europe/Berlin, 3: local time when the day starts on the site, e.g. 01:00 */
				$text = __( 'The time zone of this site is %1$s, but you seem to be in %2$s. So "today" in Dealroot, and in your emails and reports, starts at %3$s your time.', 'dealroot' );
				echo esc_html( sprintf( $text, $site, '{zone}', '{start}' ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dealroot-time-zone__actions">
				<input type="hidden" name="action" value="dealroot_time_zone">
				<input type="hidden" name="zone" value="">
				<?php wp_nonce_field( 'dealroot_time_zone' ); ?>
				<button type="submit" name="answer" value="use" class="button button-primary">
					<?php
					/* translators: %s: time zone, e.g. Europe/Berlin */
					echo esc_html( sprintf( __( 'Use %s for the site', 'dealroot' ), '{zone}' ) );
					?>
				</button>
				<button type="submit" name="answer" value="keep" class="button-link">
					<?php
					/* translators: %s: time zone of the site, e.g. UTC */
					echo esc_html( sprintf( __( 'Keep %s', 'dealroot' ), $site ) );
					?>
				</button>
			</form>
		</section>
		<?php
		wp_print_inline_script_tag(
			'( function () {
				var box = document.getElementById( "dealroot-time-zone" );
				var zone = window.Intl && Intl.DateTimeFormat().resolvedOptions().timeZone;
				if ( ! box || ! zone ) {
					return;
				}
				var site = parseInt( box.getAttribute( "data-offset" ), 10 );
				if ( -new Date().getTimezoneOffset() === site ) {
					return;
				}
				var start = new Date();
				start.setUTCHours( 0, 0, 0, 0 );
				start = new Date( start.getTime() - site * 60000 );
				var time = start.toLocaleTimeString( [], { hour: "2-digit", minute: "2-digit" } );
				box.querySelectorAll( "p, button" ).forEach( function ( node ) {
					node.textContent = node.textContent.split( "{zone}" ).join( zone ).split( "{start}" ).join( time );
				} );
				box.querySelector( "input[name=zone]" ).value = zone;
				box.hidden = false;
			} )();'
		);
	}

	/**
	 * Sets the time zone, or remembers that the user keeps the one of the site.
	 */
	public function handle() {
		check_admin_referer( 'dealroot_time_zone' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the time zone.', 'dealroot' ), 403 );
		}

		$answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';
		$zone   = isset( $_POST['zone'] ) ? sanitize_text_field( wp_unslash( $_POST['zone'] ) ) : '';

		if ( 'use' === $answer && in_array( $zone, timezone_identifiers_list(), true ) ) {
			update_option( 'timezone_string', $zone );
			update_option( 'gmt_offset', '' );
		} else {
			update_user_meta( get_current_user_id(), self::META, 1 );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::PAGE ) );
		exit;
	}
}
