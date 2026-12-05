<?php
/**
 * Setup checks.
 *
 * @package Dealroot
 */

namespace Dealroot;

use Dealroot\Forms\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Detects configurations that silently stop data from being collected,
 * and reports them on the Leads screen and in Tools → Site Health.
 */
class Health {

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'site_status_tests', array( $this, 'site_health_tests' ) );
	}

	/**
	 * Form integrations whose plugin is active.
	 *
	 * @return array Key => label.
	 */
	public static function active_integrations() {
		$active = array();

		foreach ( Registry::integrations() as $class ) {
			if ( $class::is_available() ) {
				$active[ $class::key() ] = $class::label();
			}
		}

		return $active;
	}

	/**
	 * Current problems.
	 *
	 * @return array Key => array( severity, label, description, action_url, action ).
	 */
	public static function issues() {
		$issues   = array();
		$settings = Settings::all();
		$url      = admin_url( 'admin.php?page=dealroot-settings' );

		if ( ! $settings['tracking_enabled'] ) {
			$issues['tracking_off'] = array(
				'severity'    => 'critical',
				'label'       => __( 'Lead source tracking is turned off', 'dealroot' ),
				'description' => __( 'New leads are saved without information about where they came from.', 'dealroot' ),
				'url'         => $url,
			);
		}

		if ( 'wp_consent_api' === $settings['consent_mode'] && ! class_exists( '\WP_CONSENT_API' ) && ! function_exists( 'wp_has_consent' ) && ! Admin\Setup_Page::consent_plugins() ) {
			$issues['consent_api_missing'] = array(
				'severity'    => 'recommended',
				'label'       => __( 'Tracking waits for a cookie banner Dealroot does not find', 'dealroot' ),
				'description' => __( 'Dealroot is set to wait for marketing consent from your cookie banner, but no known banner plugin is active. Unless your banner sets Google Consent Mode, e.g. through Google Tag Manager, visitors are never tracked. Install a banner such as Complianz, CookieYes or Cookiebot, or change the consent setting.', 'dealroot' ),
				'url'         => $url,
			);
		}

		if ( ! self::active_integrations() && '' === trim( $settings['capture_selector'] ) && ! Form_Selection::get()['custom'] ) {
			$issues['no_forms'] = array(
				'severity'    => 'recommended',
				'label'       => __( 'No supported form plugin found', 'dealroot' ),
				'description' => __( 'Scan your site on the Forms screen and tick your forms, so their submissions are saved as leads.', 'dealroot' ),
				'url'         => admin_url( 'admin.php?page=dealroot-forms' ),
				'action'      => __( 'Scan site', 'dealroot' ),
			);
		}

		$ratio = self::untracked_ratio();
		if ( null !== $ratio && $ratio >= 0.6 ) {
			$issues['mostly_untracked'] = array(
				'severity'    => 'recommended',
				'label'       => __( 'Most recent leads have no source', 'dealroot' ),
				/* translators: %s: percentage, e.g. 72%. */
				'description' => sprintf( __( '%s of the leads from the last 30 days were not tracked. Check that your cookie banner passes marketing consent to Dealroot, and that no caching or security plugin blocks the tracking script.', 'dealroot' ), number_format_i18n( $ratio * 100 ) . '%' ),
				'url'         => $url,
			);
		}

		return $issues;
	}

	/**
	 * Share of untracked leads in the last 30 days, or null with fewer than 10 leads.
	 *
	 * @return float|null
	 */
	private static function untracked_ratio() {
		$cached = get_transient( 'dealroot_untracked_ratio' );
		if ( false !== $cached ) {
			return 'none' === $cached ? null : (float) $cached;
		}

		$range = Reports::range( '30d' );
		$all   = Leads::query(
			array(
				'from'     => $range[0],
				'per_page' => 1,
			)
		);
		$ratio = null;

		if ( $all['total'] >= 10 ) {
			$untracked = Leads::query(
				array(
					'from'     => $range[0],
					'column'   => 'channel',
					'value'    => '',
					'per_page' => 1,
				)
			);
			$ratio     = $untracked['total'] / $all['total'];
		}

		set_transient( 'dealroot_untracked_ratio', null === $ratio ? 'none' : (string) $ratio, HOUR_IN_SECONDS );

		return $ratio;
	}

	/**
	 * Registers a Site Health test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public function site_health_tests( $tests ) {
		$tests['direct']['dealroot'] = array(
			'label' => 'Dealroot',
			'test'  => array( $this, 'site_health_result' ),
		);

		return $tests;
	}

	/**
	 * Site Health result: the most severe current issue, or a passing result.
	 *
	 * @return array
	 */
	public function site_health_result() {
		$issues = self::issues();
		$badge  = array(
			'label' => __( 'Lead tracking', 'dealroot' ),
			'color' => 'blue',
		);

		if ( ! $issues ) {
			return array(
				'label'       => __( 'Lead tracking is set up correctly', 'dealroot' ),
				'status'      => 'good',
				'badge'       => $badge,
				'description' => '<p>' . esc_html__( 'Form submissions are saved with their source.', 'dealroot' ) . '</p>',
				'test'        => 'dealroot',
			);
		}

		uasort(
			$issues,
			static function ( $a, $b ) {
				return ( 'critical' === $b['severity'] ) <=> ( 'critical' === $a['severity'] );
			}
		);
		$issue = reset( $issues );

		return array(
			'label'       => $issue['label'],
			'status'      => $issue['severity'],
			'badge'       => $badge,
			'description' => '<p>' . esc_html( $issue['description'] ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( $issue['url'] ) . '">' . esc_html__( 'Open Dealroot settings', 'dealroot' ) . '</a></p>',
			'test'        => 'dealroot',
		);
	}
}
