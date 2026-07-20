<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Plugin Name: CB Disclaimer
 * Plugin URI:  https://github.com/ChillibyteUK/cbp-disclaimer
 * Description: Cookie-based disclaimer popup for configurable URL paths. Uses a native HTML <dialog> element with Bootstrap 5 utilities.
 * Version:     1.0.0
 * Author:      Chillibyte - DS
 * License:     GPL v2 or later
 *
 * @package CB_Disclaimer
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'CB_DISCLAIMER_VERSION' ) ) {
	define( 'CB_DISCLAIMER_VERSION', '1.0.0' );
}
if ( ! defined( 'CB_DISCLAIMER_PLUGIN_DIR' ) ) {
	define( 'CB_DISCLAIMER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CB_DISCLAIMER_PLUGIN_URL' ) ) {
	define( 'CB_DISCLAIMER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! class_exists( 'CBDisclaimer' ) ) {

	/**
	 * Class CBDisclaimer
	 *
	 * Cookie-based disclaimer popup for configured URL path prefixes.
	 *
	 * @package CB_Disclaimer
	 */
	class CBDisclaimer {

		/**
		 * WP option key.
		 *
		 * @var string
		 */
		private $option_name = 'cb_disclaimer_options';

		/**
		 * Cached options array.
		 *
		 * @var array|false
		 */
		private $options = null;

		/**
		 * Default option values.
		 *
		 * @var array
		 */
		private $defaults = array(
			'enabled'            => 1,
			'paths'              => '/investors/',
			'cookie_name'        => 'cb_disclaimer_accepted',
			'cookie_duration'    => 365,
			'disclaimer_content' => 'The information in this section is intended for professional investors only. By proceeding, you confirm that you are a professional investor and have read and understood the terms and conditions.',
			'reject_url'         => '',
			'accept_label'       => 'Accept',
			'decline_label'      => 'Decline',
			'opt_in_label'       => '',
			'cookie_version'     => 1,
		);

		// -------------------------------------------------------------------------
		// Boot
		// -------------------------------------------------------------------------

		/**
		 * Plugin activation: seed default options.
		 *
		 * @return void
		 */
		public static function activate() {
			$defaults = array(
				'enabled'            => 1,
				'paths'              => '/investors/',
				'cookie_name'        => 'cb_disclaimer_accepted',
				'cookie_duration'    => 365,
				'disclaimer_content' => 'The information in this section is intended for professional investors only. By proceeding, you confirm that you are a professional investor and have read and understood the terms and conditions.',
				'reject_url'         => '',
				'accept_label'       => 'Accept',
				'decline_label'      => 'Decline',
				'opt_in_label'       => '',
				'cookie_version'     => 1,
			);
			add_option( 'cb_disclaimer_options', $defaults );
		}

		/**
		 * Plugin deactivation callback.
		 *
		 * @return void
		 */
		public static function deactivate() {}

		/**
		 * Constructor — wire up all hooks.
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
			add_action( 'admin_init', array( $this, 'settings_init' ) );
			add_action( 'admin_post_cb_disclaimer_invalidate', array( $this, 'handle_invalidate' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
			add_action( 'wp_footer', array( $this, 'maybe_render_dialog' ) );
		}

		// -------------------------------------------------------------------------
		// Helpers
		// -------------------------------------------------------------------------

		/**
		 * Return options merged with defaults.
		 *
		 * @return array
		 */
		private function get_options() {
			if ( null === $this->options ) {
				$saved         = get_option( $this->option_name, array() );
				$this->options = wp_parse_args( $saved, $this->defaults );
			}
			return $this->options;
		}

		/**
		 * Return the list of active path prefixes as an array.
		 *
		 * @return string[]
		 */
		private function get_paths() {
			$opts  = $this->get_options();
			$raw   = isset( $opts['paths'] ) ? $opts['paths'] : '/investors/';
			$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
			return array_values( $lines );
		}

		/**
		 * Return true if the current request URI matches any configured path prefix.
		 *
		 * @return bool
		 */
		private function current_page_matches() {
			$opts = $this->get_options();
			if ( empty( $opts['enabled'] ) ) {
				return false;
			}

			$uri   = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$paths = $this->get_paths();

			foreach ( $paths as $path ) {
				if ( '' !== $path && 0 === strpos( $uri, $path ) ) {
					return true;
				}
			}
			return false;
		}

		// -------------------------------------------------------------------------
		// Front-end
		// -------------------------------------------------------------------------

		/**
		 * Enqueue CSS and JS only on pages that match a configured path.
		 *
		 * @return void
		 */
		public function maybe_enqueue_assets() {
			if ( ! $this->current_page_matches() ) {
				return;
			}

			$opts = $this->get_options();

			wp_enqueue_style(
				'cbp-disclaimer',
				CB_DISCLAIMER_PLUGIN_URL . 'assets/cbp-disclaimer.css',
				array(),
				CB_DISCLAIMER_VERSION
			);

			wp_enqueue_script(
				'cbp-disclaimer',
				CB_DISCLAIMER_PLUGIN_URL . 'assets/cbp-disclaimer.js',
				array(),
				CB_DISCLAIMER_VERSION,
				true
			);

			wp_localize_script(
				'cbp-disclaimer',
				'cbpDisclaimer',
				array(
					'cookieName'     => sanitize_key( $opts['cookie_name'] ),
					'cookieDuration' => absint( $opts['cookie_duration'] ),
					'rejectUrl'      => esc_url( $opts['reject_url'] ),
					'cookieVersion'  => absint( $opts['cookie_version'] ),
				)
			);
		}

		/**
		 * Render the <dialog> element in wp_footer on matching pages.
		 *
		 * @return void
		 */
		public function maybe_render_dialog() {
			if ( ! $this->current_page_matches() ) {
				return;
			}

			$opts          = $this->get_options();
			$content       = wpautop( wp_kses_post( $opts['disclaimer_content'] ) );
			$accept_label  = esc_html( $opts['accept_label'] );
			$decline_label = esc_html( $opts['decline_label'] );
			$opt_in_label  = esc_html( $opts['opt_in_label'] );
			?>
			<dialog id="cbp-disclaimer-dialog" aria-modal="true" aria-labelledby="cbp-disclaimer-title">
				<div class="cbp-disclaimer-inner">
					<h2 id="cbp-disclaimer-title" class="cbp-disclaimer-title fs-5 fw-bold mb-3">
						<?php esc_html_e( 'Important Notice', 'cbp-disclaimer' ); ?>
					</h2>
					<div class="cbp-disclaimer-content mb-4">
						<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized via wp_kses_post above. ?>
					</div>
					<?php if ( $opt_in_label ) : ?>
					<div class="cbp-disclaimer-opt-in mb-3">
						<label class="cbp-disclaimer-opt-in-label">
							<input type="checkbox" id="cbp-disclaimer-opt-in" class="cbp-disclaimer-opt-in-input">
							<?php echo $opt_in_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped via esc_html above. ?>
						</label>
					</div>
					<?php endif; ?>
					<div class="cbp-disclaimer-actions d-flex gap-2 justify-content-end">
						<button id="cbp-disclaimer-decline" type="button" class="btn btn-outline-secondary">
							<?php echo $decline_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped via esc_html above. ?>
						</button>
						<button id="cbp-disclaimer-accept" type="button" class="btn btn-primary" disabled>
							<?php echo $accept_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped via esc_html above. ?>
						</button>
					</div>
				</div>
			</dialog>
			<?php
		}

		// -------------------------------------------------------------------------
		// Admin — menu & settings registration
		// -------------------------------------------------------------------------

		/**
		 * Add Settings → CB Disclaimer menu item.
		 *
		 * @return void
		 */
		public function add_admin_menu() {
			add_options_page(
				'CB Disclaimer',
				'CB Disclaimer',
				'manage_options',
				'cbp-disclaimer',
				array( $this, 'render_options_page' )
			);
		}

		/**
		 * Register settings, sections, and fields.
		 *
		 * @return void
		 */
		public function settings_init() {
			register_setting(
				'cb_disclaimer',
				$this->option_name,
				array( $this, 'sanitize_options' )
			);

			// ----- Section: General -----
			add_settings_section(
				'cb_disclaimer_general',
				'General',
				null,
				'cbp-disclaimer'
			);

			add_settings_field(
				'enabled',
				'Enable Disclaimer',
				array( $this, 'field_enabled' ),
				'cbp-disclaimer',
				'cb_disclaimer_general'
			);

			add_settings_field(
				'paths',
				'Active Paths',
				array( $this, 'field_paths' ),
				'cbp-disclaimer',
				'cb_disclaimer_general'
			);

			add_settings_field(
				'cookie_name',
				'Cookie Name',
				array( $this, 'field_cookie_name' ),
				'cbp-disclaimer',
				'cb_disclaimer_general'
			);

			add_settings_field(
				'cookie_duration',
				'Cookie Duration (days)',
				array( $this, 'field_cookie_duration' ),
				'cbp-disclaimer',
				'cb_disclaimer_general'
			);

			add_settings_field(
				'reject_url',
				'Decline Destination URL',
				array( $this, 'field_reject_url' ),
				'cbp-disclaimer',
				'cb_disclaimer_general'
			);

			// ----- Section: Content -----
			add_settings_section(
				'cb_disclaimer_content',
				'Popup Content',
				null,
				'cbp-disclaimer'
			);

			add_settings_field(
				'disclaimer_content',
				'Disclaimer Text',
				array( $this, 'field_disclaimer_content' ),
				'cbp-disclaimer',
				'cb_disclaimer_content'
			);

			add_settings_field(
				'accept_label',
				'Accept Button Label',
				array( $this, 'field_accept_label' ),
				'cbp-disclaimer',
				'cb_disclaimer_content'
			);

			add_settings_field(
				'decline_label',
				'Decline Button Label',
				array( $this, 'field_decline_label' ),
				'cbp-disclaimer',
				'cb_disclaimer_content'
			);

			add_settings_field(
				'opt_in_label',
				'Opt-in Checkbox Label',
				array( $this, 'field_opt_in_label' ),
				'cbp-disclaimer',
				'cb_disclaimer_content'
			);
		}

		/**
		 * Sanitize all options before saving.
		 *
		 * @param array $input Raw POST values.
		 * @return array Sanitized values.
		 */
		public function sanitize_options( $input ) {
			$clean = array();

			$clean['enabled']            = ! empty( $input['enabled'] ) ? 1 : 0;
			$clean['paths']              = isset( $input['paths'] ) ? sanitize_textarea_field( $input['paths'] ) : '/investors/';
			$clean['cookie_name']        = isset( $input['cookie_name'] ) ? sanitize_key( $input['cookie_name'] ) : 'cb_disclaimer_accepted';
			$clean['cookie_duration']    = isset( $input['cookie_duration'] ) ? absint( $input['cookie_duration'] ) : 365;
			$clean['reject_url']         = isset( $input['reject_url'] ) ? esc_url_raw( $input['reject_url'] ) : '';
			$clean['disclaimer_content'] = isset( $input['disclaimer_content'] ) ? wp_kses_post( $input['disclaimer_content'] ) : '';
			$clean['accept_label']       = isset( $input['accept_label'] ) ? sanitize_text_field( $input['accept_label'] ) : 'Accept';
			$clean['decline_label']      = isset( $input['decline_label'] ) ? sanitize_text_field( $input['decline_label'] ) : 'Decline';
			$clean['opt_in_label']       = isset( $input['opt_in_label'] ) ? sanitize_text_field( $input['opt_in_label'] ) : '';

			// cookie_version is not set via the form; preserve the existing value.
			$current                    = get_option( $this->option_name, array() );
			$clean['cookie_version']    = isset( $current['cookie_version'] ) ? absint( $current['cookie_version'] ) : 1;

			// Duration must be at least 1 day.
			if ( $clean['cookie_duration'] < 1 ) {
				$clean['cookie_duration'] = 1;
			}

			return $clean;
		}

		// -------------------------------------------------------------------------
		// Admin — field renderers
		// -------------------------------------------------------------------------

		/**
		 * Render enabled checkbox.
		 *
		 * @return void
		 */
		public function field_enabled() {
			$opts = $this->get_options();
			?>
			<input type="checkbox" id="cb_disclaimer_enabled"
				name="<?php echo esc_attr( $this->option_name ); ?>[enabled]"
				value="1" <?php checked( 1, $opts['enabled'] ); ?>>
			<label for="cb_disclaimer_enabled">Show the disclaimer popup on configured paths</label>
			<?php
		}

		/**
		 * Render paths textarea.
		 *
		 * @return void
		 */
		public function field_paths() {
			$opts = $this->get_options();
			?>
			<textarea id="cb_disclaimer_paths"
				name="<?php echo esc_attr( $this->option_name ); ?>[paths]"
				rows="5" cols="40" class="large-text code"><?php echo esc_textarea( $opts['paths'] ); ?></textarea>
			<p class="description">
				One path prefix per line. The popup will appear on any page whose URL begins with one of these paths.<br>
				Example: <code>/investors/</code> will match <code>/investors/</code>, <code>/investors/reports/</code>, etc.
			</p>
			<?php
		}

		/**
		 * Render cookie name field.
		 *
		 * @return void
		 */
		public function field_cookie_name() {
			$opts = $this->get_options();
			?>
			<input type="text" id="cb_disclaimer_cookie_name"
				name="<?php echo esc_attr( $this->option_name ); ?>[cookie_name]"
				value="<?php echo esc_attr( $opts['cookie_name'] ); ?>"
				class="regular-text code">
			<p class="description">Alphanumeric characters and underscores only. Used as the browser cookie key.</p>
			<?php
		}

		/**
		 * Render cookie duration field.
		 *
		 * @return void
		 */
		public function field_cookie_duration() {
			$opts = $this->get_options();
			?>
			<input type="number" id="cb_disclaimer_cookie_duration"
				name="<?php echo esc_attr( $this->option_name ); ?>[cookie_duration]"
				value="<?php echo esc_attr( $opts['cookie_duration'] ); ?>"
				min="1" step="1" class="small-text">
			<span class="description">days</span>
			<?php
		}

		/**
		 * Render reject URL field.
		 *
		 * @return void
		 */
		public function field_reject_url() {
			$opts = $this->get_options();
			?>
			<input type="url" id="cb_disclaimer_reject_url"
				name="<?php echo esc_attr( $this->option_name ); ?>[reject_url]"
				value="<?php echo esc_attr( $opts['reject_url'] ); ?>"
				class="regular-text"
				placeholder="https://example.com/">
			<p class="description">Where to send visitors who click the Decline button. Leave blank to go back in browser history.</p>
			<?php
		}

		/**
		 * Render disclaimer content textarea.
		 *
		 * @return void
		 */
		public function field_disclaimer_content() {
			$opts = $this->get_options();
			?>
			<textarea id="cb_disclaimer_disclaimer_content"
				name="<?php echo esc_attr( $this->option_name ); ?>[disclaimer_content]"
				rows="8" cols="60" class="large-text"><?php echo esc_textarea( $opts['disclaimer_content'] ); ?></textarea>
			<p class="description">HTML is permitted (links, bold, paragraphs, etc.).</p>
			<?php
		}

		/**
		 * Render accept label field.
		 *
		 * @return void
		 */
		public function field_accept_label() {
			$opts = $this->get_options();
			?>
			<input type="text" id="cb_disclaimer_accept_label"
				name="<?php echo esc_attr( $this->option_name ); ?>[accept_label]"
				value="<?php echo esc_attr( $opts['accept_label'] ); ?>"
				class="regular-text">
			<?php
		}

		/**
		 * Render decline label field.
		 *
		 * @return void
		 */
		public function field_decline_label() {
			$opts = $this->get_options();
			?>
			<input type="text" id="cb_disclaimer_decline_label"
				name="<?php echo esc_attr( $this->option_name ); ?>[decline_label]"
				value="<?php echo esc_attr( $opts['decline_label'] ); ?>"
				class="regular-text">
			<?php
		}

		/**
		 * Render opt-in checkbox label field.
		 *
		 * @return void
		 */
		public function field_opt_in_label() {
			$opts = $this->get_options();
			?>
			<input type="text" id="cb_disclaimer_opt_in_label"
				name="<?php echo esc_attr( $this->option_name ); ?>[opt_in_label]"
				value="<?php echo esc_attr( $opts['opt_in_label'] ); ?>"
				class="regular-text">
			<p class="description">If provided, a checkbox with this label appears above the buttons. It must be ticked before the Accept button can be used. Leave blank to skip the opt-in.</p>
			<?php
		}

		// -------------------------------------------------------------------------
		// Admin — invalidate cookies
		// -------------------------------------------------------------------------

		/**
		 * Handle the "Invalidate Cookies" action.
		 *
		 * @return void
		 */
		public function handle_invalidate() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Unauthorized' );
			}

			check_admin_referer( 'cb_disclaimer_invalidate' );

			$current                        = get_option( $this->option_name, array() );
			$current['cookie_version']      = isset( $current['cookie_version'] ) ? absint( $current['cookie_version'] ) + 1 : 2;
			update_option( $this->option_name, $current );

			$redirect = add_query_arg(
				array(
					'page'         => 'cbp-disclaimer',
					'invalidation' => 'done',
				),
				admin_url( 'options-general.php' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		// -------------------------------------------------------------------------
		// Admin — options page
		// -------------------------------------------------------------------------

		/**
		 * Render the full options page.
		 *
		 * @return void
		 */
		public function render_options_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$opts = $this->get_options();
			?>
			<div class="wrap">
				<h1>CB Disclaimer</h1>

				<?php if ( isset( $_GET['invalidation'] ) && 'done' === $_GET['invalidation'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'All client cookies have been invalidated. Returning visitors will need to accept the disclaimer again.', 'cbp-disclaimer' ); ?></p>
				</div>
				<?php endif; ?>

				<form action="options.php" method="post">
					<?php
					settings_fields( 'cb_disclaimer' );
					do_settings_sections( 'cbp-disclaimer' );
					submit_button( 'Save Settings' );
					?>
				</form>

				<hr style="margin: 2rem 0;">

				<h2><?php esc_html_e( 'Cookie Management', 'cbp-disclaimer' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %d is the current cookie version number. */
						esc_html__( 'Current cookie version: %d', 'cbp-disclaimer' ),
						absint( $opts['cookie_version'] )
					);
					?>
				</p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'cb_disclaimer_invalidate' ); ?>
					<input type="hidden" name="action" value="cb_disclaimer_invalidate">
					<?php submit_button( 'Invalidate All Cookies', 'delete', 'submit', false ); ?>
					<p class="description">
						<?php esc_html_e( 'Increments the cookie version so all existing client cookies are considered stale. Visitors will see the disclaimer popup on their next visit.', 'cbp-disclaimer' ); ?>
					</p>
				</form>
			</div>
			<?php
		}
	}
} // end class_exists check.

// Instantiate.
if ( class_exists( 'CBDisclaimer' ) && ! isset( $GLOBALS['cb_disclaimer_instance'] ) ) {
	$GLOBALS['cb_disclaimer_instance'] = new CBDisclaimer();
}

// Lifecycle hooks.
register_activation_hook( __FILE__, array( 'CBDisclaimer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CBDisclaimer', 'deactivate' ) );

// Settings link on Installed Plugins page.
add_filter(
	'plugin_action_links_cbp-disclaimer/cbp-disclaimer.php',
	function ( $links ) {
		$settings_link = '<a href="' . admin_url( 'options-general.php?page=cbp-disclaimer' ) . '">Settings</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
);
