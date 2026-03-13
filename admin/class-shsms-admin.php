<?php
/**
 * SelfHosted SMS Admin
 *
 * Handles admin functionality including menu, assets, and notices.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
class SHSMS_Admin {

    /**
     * Settings instance.
     *
     * @var SHSMS_Admin_Settings
     */
    private $settings;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->settings = new SHSMS_Admin_Settings();

        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
        add_filter( 'plugin_action_links_' . SHSMS_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );

        // AJAX handlers
        add_action( 'wp_ajax_shsms_test_connection', array( $this, 'ajax_test_connection' ) );
        add_action( 'wp_ajax_shsms_send_test_sms', array( $this, 'ajax_send_test_sms' ) );
        add_action( 'wp_ajax_shsms_get_default_templates', array( $this, 'ajax_get_default_templates' ) );
    }

    /**
     * Add admin menu.
     */
    public function add_menu() {
        add_menu_page(
            __( 'SelfHosted SMS', 'api-to-sms' ),
            __( 'SelfHosted SMS', 'api-to-sms' ),
            'manage_options',
            'shsms-settings',
            array( $this->settings, 'render_page' ),
            'dashicons-email-alt',
            58
        );

        add_submenu_page(
            'shsms-settings',
            __( 'Settings', 'api-to-sms' ),
            __( 'Settings', 'api-to-sms' ),
            'manage_options',
            'shsms-settings',
            array( $this->settings, 'render_page' )
        );

        add_submenu_page(
            'shsms-settings',
            __( 'SMS Log', 'api-to-sms' ),
            __( 'SMS Log', 'api-to-sms' ),
            'manage_options',
            'shsms-log',
            array( $this, 'render_log_page' )
        );

        add_submenu_page(
            'shsms-settings',
            __( 'Send SMS', 'api-to-sms' ),
            __( 'Send SMS', 'api-to-sms' ),
            'manage_options',
            'shsms-send',
            array( $this, 'render_send_page' )
        );

        add_submenu_page(
            'shsms-settings',
            __( 'Documentation', 'api-to-sms' ),
            __( 'Documentation', 'api-to-sms' ),
            'manage_options',
            'shsms-docs',
            array( $this, 'render_docs_page' )
        );
    }

    /**
     * Enqueue admin assets.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'shsms' ) === false && 'post.php' !== $hook && 'post-new.php' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'shsms-admin',
            SHSMS_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            SHSMS_VERSION
        );

        wp_enqueue_script(
            'shsms-admin',
            SHSMS_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            SHSMS_VERSION,
            true
        );

        wp_localize_script( 'shsms-admin', 'shsmsAdmin', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'shsms_admin' ),
            'i18n'    => array(
                'testing'      => __( 'Testing connection...', 'api-to-sms' ),
                'success'      => __( 'Connection successful!', 'api-to-sms' ),
                'failed'       => __( 'Connection failed:', 'api-to-sms' ),
                'sending'      => __( 'Sending...', 'api-to-sms' ),
                'sent'         => __( 'SMS sent successfully!', 'api-to-sms' ),
                'sendFailed'   => __( 'Failed to send:', 'api-to-sms' ),
                'enterToken'   => __( 'Please enter API Token first.', 'api-to-sms' ),
                'enterPhone'   => __( 'Please enter phone and message.', 'api-to-sms' ),
                'connError'    => __( 'Connection error', 'api-to-sms' ),
                'confirmReset' => __( 'Are you sure you want to reset all message templates to their default values?', 'api-to-sms' ),
                'resetting'    => __( 'Resetting...', 'api-to-sms' ),
                'resetSuccess' => __( 'Templates reset successfully! Save changes to apply.', 'api-to-sms' ),
                'resetFailed'  => __( 'Failed to reset templates.', 'api-to-sms' ),
            ),
        ) );
    }

    /**
     * Display admin notices.
     */
    public function admin_notices() {
        // Check if API is configured
        if ( ! SHSMS()->api->is_configured() ) {
            $screen = get_current_screen();

            if ( $screen && strpos( $screen->id, 'shsms' ) !== false ) {
                ?>
                <div class="notice notice-warning">
                    <p>
                        <?php
                        printf(
                            /* translators: %s: settings link */
                            esc_html__( 'SelfHosted SMS is not configured. Please %s to start sending SMS notifications.', 'api-to-sms' ),
                            '<a href="' . esc_url( admin_url( 'admin.php?page=shsms-settings' ) ) . '">' . esc_html__( 'configure your API settings', 'api-to-sms' ) . '</a>'
                        );
                        ?>
                    </p>
                </div>
                <?php
            }
        }
    }

    /**
     * Add plugin action links.
     *
     * @param array $links Existing links.
     * @return array
     */
    public function plugin_action_links( $links ) {
        $plugin_links = array(
            '<a href="' . esc_url( admin_url( 'admin.php?page=shsms-settings' ) ) . '">' . esc_html__( 'Settings', 'api-to-sms' ) . '</a>',
            '<a href="' . esc_url( admin_url( 'admin.php?page=shsms-docs' ) ) . '">' . esc_html__( 'Docs', 'api-to-sms' ) . '</a>',
        );

        return array_merge( $plugin_links, $links );
    }

    /**
     * Render SMS log page.
     */
    public function render_log_page() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'shsms_log';
        $per_page   = 20;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination parameter, no action taken.
        $page       = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
        $page       = max( 1, $page );
        $offset     = ( $page - 1 ) * $per_page;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query.
        $total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query.
        $logs = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d OFFSET %d',
                $table_name,
                $per_page,
                $offset
            )
        );

        $total_pages = ceil( $total / $per_page );
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'SMS Log', 'api-to-sms' ); ?></h1>
            <a href="https://apitosms.com/app/queue" target="_blank" class="page-title-action">
                <?php esc_html_e( 'View all sent messages', 'api-to-sms' ); ?> &rarr;
            </a>
            <hr class="wp-header-end">

            <p class="description" style="margin-bottom: 15px;">
                <?php esc_html_e( 'This log shows SMS messages sent from this website. For complete message history and delivery status, visit your SelfHosted SMS dashboard.', 'api-to-sms' ); ?>
            </p>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'ID', 'api-to-sms' ); ?></th>
                        <th><?php esc_html_e( 'Phone', 'api-to-sms' ); ?></th>
                        <th><?php esc_html_e( 'Message', 'api-to-sms' ); ?></th>
                        <th><?php esc_html_e( 'Order', 'api-to-sms' ); ?></th>
                        <th><?php esc_html_e( 'Date', 'api-to-sms' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $logs ) ) : ?>
                        <tr>
                            <td colspan="5"><?php esc_html_e( 'No SMS messages logged yet.', 'api-to-sms' ); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $logs as $log ) : ?>
                            <tr>
                                <td><?php echo esc_html( $log->id ); ?></td>
                                <td><?php echo esc_html( $log->phone ); ?></td>
                                <td><?php echo esc_html( wp_trim_words( $log->message, 10 ) ); ?></td>
                                <td>
                                    <?php if ( $log->order_id ) : ?>
                                        <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $log->order_id . '&action=edit' ) ); ?>">
                                            #<?php echo esc_html( $log->order_id ); ?>
                                        </a>
                                    <?php else : ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( $log->created_at ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links( array(
                            'base'      => add_query_arg( 'paged', '%#%' ),
                            'format'    => '',
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                            'total'     => $total_pages,
                            'current'   => $page,
                        ) );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render send SMS page.
     */
    public function render_send_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Send SMS', 'api-to-sms' ); ?></h1>

            <?php if ( ! SHSMS()->api->is_configured() ) : ?>
                <div class="notice notice-error">
                    <p><?php esc_html_e( 'Please configure your API settings before sending SMS.', 'api-to-sms' ); ?></p>
                </div>
            <?php else : ?>
                <form id="shsms-send-form" class="shsms-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="shsms-phone"><?php esc_html_e( 'Phone Number', 'api-to-sms' ); ?></label>
                            </th>
                            <td>
                                <input type="text" id="shsms-phone" name="phone" class="regular-text" placeholder="+1234567890" required>
                                <p class="description"><?php esc_html_e( 'Enter phone number with country code.', 'api-to-sms' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="shsms-message"><?php esc_html_e( 'Message', 'api-to-sms' ); ?></label>
                            </th>
                            <td>
                                <textarea id="shsms-message" name="message" rows="5" class="large-text" maxlength="1000" required></textarea>
                                <p class="description">
                                    <span id="shsms-char-count">0</span>/1000 <?php esc_html_e( 'characters', 'api-to-sms' ); ?>
                                </p>
                            </td>
                        </tr>
                    </table>

                    <p class="submit">
                        <button type="submit" class="button button-primary"><?php esc_html_e( 'Send SMS', 'api-to-sms' ); ?></button>
                        <span id="shsms-send-status"></span>
                    </p>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render documentation page.
     */
    public function render_docs_page() {
        $readme_path = SHSMS_PLUGIN_DIR . 'README.md';
        $readme      = '';

        if ( file_exists( $readme_path ) ) {
            $readme = file_get_contents( $readme_path );
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Documentation', 'api-to-sms' ); ?></h1>

            <div class="shsms-docs">
                <div class="shsms-docs-section">
                    <h2><?php esc_html_e( 'Quick Start', 'api-to-sms' ); ?></h2>
                    <ol>
                        <li><?php esc_html_e( 'Go to Settings and enter your SelfHosted SMS API Token (from apitosms.com).', 'api-to-sms' ); ?></li>
                        <li><?php esc_html_e( 'Test the connection to ensure it works.', 'api-to-sms' ); ?></li>
                        <li><?php esc_html_e( 'Configure which order statuses should trigger SMS notifications.', 'api-to-sms' ); ?></li>
                        <li><?php esc_html_e( 'Customize your message templates for each status.', 'api-to-sms' ); ?></li>
                    </ol>
                </div>

                <div class="shsms-docs-section">
                    <h2><?php esc_html_e( 'Available Placeholders', 'api-to-sms' ); ?></h2>
                    <table class="widefat">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Placeholder', 'api-to-sms' ); ?></th>
                                <th><?php esc_html_e( 'Description', 'api-to-sms' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( SHSMS_Message::get_available_placeholders() as $key => $desc ) : ?>
                                <tr>
                                    <td><code>{<?php echo esc_html( $key ); ?>}</code></td>
                                    <td><?php echo esc_html( $desc ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="shsms-docs-section">
                    <h2><?php esc_html_e( 'Developer API', 'api-to-sms' ); ?></h2>
                    <p><?php esc_html_e( 'Use these functions to send SMS from your own code:', 'api-to-sms' ); ?></p>

                    <h3><?php esc_html_e( 'Send a single SMS', 'api-to-sms' ); ?></h3>
                    <pre><code>// Send SMS to a phone number
$result = shsms_send_sms( '+1234567890', 'Hello from WordPress!' );

if ( is_wp_error( $result ) ) {
    echo 'Error: ' . $result->get_error_message();
} else {
    echo 'SMS queued successfully!';
}</code></pre>

                    <h3><?php esc_html_e( 'Send SMS to WooCommerce order', 'api-to-sms' ); ?></h3>
                    <pre><code>// Send SMS with order placeholders
$result = shsms_send_order_sms(
    $order_id,
    'Hi {customer_name}, your order #{order_id} is ready for pickup!'
);</code></pre>

                    <h3><?php esc_html_e( 'Send SMS to WordPress user', 'api-to-sms' ); ?></h3>
                    <pre><code>// Send SMS to user with placeholders
$result = shsms_send_user_sms(
    $user_id,
    'Welcome {first_name}! Your account is ready.',
    '+1234567890' // Optional - uses billing_phone meta if not provided
);</code></pre>

                    <h3><?php esc_html_e( 'Send bulk SMS', 'api-to-sms' ); ?></h3>
                    <pre><code>$messages = array(
    array( 'phone' => '+1234567890', 'message' => 'Hello!' ),
    array( 'phone' => '+0987654321', 'message' => 'Hi there!' ),
);
$result = shsms_send_bulk( $messages );</code></pre>

                    <h3><?php esc_html_e( 'Check if SMS is available', 'api-to-sms' ); ?></h3>
                    <pre><code>if ( shsms_is_available() ) {
    // SMS is configured and ready
}</code></pre>
                </div>

                <div class="shsms-docs-section">
                    <h2><?php esc_html_e( 'Available Hooks', 'api-to-sms' ); ?></h2>

                    <h3><?php esc_html_e( 'Actions', 'api-to-sms' ); ?></h3>
                    <table class="widefat">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Hook', 'api-to-sms' ); ?></th>
                                <th><?php esc_html_e( 'Description', 'api-to-sms' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code>shsms_init</code></td>
                                <td><?php esc_html_e( 'Fires after plugin is initialized', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_before_send</code></td>
                                <td><?php esc_html_e( 'Fires before sending an SMS', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_after_send</code></td>
                                <td><?php esc_html_e( 'Fires after sending an SMS', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_send_success</code></td>
                                <td><?php esc_html_e( 'Fires when SMS is queued successfully', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_send_failed</code></td>
                                <td><?php esc_html_e( 'Fires when SMS sending fails', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_before_order_sms</code></td>
                                <td><?php esc_html_e( 'Fires before sending order SMS', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_after_order_sms</code></td>
                                <td><?php esc_html_e( 'Fires after sending order SMS', 'api-to-sms' ); ?></td>
                            </tr>
                        </tbody>
                    </table>

                    <h3><?php esc_html_e( 'Filters', 'api-to-sms' ); ?></h3>
                    <table class="widefat">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Hook', 'api-to-sms' ); ?></th>
                                <th><?php esc_html_e( 'Description', 'api-to-sms' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code>shsms_send_phone</code></td>
                                <td><?php esc_html_e( 'Filter phone number before sending', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_send_message</code></td>
                                <td><?php esc_html_e( 'Filter message text before sending', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_prepare_message</code></td>
                                <td><?php esc_html_e( 'Filter individual message before API call', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_order_placeholders</code></td>
                                <td><?php esc_html_e( 'Filter order placeholders', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_user_placeholders</code></td>
                                <td><?php esc_html_e( 'Filter user placeholders', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_parsed_message</code></td>
                                <td><?php esc_html_e( 'Filter final parsed message', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_should_send_order_sms</code></td>
                                <td><?php esc_html_e( 'Control whether to send order SMS', 'api-to-sms' ); ?></td>
                            </tr>
                            <tr>
                                <td><code>shsms_order_status_template</code></td>
                                <td><?php esc_html_e( 'Filter message template for order status', 'api-to-sms' ); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="shsms-docs-section">
                    <h2><?php esc_html_e( 'Example: Custom Order Status SMS', 'api-to-sms' ); ?></h2>
                    <pre><code>// Send custom SMS when order is marked as shipped
add_action( 'woocommerce_order_status_shipped', function( $order_id ) {
    $order = wc_get_order( $order_id );

    // Get tracking info from your shipping plugin
    $tracking_number = $order->get_meta( '_tracking_number' );
    $tracking_url = $order->get_meta( '_tracking_url' );

    $message = SHSMS_Message::from_template(
        'Hi {customer_name}, your order #{order_id} has shipped! ' .
        'Track at: ' . $tracking_url
    )
        ->set_from_order( $order )
        ->parse();

    shsms_send_sms( $order->get_billing_phone(), $message );
});</code></pre>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Test API connection.
     */
    public function ajax_test_connection() {
        check_ajax_referer( 'shsms_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'api-to-sms' ) ) );
        }

        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

        $api    = new SHSMS_API_Client();
        $result = $api->test_connection( $token );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array( 'message' => __( 'Connection successful!', 'api-to-sms' ) ) );
    }

    /**
     * AJAX: Send test SMS.
     */
    public function ajax_send_test_sms() {
        check_ajax_referer( 'shsms_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'api-to-sms' ) ) );
        }

        $phone   = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

        if ( empty( $phone ) || empty( $message ) ) {
            wp_send_json_error( array( 'message' => __( 'Phone and message are required.', 'api-to-sms' ) ) );
        }

        $result = shsms_send_sms( $phone, $message );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => __( 'SMS sent successfully!', 'api-to-sms' ),
            'queued'  => isset( $result['queued'] ) ? $result['queued'] : 1,
        ) );
    }

    /**
     * AJAX handler for getting default message templates.
     */
    public function ajax_get_default_templates() {
        check_ajax_referer( 'shsms_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'api-to-sms' ) ) );
        }

        $templates = array(
            'processing' => __( 'Hi {customer_name}, your order #{order_id} is now being processed. Thank you for shopping with {shop_name}!', 'api-to-sms' ),
            'completed'  => __( 'Hi {customer_name}, your order #{order_id} has been completed. Thank you for shopping with {shop_name}!', 'api-to-sms' ),
            'shipped'    => __( 'Hi {customer_name}, your order #{order_id} has been shipped! Track your package at: {tracking_url}', 'api-to-sms' ),
            'on-hold'    => __( 'Hi {customer_name}, your order #{order_id} is on hold. Please contact us for more information.', 'api-to-sms' ),
            'cancelled'  => __( 'Hi {customer_name}, your order #{order_id} has been cancelled. If you have questions, please contact us.', 'api-to-sms' ),
            'refunded'   => __( 'Hi {customer_name}, your order #{order_id} has been refunded. The refund will appear in your account shortly.', 'api-to-sms' ),
            'failed'     => __( 'Hi {customer_name}, there was an issue with your order #{order_id}. Please contact us for assistance.', 'api-to-sms' ),
            'pending'    => __( 'Hi {customer_name}, thank you for your order #{order_id}! We are awaiting payment confirmation.', 'api-to-sms' ),
        );

        wp_send_json_success( array( 'templates' => $templates ) );
    }
}
