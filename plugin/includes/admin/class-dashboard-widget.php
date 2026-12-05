<?php
/**
 * WordPress dashboard widget.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Leads;
use Dealroot\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Leads of the last seven days on the WordPress dashboard.
 */
class Dashboard_Widget {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
	}

	/**
	 * Adds the widget for users who can see leads.
	 */
	public function add() {
		if ( ! current_user_can( Admin::capability() ) ) {
			return;
		}

		wp_add_dashboard_widget( 'dealroot_dashboard', __( 'Leads – last 7 days', 'dealroot' ), array( $this, 'render' ) );
	}

	/**
	 * Widget output.
	 */
	public function render() {
		$breakdown = Reports::breakdown( '7d', 'channel', 'first' );
		$totals    = Reports::totals( $breakdown );
		$latest    = Leads::query( array( 'per_page' => 5 ) )['items'];
		?>
		<div class="dealroot-widget">
			<ul class="dealroot-widget__totals">
				<li><strong><?php echo esc_html( number_format_i18n( $totals['leads'] ) ); ?></strong> <?php esc_html_e( 'Leads', 'dealroot' ); ?></li>
				<li><strong><?php echo esc_html( number_format_i18n( $totals['won'] ) ); ?></strong> <?php esc_html_e( 'Won', 'dealroot' ); ?></li>
				<li><strong><span<?php echo array_sum( $totals['revenue'] ) > 0 ? ' class="dealroot-underline"' : ''; ?>><?php echo esc_html( Format::money_list( $totals['revenue'] ) ); ?></span></strong> <?php esc_html_e( 'Revenue', 'dealroot' ); ?></li>
				<li><strong><?php echo esc_html( number_format_i18n( (int) ( $totals['clicks']['_total'] ?? 0 ) ) ); ?></strong> <?php esc_html_e( 'Calls and chats', 'dealroot' ); ?></li>
			</ul>

			<?php if ( $breakdown ) : ?>
				<h3><?php esc_html_e( 'Top channels', 'dealroot' ); ?></h3>
				<ul class="dealroot-widget__list">
					<?php foreach ( array_slice( $breakdown, 0, 3, true ) as $channel => $row ) : ?>
						<li>
							<span class="dealroot-channel dealroot-channel--<?php echo esc_attr( '' !== (string) $channel ? (string) $channel : 'none' ); ?>"><?php echo esc_html( Reports::label( 'channel', (string) $channel ) ); ?></span>
							<span><?php echo esc_html( number_format_i18n( $row['leads'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( $latest ) : ?>
				<h3><?php esc_html_e( 'Latest leads', 'dealroot' ); ?></h3>
				<ul class="dealroot-widget__list">
					<?php foreach ( $latest as $lead ) : ?>
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE . '&lead=' . (int) $lead->id ) ); ?>"><?php echo esc_html( '' !== $lead->name ? $lead->name : ( '' !== $lead->email ? $lead->email : __( '(no name)', 'dealroot' ) ) ); ?></a>
							<span class="dealroot-muted"><?php echo esc_html( Reports::label( 'channel', $lead->channel ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="dealroot-muted"><?php esc_html_e( 'No leads yet. They appear here as soon as someone submits one of your forms.', 'dealroot' ); ?></p>
			<?php endif; ?>

			<p class="dealroot-widget__footer"><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE . '&period=7d' ) ); ?>"><?php esc_html_e( 'Open the overview', 'dealroot' ); ?></a></p>
		</div>
		<?php
	}
}
