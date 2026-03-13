<?php
/**
 * Plugin Name: SelfHosted SMS for WooCommerce
 * Plugin URI: https://apitosms.com
 * Description: Send SMS notifications to WooCommerce customers using your own SelfHosted SMS server. Supports order status updates, custom messages, and provides hooks for developers.
 * Version: 1.0.0
 * Author: Dan - CODE CODAC WEB SRL
 * Author URI: https://codecodac.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: api-to-sms
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.5
 *
 * @package ApiToSMS
 */

defined( 'ABSPATH' ) || exit;

// Plugin constants
define( 'SHSMS_VERSION', '1.0.0' );
define( 'SHSMS_PLUGIN_FILE', __FILE__ );
define( 'SHSMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHSMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SHSMS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main SelfHosted SMS class.
 *
 * @class ApiToSMS
 */
final class ApiToSMS {

    /**
     * Plugin instance.
     *
     * @var ApiToSMS
     */
    private static $instance = null;

    /**
     * SMS API client instance.
     *
     * @var SHSMS_API_Client
     */
    public $api;

    /**
     * WooCommerce integration instance.
     *
     * @var SHSMS_WooCommerce
     */
    public $woocommerce;

    /**
     * Get plugin instance.
     *
     * @return ApiToSMS
     */
    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }

    /**
     * Include required files.
     */
    private function includes() {
        // Core classes
        require_once SHSMS_PLUGIN_DIR . 'includes/class-shsms-api-client.php';
        require_once SHSMS_PLUGIN_DIR . 'includes/class-shsms-message.php';
        require_once SHSMS_PLUGIN_DIR . 'includes/class-shsms-hooks.php';

        // Admin
        if ( is_admin() ) {
            require_once SHSMS_PLUGIN_DIR . 'admin/class-shsms-admin.php';
            require_once SHSMS_PLUGIN_DIR . 'admin/class-shsms-admin-settings.php';
        }

        // WooCommerce integration
        if ( $this->is_woocommerce_active() ) {
            require_once SHSMS_PLUGIN_DIR . 'includes/class-shsms-woocommerce.php';
        }
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        register_activation_hook( SHSMS_PLUGIN_FILE, array( $this, 'activate' ) );
        register_deactivation_hook( SHSMS_PLUGIN_FILE, array( $this, 'deactivate' ) );

        add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ) );
        add_action( 'init', array( $this, 'init' ), 0 );
    }

    /**
     * Activation hook.
     */
    public function activate() {
        // Set default options
        $defaults = array(
            'api_url'                     => '',
            'api_token'                   => '',
            'sender_name'                 => get_bloginfo( 'name' ),
            'enable_order_notifications'  => 'yes',
            'order_statuses'              => array( 'processing', 'completed', 'shipped' ),
            'admin_notifications'         => 'no',
            'admin_phone'                 => '',
            'message_templates'           => array(
                'processing' => __( 'Hi {customer_name}, your order #{order_id} is now being processed. Thank you for shopping with {shop_name}!', 'api-to-sms' ),
                'completed'  => __( 'Hi {customer_name}, your order #{order_id} has been completed. Thank you for shopping with {shop_name}!', 'api-to-sms' ),
                'shipped'    => __( 'Hi {customer_name}, your order #{order_id} has been shipped! Track your package at: {tracking_url}', 'api-to-sms' ),
                'on-hold'    => __( 'Hi {customer_name}, your order #{order_id} is on hold. Please contact us for more information.', 'api-to-sms' ),
                'cancelled'  => __( 'Hi {customer_name}, your order #{order_id} has been cancelled. If you have questions, please contact us.', 'api-to-sms' ),
                'refunded'   => __( 'Hi {customer_name}, your order #{order_id} has been refunded. The refund will appear in your account shortly.', 'api-to-sms' ),
            ),
        );

        foreach ( $defaults as $key => $value ) {
            if ( false === get_option( 'shsms_' . $key ) ) {
                update_option( 'shsms_' . $key, $value );
            }
        }

        // Create log table
        $this->create_log_table();

        // Flush rewrite rules
        flush_rewrite_rules();

        /**
         * Fires after the plugin is activated.
         *
         * @since 1.0.0
         */
        do_action( 'shsms_activated' );
    }

    /**
     * Deactivation hook.
     */
    public function deactivate() {
        flush_rewrite_rules();

        /**
         * Fires after the plugin is deactivated.
         *
         * @since 1.0.0
         */
        do_action( 'shsms_deactivated' );
    }

    /**
     * Create SMS log table.
     */
    private function create_log_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'shsms_log';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            phone varchar(20) NOT NULL,
            message text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'queued',
            message_hash varchar(50) DEFAULT NULL,
            order_id bigint(20) unsigned DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            error_message text DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY phone (phone),
            KEY status (status),
            KEY order_id (order_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Plugins loaded hook.
     */
    public function on_plugins_loaded() {
        // Load translations
        load_plugin_textdomain( 'api-to-sms', false, dirname( SHSMS_PLUGIN_BASENAME ) . '/languages' );

        // Check WooCommerce dependency
        if ( ! $this->is_woocommerce_active() ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
        }
    }

    /**
     * Init hook.
     */
    public function init() {
        // Initialize API client
        $this->api = new SHSMS_API_Client();

        // Initialize WooCommerce integration
        if ( $this->is_woocommerce_active() ) {
            $this->woocommerce = new SHSMS_WooCommerce( $this->api );
        }

        // Initialize admin
        if ( is_admin() ) {
            new SHSMS_Admin();
        }

        /**
         * Fires after the plugin is fully initialized.
         *
         * @since 1.0.0
         * @param ApiToSMS $this The main plugin instance.
         */
        do_action( 'shsms_init', $this );
    }

    /**
     * Check if WooCommerce is active.
     *
     * @return bool
     */
    public function is_woocommerce_active() {
        return class_exists( 'WooCommerce' );
    }

    /**
     * WooCommerce missing notice.
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-warning">
            <p>
                <?php
                printf(
                    /* translators: %s: WooCommerce plugin link */
                    esc_html__( 'SelfHosted SMS requires WooCommerce to be installed and active for order notifications. %s', 'api-to-sms' ),
                    '<a href="' . esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ) . '">' . esc_html__( 'Install WooCommerce', 'api-to-sms' ) . '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Get plugin option.
     *
     * @param string $key     Option key.
     * @param mixed  $default Default value.
     * @return mixed
     */
    public function get_option( $key, $default = '' ) {
        return get_option( 'shsms_' . $key, $default );
    }

    /**
     * Update plugin option.
     *
     * @param string $key   Option key.
     * @param mixed  $value Option value.
     * @return bool
     */
    public function update_option( $key, $value ) {
        return update_option( 'shsms_' . $key, $value );
    }
}

/**
 * Get the main plugin instance.
 *
 * @return ApiToSMS
 */
function SHSMS() {
    return ApiToSMS::instance();
}

// Initialize the plugin
SHSMS();
