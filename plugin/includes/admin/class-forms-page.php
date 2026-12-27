<?php
/**
 * Forms screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Form_Discovery;
use Dealroot\Form_Selection;
use Dealroot\Forms\Jotform;
use Dealroot\Forms\Registry;
use Dealroot\Leads;
use Dealroot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the forms found on the site and which of them count as leads.
 */
class Forms_Page {

	const PAGE = 'dealroot-forms';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_post_dealroot_save_forms', array( $this, 'handle_save' ) );
		add_action( 'admin_post_dealroot_add_form', array( $this, 'handle_add' ) );
		add_action( 'wp_ajax_dealroot_form_scan', array( $this, 'ajax_scan' ) );
	}

	/**
	 * Script data for the scan.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'dealroot_form_scan' ),
			'urls'     => Form_Scan::targets(),
			'manual'   => self::manual_selectors(),
			'outdated' => Form_Scan::outdated(),
			/* translators: 1: number of the page being scanned, 2: number of pages */
			'updating' => __( 'Updating the list for this version of Dealroot: looking at page %1$s of %2$s…', 'dealroot' ),
			'picked'   => array_values( wp_list_pluck( Form_Selection::get()['custom'], 'selector' ) ),
			'declined' => array_slice( Form_Selection::get()['declined'], 0, 100 ),
			'home'     => home_url( '/' ),
			'ownPage'  => __( 'Enter the address of a page on this site.', 'dealroot' ),
			'done'     => add_query_arg(
				array(
					'page'    => self::PAGE,
					'scanned' => 1,
				),
				admin_url( 'admin.php' )
			),
			/* translators: 1: number of the page being scanned, 2: number of pages */
			'progress' => __( 'Looking at page %1$s of %2$s…', 'dealroot' ),
			'saving'   => __( 'Saving the result…', 'dealroot' ),
			'failed'   => __( 'Your pages could not be opened from this browser. If the site is in maintenance mode or protected by a password, turn that off for a moment and try again.', 'dealroot' ),
			'error'    => __( 'The result could not be saved. Please reload the page and try again.', 'dealroot' ),
		);
	}

	/**
	 * Forms of the last scan in short: name, type, whether they are saved as leads and the
	 * first page they are on. Embedded forms whose submissions never reach the site are left out.
	 *
	 * @return array<int, array{name: string, type: string, on: bool, page: string}>
	 */
	public static function summary() {
		$scan = Form_Scan::last();

		if ( ! $scan ) {
			return array();
		}

		$selection = Form_Selection::get();
		$saved     = wp_list_pluck( $selection['custom'], 'name', 'selector' );
		$plugins   = Form_Scan::plugin_classes();
		$out       = array();

		foreach ( ( new self() )->rows( $scan ) as $form ) {
			$name = (string) $form['name'];

			switch ( $form['kind'] ) {
				case 'plugin':
					$on   = ! in_array( $form['key'], $selection['excluded'], true );
					$type = isset( $plugins[ $form['plugin'] ] ) ? $plugins[ $form['plugin'] ]::label() : (string) $form['plugin'];
					$name = '' !== $name ? $name : '#' . $form['id'];
					break;

				case 'custom':
					$picked = isset( $saved[ $form['selector'] ] );
					$on     = $picked || ( ! in_array( $form['selector'], $selection['declined'], true ) && '' === $form['tag'] );
					$name   = $picked && '' !== (string) $saved[ $form['selector'] ] ? (string) $saved[ $form['selector'] ] : $name;
					$type   = 'newsletter' === $form['tag'] ? __( 'Newsletter sign-up', 'dealroot' ) : __( 'Form without a form plugin', 'dealroot' );
					break;

				case 'embed':
					if ( '' === $form['plugin'] ) {
						continue 2;
					}
					$on   = ! in_array( $form['key'], $selection['excluded'], true );
					$type = (string) $form['provider'];
					break;

				case 'auto':
					$on   = true;
					$type = isset( $plugins[ $form['plugin'] ] ) ? $plugins[ $form['plugin'] ]::label() : (string) $form['plugin'];
					break;

				case 'coded':
					$on   = true;
					$type = __( 'Always saved', 'dealroot' );
					break;

				default:
					continue 2;
			}

			$out[] = array(
				'name' => '' !== $name ? $name : __( 'Form', 'dealroot' ),
				'type' => $type,
				'on'   => $on,
				'page' => ! empty( $form['pages'][0]['url'] ) ? (string) $form['pages'][0]['url'] : '',
			);
		}

		return $out;
	}

	/**
	 * Stores the result of a scan.
	 */
	public function ajax_scan() {
		check_ajax_referer( 'dealroot_form_scan', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$raw  = isset( $_POST['results'] ) ? wp_unslash( $_POST['results'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every value is checked in Form_Scan::store().
		$data = is_string( $raw ) && strlen( $raw ) <= 1048576 ? json_decode( $raw, true ) : null;

		if ( ! is_array( $data ) ) {
			wp_send_json_error( null, 400 );
		}

		$merge = ! empty( $_POST['merge'] );
		$scan  = Form_Scan::store( $data, $merge );

		Form_Selection::pick_found( $scan['forms'] );

		if ( $merge && isset( $_POST['page'] ) ) {
			Form_Scan::add_page( sanitize_url( wp_unslash( $_POST['page'] ) ) );
		}

		wp_send_json_success( array( 'forms' => count( $scan['forms'] ) ) );
	}

	/**
	 * Selectors from the "Other forms" setting.
	 *
	 * @return string[]
	 */
	private static function manual_selectors() {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'capture_selector' ) ) ), 'strlen' ) );
	}

	/**
	 * Adds a form by its ID or selector, e.g. one in a pop-up that the scan does not find.
	 */
	public function handle_add() {
		check_admin_referer( 'dealroot_add_form' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}

		$selector = Form_Selection::from_input( isset( $_POST['selector'] ) ? sanitize_text_field( wp_unslash( $_POST['selector'] ) ) : '' );
		$name     = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 191 ) : '';
		$args     = array( 'page' => self::PAGE );

		if ( '' === $selector ) {
			$args['invalid'] = 1;
		} else {
			Form_Selection::add( $selector, $name );
			$args['added'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Moves the leads and form figures of a renamed form to its new name, so the reports go on
	 * without a break.
	 *
	 * @param string $from Name before.
	 * @param string $to   New name.
	 */
	private static function rename( $from, $to ) {
		global $wpdb;

		$from = trim( $from );
		$to   = mb_substr( trim( $to ), 0, 191 );

		if ( '' === $from || '' === $to || $from === $to ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET form_name = %s, form_id = %s WHERE form_plugin = 'html' AND ( form_id = %s OR form_name = %s )",
				\Dealroot\Installer::table(),
				$to,
				mb_substr( sanitize_title( $to ), 0, 64 ),
				mb_substr( sanitize_title( $from ), 0, 64 ),
				$from
			)
		);
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET form = %s WHERE form = %s', \Dealroot\Installer::forms_table(), $to, $from ) );
		// phpcs:enable
	}

	/**
	 * Saves which forms count as leads.
	 */
	public function handle_save() {
		check_admin_referer( 'dealroot_save_forms' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}

		$listed  = isset( $_POST['listed'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['listed'] ) ) : array();
		$checked = isset( $_POST['capture'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['capture'] ) ) : array();
		$rows    = isset( $_POST['custom'] ) ? (array) wp_unslash( $_POST['custom'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below and in Form_Selection::save().
		$current = Form_Selection::get();

		// Forms that were not on the screen keep their setting.
		$excluded = array_merge( array_diff( $current['excluded'], $listed ), array_diff( $listed, $checked ) );
		$custom   = array();
		$declined = $current['declined'];

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$selector = Form_Selection::sanitize_selector( (string) ( $row['selector'] ?? '' ) );

			if ( '' === $selector ) {
				continue;
			}

			if ( empty( $row['on'] ) ) {
				$declined[] = $selector;
				continue;
			}

			$declined = array_diff( $declined, array( $selector ) );
			$custom[] = array(
				'selector' => $selector,
				'name'     => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			);

			// A form given another name keeps its leads under the new one.
			self::rename( sanitize_text_field( (string) ( $row['was'] ?? '' ) ), sanitize_text_field( (string) ( $row['name'] ?? '' ) ) );
		}

		Form_Selection::save( $excluded, $custom, $declined );

		// Forms that were not on the screen keep their microphone setting.
		if ( isset( $_POST['voice_listed'] ) ) {
			$shown = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['voice_listed'] ) );
			$on    = isset( $_POST['voice'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['voice'] ) ) : array();

			\Dealroot\Voice_Form::exclude( array_merge( array_diff( \Dealroot\Voice_Form::excluded(), $shown ), array_diff( $shown, $on ) ) );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => self::PAGE,
					'saved' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Page output.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$scan  = Form_Scan::last();
		$added = (bool) Form_Selection::get()['custom'];

		Shell::open(
			'forms',
			__( 'Forms', 'dealroot' ),
			array(
				'description' => __( 'Dealroot looks at the pages of your site like a visitor and lists every form it finds, with the pages it is on. Ticked forms are saved as leads.', 'dealroot' ),
				'class'       => 'dealroot-forms-page',
			)
		);
		?>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved. Only the ticked forms are saved as leads from now on.', 'dealroot' ); ?></p></div>
		<?php elseif ( isset( $_GET['added'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Added. Its submissions are saved as leads from now on. Send a test enquiry and check that it appears under All leads.', 'dealroot' ); ?></p></div>
		<?php elseif ( isset( $_GET['invalid'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'That is not a form ID or CSS selector. For <form id="contact-form">, enter contact-form.', 'dealroot' ); ?></p></div>
		<?php elseif ( isset( $_GET['scanned'], $_GET['one'] ) && $scan ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'The page was scanned. The forms on it are in the list now.', 'dealroot' ); ?></p></div>
		<?php elseif ( isset( $_GET['scanned'] ) && $scan ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Scan finished. Untick the forms that are not enquiries, for example a newsletter sign-up, and save.', 'dealroot' ); ?></p></div>
		<?php endif; ?>

		<?php
		$this->scan_box( $scan );

		if ( $scan || $added || Form_Discovery::all() ) {
			$this->table(
				$scan ? $scan : array(
					'time'   => 0,
					'pages'  => 0,
					'failed' => 0,
					'forms'  => array(),
				)
			);
		}

		$this->add_box();
		?>

		<p class="dealroot-muted dealroot-forms-page__note"><?php echo esc_html( Settings::get( 'found_forms' ) ? __( 'Forms that only appear after a click, in a pop-up, with a full cart or for logged-in users may be missing from the scan. Dealroot saves them anyway as soon as a visitor sends one, and lists them here. Forms of supported form plugins are saved as leads unless you untick them here.', 'dealroot' ) : __( 'Forms that only appear after a click, in a pop-up or for logged-in users may be missing from the scan. Add them by their ID above. Forms of supported form plugins are saved as leads anyway, unless you untick them here.', 'dealroot' ) ); ?></p>
		<?php
		Shell::close();
	}

	/**
	 * Scan button with progress.
	 *
	 * @param array|null $scan Last scan.
	 */
	private function scan_box( $scan ) {
		?>
		<div class="dealroot-panel dealroot-scan<?php echo $scan ? '' : ' dealroot-scan--empty'; ?>">
			<?php if ( ! $scan ) : ?>
				<h2><?php esc_html_e( 'Find the forms on your site', 'dealroot' ); ?></h2>
				<p><?php esc_html_e( 'Takes about a minute. Nothing on your site changes until you save the list.', 'dealroot' ); ?></p>
				<p><button type="button" class="button button-primary button-hero" id="dealroot-scan"><?php esc_html_e( 'Scan site', 'dealroot' ); ?></button></p>
			<?php else : ?>
				<p class="dealroot-scan__meta">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: date and time, 2: number of pages */
							_n( 'Last scan: %1$s, %2$s page.', 'Last scan: %1$s, %2$s pages.', (int) $scan['pages'], 'dealroot' ),
							\Dealroot\Clock::date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $scan['time'] ),
							number_format_i18n( (int) $scan['pages'] )
						)
					);
					?>
					<?php if ( (int) $scan['failed'] > 0 ) : ?>
						<span class="dealroot-muted">
							<?php
							/* translators: %s: number of pages */
							echo esc_html( sprintf( _n( '%s page could not be opened.', '%s pages could not be opened.', (int) $scan['failed'], 'dealroot' ), number_format_i18n( (int) $scan['failed'] ) ) );
							?>
						</span>
					<?php endif; ?>
				</p>
				<span class="dealroot-scan__actions"><button type="button" class="button" id="dealroot-scan"><?php esc_html_e( 'Scan again', 'dealroot' ); ?></button></span>
			<?php endif; ?>
				<div class="dealroot-scan__page">
					<label for="dealroot-scan-url"><?php esc_html_e( 'Scan one more page', 'dealroot' ); ?></label>
					<span class="dealroot-inline">
						<input type="url" id="dealroot-scan-url" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/…' ) ); ?>">
						<button type="button" class="button" id="dealroot-scan-page"><?php esc_html_e( 'Scan page', 'dealroot' ); ?></button>
					</span>
					<p class="description"><?php esc_html_e( 'For a form on a page the scan does not open, such as one product of your shop.', 'dealroot' ); ?></p>
				</div>
			<div class="dealroot-scan__progress" hidden>
				<progress max="100" value="0"></progress>
				<span class="dealroot-scan__status" role="status" aria-live="polite"></span>
			</div>
			<div class="notice notice-error inline dealroot-scan__error" hidden><p></p></div>
		</div>
		<?php
	}

	/**
	 * Adding a form by hand.
	 */
	private function add_box() {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dealroot-panel dealroot-add-form">
			<input type="hidden" name="action" value="dealroot_add_form">
			<?php wp_nonce_field( 'dealroot_add_form' ); ?>
			<h2><?php esc_html_e( 'Add a form by hand', 'dealroot' ); ?></h2>
			<p class="dealroot-muted"><?php esc_html_e( 'For a form the scan does not find, for example in a pop-up. Enter the ID from its form tag, or a CSS selector of the form or of the pop-up around it.', 'dealroot' ); ?></p>
			<div class="dealroot-add-form__fields">
				<p>
					<label for="dealroot-add-selector"><?php esc_html_e( 'Form ID or CSS selector', 'dealroot' ); ?></label>
					<input type="text" id="dealroot-add-selector" name="selector" class="regular-text code" placeholder="contact-form" required maxlength="300" autocomplete="off" spellcheck="false">
				</p>
				<p>
					<label for="dealroot-add-name"><?php esc_html_e( 'Name in the reports', 'dealroot' ); ?></label>
					<input type="text" id="dealroot-add-name" name="name" class="regular-text" maxlength="191" placeholder="<?php esc_attr_e( 'Order request', 'dealroot' ); ?>">
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add form', 'dealroot' ); ?></button></p>
			</div>
		</form>
		<?php
	}

	/**
	 * Found forms with their settings.
	 *
	 * @param array $scan Last scan.
	 */
	private function table( array $scan ) {
		$rows      = $this->rows( $scan );
		$selection = Form_Selection::get();
		$counts    = Leads::counts_by_form();
		$plugins   = Form_Scan::plugin_classes();

		if ( ! $rows ) {
			echo '<p class="dealroot-empty">' . esc_html__( 'No forms were found on the pages that were scanned.', 'dealroot' ) . '</p>';
			return;
		}
		// Where the microphone of spoken enquiries shows, when that is on.
		$voice = \Dealroot\Voice_Form::configured();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dealroot-panel">
			<input type="hidden" name="action" value="dealroot_save_forms">
			<?php wp_nonce_field( 'dealroot_save_forms' ); ?>

			<div class="dealroot-table-scroll">
			<table class="dealroot-forms-list">
				<thead>
					<tr>
						<td class="check-column"><label class="screen-reader-text" for="dealroot-forms-all"><?php esc_html_e( 'Select all', 'dealroot' ); ?></label><input type="checkbox" id="dealroot-forms-all"></td>
						<th scope="col"><?php esc_html_e( 'Form', 'dealroot' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Type', 'dealroot' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Found on', 'dealroot' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Leads', 'dealroot' ); ?></th>
						<?php if ( $voice ) : ?>
							<th scope="col" class="dealroot-forms-list__voice"><?php esc_html_e( 'Microphone', 'dealroot' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $index => $form ) : ?>
						<tr class="dealroot-forms-list__<?php echo esc_attr( $form['kind'] ); ?>">
							<?php $this->row( $index, $form, $selection, $counts, $plugins, $voice ); ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>

			<p class="dealroot-forms-page__save"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'dealroot' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * One table row.
	 *
	 * @param int   $index     Row number.
	 * @param array $form      Form.
	 * @param array $selection Stored selection.
	 * @param array $counts    Leads per form.
	 * @param array $plugins   Plugin key => integration class.
	 * @param bool  $voice     Whether to show the switch for the microphone.
	 */
	private function row( $index, array $form, array $selection, array $counts, array $plugins, $voice = false ) {
		$field = 'dealroot-form-' . $index;
		$leads = null;

		switch ( $form['kind'] ) {
			case 'plugin':
				$leads = $counts[ $form['key'] ] ?? 0;
				?>
				<th scope="row" class="check-column">
					<input type="hidden" name="listed[]" value="<?php echo esc_attr( $form['key'] ); ?>">
					<input type="checkbox" class="dealroot-switch" id="<?php echo esc_attr( $field ); ?>" name="capture[]" value="<?php echo esc_attr( $form['key'] ); ?>"<?php checked( ! in_array( $form['key'], $selection['excluded'], true ) ); ?>>
				</th>
				<td><label for="<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( '' !== $form['name'] ? $form['name'] : '#' . $form['id'] ); ?></strong></label></td>
				<td><span class="dealroot-kind"><?php echo esc_html( isset( $plugins[ $form['plugin'] ] ) ? $plugins[ $form['plugin'] ]::label() : $form['plugin'] ); ?></span></td>
				<?php
				break;

			case 'custom':
				$saved  = wp_list_pluck( $selection['custom'], 'name', 'selector' );
				$picked = isset( $saved[ $form['selector'] ] );
				$on     = $picked || ( ! in_array( $form['selector'], $selection['declined'], true ) && '' === $form['tag'] );
				$name   = $picked && '' !== (string) $saved[ $form['selector'] ] ? (string) $saved[ $form['selector'] ] : $form['name'];
				$leads  = $counts[ 'html:' . sanitize_title( $name ) ] ?? 0;
				?>
				<th scope="row" class="check-column">
					<input type="hidden" name="custom[<?php echo (int) $index; ?>][selector]" value="<?php echo esc_attr( $form['selector'] ); ?>">
					<input type="checkbox" class="dealroot-switch" id="<?php echo esc_attr( $field ); ?>" name="custom[<?php echo (int) $index; ?>][on]" value="1"<?php checked( $on ); ?>>
				</th>
				<td>
					<label class="screen-reader-text" for="<?php echo esc_attr( $field ); ?>-name"><?php esc_html_e( 'Name in the reports', 'dealroot' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $field ); ?>-name" class="regular-text" name="custom[<?php echo (int) $index; ?>][name]" value="<?php echo esc_attr( $name ); ?>" maxlength="191">
					<input type="hidden" name="custom[<?php echo (int) $index; ?>][was]" value="<?php echo esc_attr( $name ); ?>">
					<code class="dealroot-forms-list__selector"><?php echo esc_html( $form['selector'] ); ?></code>
				</td>
				<td>
					<span class="dealroot-kind"><?php echo esc_html( 'newsletter' === $form['tag'] ? __( 'Newsletter sign-up', 'dealroot' ) : __( 'Form without a form plugin', 'dealroot' ) ); ?></span>
				</td>
				<?php
				break;

			case 'auto':
				$leads = self::count_prefix( $counts, $form['plugin'] . ':' );
				?>
				<th scope="row" class="check-column"><input type="checkbox" class="dealroot-switch" checked disabled aria-label="<?php esc_attr_e( 'Always saved', 'dealroot' ); ?>"></th>
				<td><strong><?php echo esc_html( $form['name'] ); ?></strong></td>
				<td>
					<span class="dealroot-kind"><?php echo esc_html( isset( $plugins[ $form['plugin'] ] ) ? $plugins[ $form['plugin'] ]::label() : $form['plugin'] ); ?></span>
					<span class="description"><?php esc_html_e( 'Saved by the integration. This page builder does not show which form it is, so it cannot be switched off here.', 'dealroot' ); ?></span>
				</td>
				<?php
				break;

			case 'embed':
				if ( '' === $form['plugin'] ) {
					$this->embed_cells( $form, false );
					break;
				}

				$leads = self::count_prefix( $counts, $form['plugin'] . ':' );
				?>
				<th scope="row" class="check-column">
					<input type="hidden" name="listed[]" value="<?php echo esc_attr( $form['key'] ); ?>">
					<input type="checkbox" class="dealroot-switch" id="<?php echo esc_attr( $field ); ?>" name="capture[]" value="<?php echo esc_attr( $form['key'] ); ?>"<?php checked( ! in_array( $form['key'], $selection['excluded'], true ) ); ?>>
				</th>
				<?php
				$this->embed_cells( $form, true );
				break;

			case 'coded':
				$leads = $counts[ 'html:' . sanitize_title( $form['name'] ) ] ?? 0;
				?>
				<th scope="row" class="check-column"><input type="checkbox" class="dealroot-switch" checked disabled aria-label="<?php esc_attr_e( 'Always saved', 'dealroot' ); ?>"></th>
				<td><strong><?php echo esc_html( $form['name'] ); ?></strong></td>
				<td>
					<span class="dealroot-kind"><?php esc_html_e( 'Always saved', 'dealroot' ); ?></span>
					<span class="description">
						<?php
						if ( 'attribute' === ( $form['via'] ?? '' ) ) {
							echo wp_kses( __( 'Marked with <code>data-dealroot</code> in your theme. To stop saving it, remove the attribute there.', 'dealroot' ), array( 'code' => array() ) );
						} else {
							esc_html_e( 'Listed in the settings under Forms → Other forms. To stop saving it, remove it there and scan again.', 'dealroot' );
						}
						?>
					</span>
				</td>
				<?php
				break;

			default:
				return;
		}
		?>
		<td><?php $this->pages( $form ); ?></td>
		<td class="num"><?php echo null === $leads ? '—' : esc_html( number_format_i18n( $leads ) ); ?></td>
		<?php
		if ( $voice ) {
			$this->voice_cell( $index, $form );
		}
	}

	/**
	 * The switch for the microphone of a form that can be told apart on the page.
	 *
	 * @param int   $index Row number.
	 * @param array $form  Form.
	 */
	private function voice_cell( $index, array $form ) {
		$key = \Dealroot\Voice_Form::form_key( $form );

		if ( '' === $key ) {
			echo '<td class="dealroot-forms-list__voice"></td>';
			return;
		}

		$field = 'dealroot-voice-' . $index;
		?>
		<td class="dealroot-forms-list__voice">
			<input type="hidden" name="voice_listed[]" value="<?php echo esc_attr( $key ); ?>">
			<label class="screen-reader-text" for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Speak instead of typing', 'dealroot' ); ?></label>
			<input type="checkbox" class="dealroot-switch" id="<?php echo esc_attr( $field ); ?>" name="voice[]" value="<?php echo esc_attr( $key ); ?>"<?php checked( ! in_array( $key, \Dealroot\Voice_Form::excluded(), true ) ); ?>>
		</td>
		<?php
	}

	/**
	 * Name and type of an embedded form.
	 *
	 * @param array $form     Form.
	 * @param bool  $captured Whether its submissions reach the site.
	 */
	private function embed_cells( array $form, $captured ) {
		if ( ! $captured ) {
			echo '<th scope="row" class="check-column"></th>';
		}
		?>
		<td><strong><?php echo esc_html( $form['name'] ); ?></strong></td>
		<td>
			<?php
			/* translators: %s: name of a service such as Calendly */
			echo '<span class="dealroot-kind">' . esc_html( sprintf( __( 'Embedded from %s', 'dealroot' ), $form['provider'] ) ) . '</span>';

			if ( ! $captured ) {
				$note = __( 'It runs on the service’s own servers and does not tell your site about submissions, so Dealroot cannot save them.', 'dealroot' );
			} elseif ( in_array( $form['plugin'], array( 'typeform', 'calendly' ), true ) || ( Jotform::KEY === $form['plugin'] && ! Jotform::is_connected() ) ) {
				/* translators: %s: name of a service such as Calendly */
				$note = sprintf( __( '%s tells your site that a visitor sent the form or booked, but not the answers: the lead shows where the visitor came from, without name or email.', 'dealroot' ), $form['provider'] );
			} else {
				$note = __( 'Saved with the visitor’s answers when the form is sent.', 'dealroot' );
			}
			?>
			<span class="description"><?php echo esc_html( $note ); ?></span>
			<?php
			if ( $captured && Jotform::KEY === $form['plugin'] ) {
				$this->jotform_setup();
			}
			?>
		</td>
		<?php
	}

	/**
	 * How the answers get from Jotform to the site.
	 */
	private function jotform_setup() {
		?>
		<details class="dealroot-embed-setup">
			<summary><?php echo esc_html( Jotform::is_connected() ? __( 'Connect another form', 'dealroot' ) : __( 'Save the answers too', 'dealroot' ) ); ?></summary>
			<ol>
				<li><?php echo wp_kses( __( 'Open the form in Jotform and go to <strong>Settings → Integrations → WebHooks</strong>.', 'dealroot' ), array( 'strong' => array() ) ); ?></li>
				<li>
					<label for="dealroot-jotform-url"><?php echo wp_kses( __( 'Put this address in the field instead of http:// and click <strong>Complete Integration</strong>:', 'dealroot' ), array( 'strong' => array() ) ); ?></label>
					<input type="text" id="dealroot-jotform-url" class="large-text code" value="<?php echo esc_url( Jotform::url() ); ?>" readonly>
				</li>
				<li><?php esc_html_e( 'Send the form once from your website. The lead appears with the answers and the source of the visit.', 'dealroot' ); ?></li>
			</ol>
			<p class="description"><?php esc_html_e( 'Keep the address to yourself: whoever knows it can add leads.', 'dealroot' ); ?></p>
		</details>
		<?php
	}

	/**
	 * Leads of all forms of one form plugin or service.
	 *
	 * @param array  $counts Leads per form key.
	 * @param string $prefix Plugin key followed by a colon.
	 * @return int
	 */
	private static function count_prefix( array $counts, $prefix ) {
		$total = 0;

		foreach ( $counts as $key => $count ) {
			if ( 0 === strpos( (string) $key, $prefix ) ) {
				$total += (int) $count;
			}
		}

		return $total;
	}

	/**
	 * Links to the pages a form is on.
	 *
	 * @param array $form Form.
	 */
	private function pages( array $form ) {
		if ( ! empty( $form['found'] ) ) {
			$sent  = $form['found'];
			$count = max( 1, (int) $sent['count'] );
			$label = '' !== (string) $sent['title'] ? (string) $sent['title'] : (string) wp_parse_url( (string) $sent['url'], PHP_URL_PATH );

			/* translators: %s: number of times */
			echo esc_html( sprintf( _n( 'Sent %s time by a visitor, not found by the scan:', 'Sent %s times by visitors, not found by the scan:', $count, 'dealroot' ), number_format_i18n( $count ) ) ) . ' ';

			if ( '' !== (string) $sent['url'] ) {
				echo '<a href="' . esc_url( (string) $sent['url'] ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $label ? $label : (string) $sent['url'] ) . '</a>';
			}
			return;
		}

		if ( ! $form['pages'] ) {
			echo '<span class="dealroot-muted">' . esc_html(
				'custom' === $form['kind']
					? __( 'Not found by the scan. Forms in pop-ups often are not; their submissions are saved anyway. To see the page here, scan it above.', 'dealroot' )
					: __( 'Not found in the last scan', 'dealroot' )
			) . '</span>';
			return;
		}

		$links = array();
		foreach ( array_slice( $form['pages'], 0, 3 ) as $page ) {
			$label   = '' !== $page['title'] ? $page['title'] : (string) wp_parse_url( $page['url'], PHP_URL_PATH );
			$links[] = '<a href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
		}

		$more = count( $form['pages'] ) - 3;
		if ( $more > 0 ) {
			/* translators: %s: number of further pages */
			$links[] = esc_html( sprintf( _n( 'and %s more page', 'and %s more pages', $more, 'dealroot' ), number_format_i18n( $more ) ) );
		}

		echo wp_kses(
			implode( ', ', $links ),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		);
	}

	/**
	 * Forms from the scan, plus picked or switched off forms the scan did not find, so they
	 * can still be changed.
	 *
	 * @param array $scan Last scan.
	 * @return array
	 */
	private function rows( array $scan ) {
		$order     = array(
			'plugin' => 0,
			'custom' => 1,
			'coded'  => 2,
			'auto'   => 3,
			'embed'  => 4,
		);
		$selection = Form_Selection::get();
		$manual    = self::manual_selectors();
		$rows      = array();

		foreach ( $scan['forms'] as $form ) {
			$via = (string) ( $form['via'] ?? '' );

			// A scan of an earlier version did not record why a form is always saved; the screen
			// scans again by itself, and the form is listed with its reason then.
			if ( 'coded' === $form['kind'] && '' === $via ) {
				continue;
			}

			// A form found through a selector that was removed from the settings since the scan
			// can be switched on or off like any other.
			if ( 'coded' === $form['kind'] && 'attribute' !== $via && ! in_array( $via, $manual, true ) ) {
				if ( '' === (string) ( $form['selector'] ?? '' ) ) {
					continue;
				}
				$form['kind'] = 'custom';
				$form['key']  = 'custom:' . $form['selector'];
			}

			if ( ! isset( $rows[ $form['key'] ] ) ) {
				$rows[ $form['key'] ] = $form;
			}
		}

		// Forms that visitors sent and the scan did not find.
		foreach ( Form_Discovery::all() as $selector => $sent ) {
			$key = 'custom:' . $selector;

			if ( ! isset( $rows[ $key ] ) && Form_Discovery::is_valid( $selector ) ) {
				$rows[ $key ] = self::missing_row(
					'custom',
					$key,
					(string) $sent['name'],
					array(
						'selector' => (string) $selector,
						'tag'      => ! empty( $sent['newsletter'] ) ? 'newsletter' : 'found',
						'found'    => $sent,
					)
				);
			}
		}

		$rows  = array_values( $rows );
		$found = wp_list_pluck( $rows, 'key' );

		foreach ( $selection['custom'] as $form ) {
			if ( ! in_array( 'custom:' . $form['selector'], $found, true ) ) {
				$rows[] = self::missing_row( 'custom', 'custom:' . $form['selector'], (string) $form['name'], array( 'selector' => (string) $form['selector'] ) );
			}
		}

		$plugins = Form_Scan::plugin_classes();

		foreach ( $selection['excluded'] as $key ) {
			if ( ! in_array( $key, $found, true ) ) {
				list( $plugin, $id ) = explode( ':', $key, 2 );

				if ( isset( Registry::EMBEDS[ $plugin ] ) ) {
					$rows[] = self::missing_row(
						'embed',
						$key,
						Registry::EMBEDS[ $plugin ],
						array(
							'plugin'   => $plugin,
							'provider' => Registry::EMBEDS[ $plugin ],
						)
					);
					continue;
				}

				$rows[] = self::missing_row(
					'plugin',
					$key,
					isset( $plugins[ $plugin ] ) && ctype_digit( $id ) ? (string) $plugins[ $plugin ]::form_title( (int) $id ) : '',
					array(
						'plugin' => $plugin,
						'id'     => $id,
					)
				);
			}
		}

		usort(
			$rows,
			static function ( $a, $b ) use ( $order ) {
				$kind = ( $order[ $a['kind'] ] ?? 9 ) <=> ( $order[ $b['kind'] ] ?? 9 );

				return 0 !== $kind ? $kind : strnatcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		return $rows;
	}

	/**
	 * Row for a form that is set up but was not found.
	 *
	 * @param string $kind  plugin or custom.
	 * @param string $key   Key.
	 * @param string $name  Name.
	 * @param array  $extra Further fields.
	 * @return array
	 */
	private static function missing_row( $kind, $key, $name, array $extra ) {
		return array_merge(
			array(
				'kind'     => $kind,
				'key'      => $key,
				'plugin'   => '',
				'id'       => '',
				'selector' => '',
				'provider' => '',
				'via'      => '',
				'tag'      => '',
				'name'     => $name,
				'pages'    => array(),
			),
			$extra
		);
	}
}
