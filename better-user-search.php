<?php

/**
 * Plugin Name: Better User Search
 * Tested up to: 7.1.4
 * Plugin URI: https://github.com/MrGKanev/better-user-search
 * Description: Improves the search for users in the backend significantly: Search for first name, last, email and much more of users instead of only nicename.
 * Version:                 2.2.0
 * Author:                  Gabriel Kanev
 * Author URI:              https://gkanev.com
 * License:                 GPL v2 or later
 * Requires at least:       6.8
 * Requires PHP:            8.2
 * WC requires at least:    3.1
 * WC tested up to:         11.2.2

/**
 * This plugin is based on David Stöckl's Improved User Search in Backend plugin and Dale Higgs's Better User Search.
 * credit to the original and inspiring authors.
 *
 * Author: David Stöckl - http://www.blackbam.at/
 * Author: Dale Higgs - http://dale3h.com
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: better-user-search
 */

/**
 * @todo Add support for quoting keywords, example: "Fort Worth"
 * @todo Detect other plugins and automatically add suggested meta keys by default
 * @todo Detect Advanced Custom Fields and hide secondary (underscored) meta keys
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Run the init function when it's time to load the plugin
add_action( 'plugins_loaded', array( 'Better_User_Search', 'init' ) );

// This is here to prevent redeclaration of the class
if ( ! class_exists( 'Better_User_Search' ) ) {
	// This is where the magic happens!
	class Better_User_Search {
		// Plugin version
		public static $version = '2.2.0';

		// Instance of the class
		protected static $instance;

		// This function is called when loading our plugin
		public static function init() {
			// Check to see if an instance already exists
			if ( is_null( self::$instance ) ) {
				// Create a new instance
				self::$instance = new self();
			}

			// Return the instance
			return self::$instance;
		}

		// Class constructor
		public function __construct() {
			// This plugin is for the backend only
			if ( ! is_admin() ) {
				return;
			}

			// Add the overwrite actions for the search
			add_action( 'pre_get_users', array( $this, 'pre_get_users' ), 100 );

			// Versions before 2.1 rebuilt a shared table on every search.
			if ( get_option( 'bu_search_dropped_table' ) !== '1' ) {
				global $wpdb;
				$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}better_user_search_meta_keys" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				update_option( 'bu_search_dropped_table', '1' );
			}

			// Add the backend menu page
			add_action( 'admin_menu', array( $this, 'admin_menu' ) );

			// Add a link to the Settings page on the Plugins page
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
		}

		// Add the options page
		public function admin_menu() {
			// Add the options page
			$page = add_options_page(
				__( 'Better User Search Settings', 'better-user-search' ),
				__( 'User Search', 'better-user-search' ),
				'manage_options',
				'bu-search',
				array( $this, 'options_page' )
			);

			// Hooks for our scripts and stylesheets
			add_action( 'admin_print_styles-' . $page, array( $this, 'admin_styles' ) );
			add_action( 'admin_print_scripts-' . $page, array( $this, 'admin_scripts' ) );

			// This is so we can register our scripts and stylesheets
			add_action( 'admin_init', array( $this, 'admin_init' ) );
		}

		// Plugin initialization
		public function admin_init() {
			// Version so that the browser doesn't cache when we release new versions
			$version = self::$version;

			// Register stylesheets and scripts
			wp_register_style( 'bu-search-chosen', plugins_url( 'css/chosen.min.css', __FILE__ ), array(), $version );
			wp_register_script( 'bu-search-chosen', plugins_url( 'js/chosen.jquery.min.js', __FILE__ ), array( 'jquery' ), $version, true );
			wp_register_script( 'bu-search', plugins_url( 'js/bu-search.js', __FILE__ ), array( 'jquery' ), $version, true );

			// Register our setting so that it's automatically managed
			register_setting( 'bu-search-settings', 'bu_search_meta_keys', array( 'sanitize_callback' => array( $this, 'sanitize_meta_keys' ) ) );
			register_setting(
				'bu-search-settings',
				'bu_search_keep_data',
				array(
					'type'              => 'string',
					'default'           => 'no',
					'sanitize_callback' => static fn( $value ) => 'yes' === $value ? 'yes' : 'no',
				)
			);
		}

		public function sanitize_meta_keys( $keys ) {
			return array_values( array_filter( array_map( 'sanitize_text_field', (array) $keys ) ) );
		}

		// Add our stylesheets
		public function admin_styles() {
			wp_enqueue_style( 'bu-search-chosen' );
		}

		// Add our scripts
		public function admin_scripts() {
			wp_enqueue_script( 'bu-search-chosen' );
			wp_enqueue_script( 'bu-search' );
		}

		// Add Settings link on Plugins page
		public function plugin_action_links( $actions ) {
			// Define our custom action link
			$custom_actions = array(
				sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=bu-search' ) ), esc_html__( 'Settings', 'better-user-search' ) ),
			);

			// Merge our custom actions with the existing actions
			return array_merge( $custom_actions, $actions );
		}

		// Add the options page
		public function options_page() {
			// Get the user-defined meta keys
			$meta_keys = $this->get_meta_keys();

			// Get all of the meta keys (for our list)
			$all_meta_keys = $this->get_all_meta_keys();

			// Output the form
			?>
			<div class="wrap">
				<h2><?php esc_html_e( 'Better User Search Settings', 'better-user-search' ); ?></h2>

				<form method="post" action="options.php">
					<?php settings_fields( 'bu-search-settings' ); ?>
					<?php do_settings_sections( 'bu-search' ); ?>

					<table class="form-table">
						<tr valign="top">
							<th scope="row"><?php esc_html_e( 'Searchable Meta Fields', 'better-user-search' ); ?></th>
							<td>
								<select data-placeholder="<?php esc_attr_e( 'Choose some meta fields...', 'better-user-search' ); ?>" name="bu_search_meta_keys[]" multiple class="chosen-select">
									<?php
									foreach ( $all_meta_keys as $meta_key ) :
										?>
										<option<?php selected( in_array( $meta_key, $meta_keys ), true ); ?>><?php echo esc_html( $meta_key ); ?></option><?php endforeach ?>
								</select>
								<p><a class="chosen-select-all button" href="#"><?php esc_html_e( 'Select all', 'better-user-search' ); ?></a> <a class="chosen-select-none button" href="#"><?php esc_html_e( 'Select none', 'better-user-search' ); ?></a></p>
								<p class="description">
								<?php
								/* translators: %s: URL of the Users page */
								echo wp_kses_post( sprintf( __( 'Use this list to configure which meta fields are searchable on the <a href="%s">Users</a> page.', 'better-user-search' ), esc_url( admin_url( 'users.php' ) ) ) );
								?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Uninstall', 'better-user-search' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="bu_search_keep_data" value="yes" <?php checked( 'yes', get_option( 'bu_search_keep_data' ) ); ?> />
									<?php esc_html_e( 'Keep data when the plugin is deleted', 'better-user-search' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'When unticked, deleting the plugin from the Plugins screen also removes its settings and data.', 'better-user-search' ); ?></p>
							</td>
						</tr>
					</table>

					<?php submit_button(); ?>
				</form>
			</div>
			<?php
		}

		/**
		 * Search the selected meta fields too. The matching users are passed
		 * as "include" before WordPress builds its SQL, so the query's other
		 * conditions (role, site membership, paging) still apply.
		 */
		public function pre_get_users( $user_query ) {
			if ( '' === (string) $user_query->get( 'search' ) || ! $this->is_search_request() ) {
				return;
			}

			$terms = $this->get_search_terms();
			if ( ! $terms ) {
				return;
			}

			// "or" between words finds users matching any word; by default all must match.
			$search_with_or = in_array( 'or', $terms, true );
			$terms          = array_values( array_diff( $terms, array( 'or', 'and' ) ) );
			if ( ! $terms ) {
				return;
			}

			$ids = null;
			foreach ( $terms as $term ) {
				$found = $this->users_matching( $term );
				if ( null === $ids ) {
					$ids = $found;
				} else {
					$ids = $search_with_or ? array_unique( array_merge( $ids, $found ) ) : array_intersect( $ids, $found );
				}
			}

			$include = (array) $user_query->get( 'include' );
			$include = array_filter( array_map( 'absint', $include ) );
			$ids     = $include ? array_intersect( $ids, $include ) : $ids;

			$user_query->set( 'search', '' );
			$user_query->set( 'include', $ids ? array_values( $ids ) : array( 0 ) );
		}

		/** Whether this request is a user search on the Users page or WooCommerce's customer search. */
		private function is_search_request() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search
			global $pagenow;
			if ( 'users.php' === $pagenow && ! empty( $_GET['s'] ) ) {
				return true;
			}
			return wp_doing_ajax() && $this->plugin_active( 'wc' )
				&& isset( $_GET['action'], $_GET['term'] ) && 'woocommerce_json_search_customers' === $_GET['action'];
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/** @return int[] IDs of users whose own columns or selected meta fields contain $term */
		private function users_matching( $term ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $term ) . '%';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s OR user_nicename LIKE %s OR user_email LIKE %s OR user_url LIKE %s OR display_name LIKE %s",
					$like,
					$like,
					$like,
					$like,
					$like
				)
			);

			$meta_keys = $this->get_meta_keys();
			if ( $meta_keys ) {
				$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$ids = array_merge(
					$ids,
					$wpdb->get_col(
						$wpdb->prepare(
							"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ({$placeholders}) AND meta_value LIKE %s",
							array_merge( $meta_keys, array( $like ) )
						)
					)
				);
				// phpcs:enable
			}

			return array_values( array_unique( array_map( 'intval', $ids ) ) );
		}

		// Get array of user search terms
		public function get_search_terms() {
			// Get the WordPress search term(s)
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search
			$terms = isset( $_GET['s'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) ) : '';

			// Get the WooCommerce search term(s)
			if ( '' === $terms && isset( $_GET['term'] ) ) {
				$terms = strtolower( trim( sanitize_text_field( wp_unslash( $_GET['term'] ) ) ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			// Bail out if we cannot find any search term(s)
			if ( empty( $terms ) ) {
				return array();
			}

			// Split terms by space into an array
			$terms = explode( ' ', $terms );

			// Remove empty terms
			foreach ( $terms as $key => $term ) {
				if ( empty( $term ) ) {
					unset( $terms[ $key ] );
				}
			}

			// Reset the array keys
			$terms = array_values( $terms );

			// Return the array of terms
			return $terms;
		}

		// Generate an array of default meta keys based on active plugins that are compatible
		public function get_default_meta_keys() {
			// WordPress defaults
			$meta_keys = array(
				'first_name',
				'last_name',
			);

			// WooCommerce defaults
			if ( $this->plugin_active( 'wc' ) ) {
				$meta_keys = array_merge(
					$meta_keys,
					array(
						'billing_address_1',
						'billing_address_2',
						'billing_city',
						'billing_company',
						'billing_country',
						'billing_email',
						'billing_first_name',
						'billing_last_name',
						'billing_phone',
						'billing_postcode',
						'billing_state',
						'shipping_address_1',
						'shipping_address_2',
						'shipping_city',
						'shipping_company',
						'shipping_country',
						'shipping_first_name',
						'shipping_last_name',
						'shipping_postcode',
						'shipping_state',
					)
				);
			}

			// Return the default meta keys
			return $meta_keys;
		}

		// Get user-defined meta keys
		public function get_meta_keys() {
			// Get the meta keys from the settings
			$meta_keys = get_option( 'bu_search_meta_keys', $this->get_default_meta_keys() );

			// Make it an array if it isn't one already
			if ( ! is_array( $meta_keys ) ) {
				$meta_keys = ! empty( $meta_keys ) ? array( $meta_keys ) : array();
			}

			// Return the meta keys
			return $meta_keys;
		}

		// Get all searchable meta keys from the wp_usermeta table
		public function get_all_meta_keys() {
			// Global DB object
			global $wpdb;

			// Query for all meta keys from the user meta table
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_col(
				"
				SELECT DISTINCT meta_key
				FROM {$wpdb->usermeta}
				WHERE meta_key IS NOT NULL
				AND meta_key != ''
				ORDER BY meta_key;
			"
			);
		}

		// Function to detect if a specific plugin is active
		public function plugin_active( $plugin ) {
			// Shorthand definitions for ease-of-use
			$plugins = array(
				'wc' => 'woocommerce/woocommerce.php',
			);

			// If shorthand is used, get the script name from the array
			if ( isset( $plugins[ $plugin ] ) ) {
				$plugin = $plugins[ $plugin ];
			}

			// Return the active status of the plugin
			return in_array( $plugin, apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) );
		}
	}
}