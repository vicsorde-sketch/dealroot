<?php
/**
 * Live screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Attribution;
use Dealroot\Devices;
use Dealroot\Geo;
use Dealroot\Installer;
use Dealroot\Live;
use Dealroot\Settings;
use Dealroot\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Who is on the site right now: a map with a point per city, the visitors with their page and
 * where they came from, and what happens as it happens. The screen asks for news every few
 * seconds.
 */
class Live_Page {

	const PAGE = 'dealroot-live';

	/**
	 * Seconds between two updates of the screen.
	 */
	const REFRESH = 1;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_ajax_dealroot_live', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_dealroot_live_count', array( $this, 'ajax_count' ) );
		add_action( 'wp_ajax_dealroot_live_nonce', array( $this, 'ajax_nonce' ) );
		add_action( 'wp_ajax_dealroot_live_push', array( $this, 'ajax_push' ) );
	}

	/**
	 * Data for the script of the screen.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'dealroot_live' ),
			'refresh'   => self::REFRESH * 1000,
			'pushes'    => Live::pushes(),
			'strings'   => array(
				'now'          => __( 'on your site now', 'dealroot' ),
				'nobody'       => __( 'Nobody is on your site right now. Visitors appear here the moment they open a page.', 'dealroot' ),
				'look'         => __( 'Open your site to see how it looks', 'dealroot' ),
				'site'         => home_url( '/' ),
				'filling'      => __( 'Filling in a form', 'dealroot' ),
				'ads'          => __( 'From ads', 'dealroot' ),
				'mobile'       => __( 'On a smartphone', 'dealroot' ),
				'someone'      => __( 'Someone', 'dealroot' ),
				/* translators: %s: city or country */
				'from'         => __( 'Someone from %s', 'dealroot' ),
				/* translators: 1: visitor, e.g. "Someone from Hamburg", 2: way they came, 3: page title */
				'arrived'      => __( '%1$s came from %2$s to “%3$s”', 'dealroot' ),
				/* translators: 1: visitor, 2: page title */
				'opened'       => __( '%1$s opened “%2$s”', 'dealroot' ),
				/* translators: 1: visitor, 2: page title */
				'moved'        => __( '%1$s is looking at “%2$s”', 'dealroot' ),
				/* translators: 1: visitor, 2: form name */
				'fills'        => __( '%1$s is filling in “%2$s”', 'dealroot' ),
				/* translators: 1: visitor, 2: form name */
				'sent'         => __( '%1$s sent “%2$s”', 'dealroot' ),
				/* translators: 1: name of the lead, 2: form name */
				'lead'         => __( 'New lead: %1$s sent “%2$s”', 'dealroot' ),
				/* translators: %s: visitor */
				'left'         => __( '%s left the site', 'dealroot' ),
				'nothing'      => __( 'What visitors do appears here while this screen is open.', 'dealroot' ),
				/* translators: %d: minutes */
				'minutes'      => __( '%d min', 'dealroot' ),
				'justNow'      => __( 'just now', 'dealroot' ),
				/* translators: %d: number of pages seen */
				'pages'        => __( 'pages seen: %d', 'dealroot' ),
				'offline'      => __( 'The connection was lost. Trying again…', 'dealroot' ),
				'openLead'     => __( 'Open lead', 'dealroot' ),
				'send'         => __( 'Send a message', 'dealroot' ),
				/* translators: 1: message, 2: visitor */
				'pushed'       => __( 'You sent “%1$s” to %2$s', 'dealroot' ),
				/* translators: 1: visitor, 2: message */
				'saw'          => __( '%1$s saw “%2$s”', 'dealroot' ),
				/* translators: 1: visitor, 2: message */
				'clicked'      => __( '%1$s clicked “%2$s”', 'dealroot' ),
				'sawShort'     => __( 'Saw', 'dealroot' ),
				'clickedShort' => __( 'Clicked', 'dealroot' ),
				'notSent'      => __( 'The message could not be sent. The visitor may have left.', 'dealroot' ),
				'reading'      => __( 'Reading', 'dealroot' ),
				'you'          => __( 'You', 'dealroot' ),
				'youTitle'     => __( 'You are logged in to WordPress in this browser tab: this is your own visit.', 'dealroot' ),
				/* translators: %s: name of a part of the page, e.g. "Wedding" */
				'section'      => __( 'Part of the page: %s', 'dealroot' ),
				/* translators: 1: visitor, 2: name of a part of the page */
				'scrolled'     => __( '%1$s went to “%2$s”', 'dealroot' ),
				'writing'      => __( 'Filling in a form', 'dealroot' ),
				'done'         => __( 'Sent a form', 'dealroot' ),
				'away'         => __( 'Tab hidden or closed', 'dealroot' ),
				/* translators: %s: time, e.g. "3:42" */
				'onSite'       => __( 'On the site for %s', 'dealroot' ),
				/* translators: %s: time, e.g. "0:12" */
				'onPage'       => __( 'on this page for %s', 'dealroot' ),
				/* translators: %s: titles of the pages seen before, newest first */
				'before'       => __( 'Before: %s', 'dealroot' ),
			),
			'mapLabels' => array(
				'visits' => __( 'Visitors now', 'dealroot' ),
				'leads'  => __( 'Filling in a form', 'dealroot' ),
				'won'    => __( 'Sent a form', 'dealroot' ),
			),
		);
	}

	/**
	 * Page output.
	 */
	public function render() {
		Shell::open(
			'live',
			__( 'Live', 'dealroot' ),
			array(
				'description' => __( 'Who is on your site right now, where they came from, and the forms they are filling in.', 'dealroot' ),
			)
		);

		if ( ! Live::enabled() ) {
			?>
			<section class="dealroot-panel dealroot-live__off">
				<h2><?php esc_html_e( 'The live view is turned off', 'dealroot' ); ?></h2>
				<p class="dealroot-muted"><?php esc_html_e( 'Turn it on to see who is on your site right now. Pages report that they are open every 45 to 90 seconds, and every few seconds while you watch this screen; nothing that is typed is sent, and the data is removed after ten minutes.', 'dealroot' ); ?></p>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_PAGE . '#dealroot-section-tracking' ) ); ?>"><?php esc_html_e( 'Open settings', 'dealroot' ); ?></a>
				<?php endif; ?>
			</section>
			<?php
			Shell::close();
			return;
		}

		$labels = self::script_data()['mapLabels'];
		?>
		<div class="dealroot-live" data-dealroot-live>
			<section class="dealroot-panel dealroot-live__now" aria-live="polite">
				<div class="dealroot-live__count">
					<span class="dealroot-live__pulse" aria-hidden="true"></span>
					<strong data-live-count>0</strong>
					<span data-live-now></span>
				</div>
				<dl class="dealroot-live__facts">
					<div><dt><?php esc_html_e( 'Filling in a form', 'dealroot' ); ?></dt><dd data-live-filling>0</dd></div>
					<div><dt><?php esc_html_e( 'From ads', 'dealroot' ); ?></dt><dd data-live-ads>0</dd></div>
					<div><dt><?php esc_html_e( 'On a smartphone', 'dealroot' ); ?></dt><dd data-live-mobile>0</dd></div>
				</dl>
			</section>

			<section class="dealroot-panel dealroot-live__visitors" aria-labelledby="dealroot-live-visitors">
				<h2 id="dealroot-live-visitors"><?php esc_html_e( 'On the site', 'dealroot' ); ?></h2>
				<ul class="dealroot-live__list" data-live-list></ul>
				<p class="dealroot-muted dealroot-live__empty" data-live-empty hidden></p>
			</section>

			<div class="dealroot-live__grid">
				<section class="dealroot-panel dealroot-map dealroot-map--live" aria-labelledby="dealroot-map-title">
					<div class="dealroot-section__head">
						<h2 id="dealroot-map-title"><?php esc_html_e( 'Where they are', 'dealroot' ); ?></h2>
						<nav class="dealroot-segmented dealroot-segmented--small dealroot-map__zoom" aria-label="<?php esc_attr_e( 'Map area', 'dealroot' ); ?>">
							<button type="button" class="is-active" aria-pressed="true" data-zoom="main"><?php esc_html_e( 'Most visitors', 'dealroot' ); ?></button>
							<button type="button" aria-pressed="false" data-zoom="world"><?php esc_html_e( 'World', 'dealroot' ); ?></button>
						</nav>
					</div>
					<div class="dealroot-map__canvas" data-dealroot-map="[]" data-live data-labels="<?php echo esc_attr( (string) wp_json_encode( $labels ) ); ?>">
						<p class="dealroot-muted"><?php esc_html_e( 'Loading the map…', 'dealroot' ); ?></p>
					</div>
					<p class="dealroot-muted dealroot-map__note"><?php esc_html_e( 'Places come from the internet connection and are often a town or two off, on mobile networks sometimes further. Leads that give a postcode or town are placed by it.', 'dealroot' ); ?></p>
				</section>

				<section class="dealroot-panel dealroot-live__feed" aria-labelledby="dealroot-live-feed">
					<h2 id="dealroot-live-feed"><?php esc_html_e( 'What is happening', 'dealroot' ); ?></h2>
					<ol class="dealroot-live__events" data-live-events></ol>
				</section>
			</div>
		</div>
		<?php
		Shell::close();
	}

	/**
	 * How many visitors are on the site now, for the number next to "Live" in the menu.
	 */
	public function ajax_count() {
		check_ajax_referer( 'dealroot_live_count', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		wp_send_json_success( Live::count() );
	}

	/**
	 * A new nonce for a live screen that stayed open longer than its nonce lives, e.g. overnight.
	 * It only reads, so the logged-in user with access is enough.
	 */
	public function ajax_nonce() {
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'dealroot_live' ) ) );
	}

	/**
	 * The visitors on the site now and the leads of the last quarter of an hour.
	 */
	public function ajax() {
		check_ajax_referer( 'dealroot_live', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		Live::watch();

		$now      = time();
		$visitors = array();

		foreach ( Live::current() as $row ) {
			$country = Geo::code( $row->country );
			$point   = Geo::point( $row->lat, $row->lon );

			/**
			 * Filters what the live screen gets about a visitor, e.g. that a recording runs.
			 *
			 * @param array  $visitor Visitor as the screen shows it.
			 * @param object $row     Row of the live table.
			 */
			$visitors[] = (array) apply_filters(
				'dealroot_live_visitor',
				array(
					'id'      => (string) $row->ref,
					'nudge'   => (string) $row->nudge,
					'nudged'  => (string) $row->nudge_state,
					'page'    => (string) $row->page,
					'title'   => '' !== $row->title ? html_entity_decode( (string) $row->title, ENT_QUOTES, 'UTF-8' ) : (string) $row->page,
					'staff'   => ! empty( $row->staff ),
					'section' => isset( $row->section ) ? html_entity_decode( (string) $row->section, ENT_QUOTES, 'UTF-8' ) : '',
					'form'    => (string) $row->form,
					'state'   => (string) $row->state,
					'pages'   => (int) $row->pages,
					'since'   => max( 0, $now - (int) strtotime( $row->started . ' UTC' ) ),
					'seen'    => max( 0, $now - (int) strtotime( $row->updated . ' UTC' ) ),
					'onPage'  => isset( $row->opened ) && $row->opened > '2001' ? max( 0, $now - (int) strtotime( $row->opened . ' UTC' ) ) : -1,
					'channel' => (string) $row->channel,
					'way'     => '(direct)' === $row->source || '' === $row->source ? Attribution::channel_label( $row->channel ) : Sources::label( $row->source ),
					'paid'    => in_array( $row->channel, Sources::PAID_CHANNELS, true ),
					'device'  => (string) $row->device,
					'look'    => Devices::look( (string) $row->device, (string) ( $row->model ?? '' ) ),
					'kind'    => '' !== (string) ( $row->model ?? '' ) ? (string) $row->model : Devices::type_label( (string) $row->device ),
					'browser' => Devices::browser_label( (string) $row->browser ),
					'c'       => $country,
					'city'    => (string) $row->city,
					'place'   => Geo::place( $country, (string) $row->city ),
					'where'   => '' !== $row->city ? (string) $row->city : Geo::country_name( $country ),
					'lat'     => $point[0],
					'lon'     => $point[1],
				),
				$row
			);
		}

		wp_send_json_success(
			array(
				'visitors' => $visitors,
				'leads'    => self::recent_leads(),
			)
		);
	}

	/**
	 * Sends a message to a visitor, shown on their next sign within a few seconds.
	 */
	public function ajax_push() {
		check_ajax_referer( 'dealroot_live', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$ref  = isset( $_POST['visitor'] ) ? sanitize_key( wp_unslash( $_POST['visitor'] ) ) : '';
		$push = isset( $_POST['push'] ) ? sanitize_key( wp_unslash( $_POST['push'] ) ) : '';

		if ( ! Live::push( $ref, $push ) ) {
			wp_send_json_error( null, 400 );
		}

		wp_send_json_success();
	}

	/**
	 * Leads of the last 15 minutes.
	 *
	 * @return array[]
	 */
	private static function recent_leads() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, name, email, form_name, country, city FROM %i WHERE status <> 'spam' AND created_at >= %s ORDER BY id DESC LIMIT 20",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS )
			)
		);

		$leads = array();
		foreach ( (array) $rows as $row ) {
			$leads[] = array(
				'id'    => (int) $row->id,
				'name'  => '' !== $row->name ? (string) $row->name : (string) $row->email,
				'form'  => (string) $row->form_name,
				'place' => Geo::place( (string) $row->country, (string) $row->city ),
				'since' => max( 0, time() - (int) strtotime( $row->created_at . ' UTC' ) ),
				'url'   => Shell::url( Admin::PAGE, array( 'lead' => (int) $row->id ) ),
			);
		}

		return $leads;
	}
}
