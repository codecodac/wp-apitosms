<?php
/**
 * SelfHosted SMS WooCommerce Integration
 *
 * Handles automatic SMS notifications for WooCommerce orders.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration class.
 */
class SHSMS_WooCommerce {

    /**
     * API client instance.
     *
     * @var SHSMS_API_Client
     */
    private $api;

    /**
     * Order statuses that trigger notifications.
     *
     * @var array
     */
    private $enabled_statuses = array();

    /**
     * Constructor.
     *
     * @param SHSMS_API_Client $api API client instance.
     */
    public function __construct( SHSMS_API_Client $api ) {
        $this->api              = $api;
        $this->enabled_statuses = get_option( 'shsms_order_statuses', array( 'processing', 'completed' ) );

        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        // Only hook if notifications are enabled
        if ( 'yes' !== get_option( 'shsms_enable_order_notifications', 'yes' ) ) {
            return;
        }

        // Order status change hooks
        add_action( 'woocommerce_order_status_changed', array( $this, 'on_order_status_changed' ), 10, 4 );

        // New order hook (for admin notifications)
        add_action( 'woocommerce_new_order', array( $this, 'on_new_order' ), 10, 2 );

        // Add phone validation
        add_action( 'woocommerce_checkout_process', array( $this, 'validate_phone_at_checkout' ) );

        // Add SMS opt-out option at checkout
        add_action( 'woocommerce_review_order_before_submit', array( $this, 'add_sms_opt_out_checkbox' ) );
        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_sms_opt_out' ) );

        // Add meta box to order page
        add_action( 'add_meta_boxes', array( $this, 'add_order_meta_box' ) );

        // AJAX handler for sending test SMS from order page
        add_action( 'wp_ajax_shsms_send_order_sms', array( $this, 'ajax_send_order_sms' ) );

        // Add custom order status if needed
        add_action( 'init', array( $this, 'register_custom_statuses' ) );
        add_filter( 'wc_order_statuses', array( $this, 'add_custom_statuses' ) );

        /**
         * Fires after WooCommerce hooks are initialized.
         *
         * @since 1.0.0
         * @param SHSMS_WooCommerce $this The WooCommerce integration instance.
         */
        do_action( 'shsms_woocommerce_init', $this );
    }

    /**
     * Handle order status changes.
     *
     * @param int      $order_id   Order ID.
     * @param string   $old_status Old status.
     * @param string   $new_status New status.
     * @param WC_Order $order      Order object.
     */
    public function on_order_status_changed( $order_id, $old_status, $new_status, $order ) {
        // Check if API is configured
        if ( ! $this->api->is_configured() ) {
            return;
        }

        // Check if this status triggers notifications
        if ( ! in_array( $new_status, $this->enabled_statuses, true ) ) {
            return;
        }

        // Check if customer opted out
        if ( $order->get_meta( '_shsms_opt_out' ) === 'yes' ) {
            /**
             * Fires when SMS is skipped due to opt-out.
             *
             * @since 1.0.0
             * @param WC_Order $order      The order object.
             * @param string   $new_status The new order status.
             */
            do_action( 'shsms_sms_skipped_opt_out', $order, $new_status );
            return;
        }

        // Get phone number
        $phone = $order->get_billing_phone();

        if ( empty( $phone ) ) {
            return;
        }

        // Get message template
        $templates = get_option( 'shsms_message_templates', array() );
        $template  = isset( $templates[ $new_status ] ) ? $templates[ $new_status ] : '';

        if ( empty( $template ) ) {
            // Use default template
            $template = sprintf(
                /* translators: %s: order status */
                __( 'Hi {customer_name}, your order #{order_id} status has been updated to: %s. Thank you for shopping with {shop_name}!', 'api-to-sms' ),
                wc_get_order_status_name( $new_status )
            );
        }

        /**
         * Filter the message template for an order status.
         *
         * @since 1.0.0
         * @param string   $template   The message template.
         * @param string   $new_status The new order status.
         * @param WC_Order $order      The order object.
         */
        $template = apply_filters( 'shsms_order_status_template', $template, $new_status, $order );

        /**
         * Filter whether to send SMS for this order status change.
         *
         * @since 1.0.0
         * @param bool     $send       Whether to send the SMS.
         * @param WC_Order $order      The order object.
         * @param string   $old_status The old order status.
         * @param string   $new_status The new order status.
         */
        if ( ! apply_filters( 'shsms_should_send_order_sms', true, $order, $old_status, $new_status ) ) {
            return;
        }

        // Send SMS
        $result = shsms_send_order_sms( $order, $template );

        // Log result
        if ( is_wp_error( $result ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: error message */
                    __( 'SelfHosted SMS: Failed to send notification - %s', 'api-to-sms' ),
                    $result->get_error_message()
                )
            );
        } else {
            $order->add_order_note(
                sprintf(
                    /* translators: %s: phone number */
                    __( 'SelfHosted SMS: Notification sent to %s', 'api-to-sms' ),
                    $phone
                )
            );
        }
    }

    /**
     * Handle new orders (for admin notifications).
     *
     * @param int      $order_id Order ID.
     * @param WC_Order $order    Order object.
     */
    public function on_new_order( $order_id, $order = null ) {
        if ( 'yes' !== get_option( 'shsms_admin_notifications', 'no' ) ) {
            return;
        }

        if ( ! $this->api->is_configured() ) {
            return;
        }

        $admin_phone = get_option( 'shsms_admin_phone', '' );

        if ( empty( $admin_phone ) ) {
            return;
        }

        if ( ! $order ) {
            $order = wc_get_order( $order_id );
        }

        if ( ! $order ) {
            return;
        }

        $message = SHSMS_Message::from_template(
            __( 'New order #{order_id} received! Customer: {customer_full}. Total: {order_total}', 'api-to-sms' )
        )
            ->set_from_order( $order )
            ->parse();

        /**
         * Filter the admin notification message.
         *
         * @since 1.0.0
         * @param string   $message The message text.
         * @param WC_Order $order   The order object.
         */
        $message = apply_filters( 'shsms_admin_new_order_message', $message, $order );

        shsms_send_sms( $admin_phone, $message );
    }

    /**
     * Validate phone number at checkout.
     */
    public function validate_phone_at_checkout() {
        if ( isset( $_POST['billing_phone'] ) ) {
            $phone = sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) );
            $phone = $this->api->sanitize_phone( $phone );

            if ( ! empty( $phone ) && ! $this->api->validate_phone( $phone ) ) {
                wc_add_notice(
                    __( 'Please enter a valid phone number for SMS notifications.', 'api-to-sms' ),
                    'error'
                );
            }
        }
    }

    /**
     * Add SMS opt-out checkbox at checkout.
     */
    public function add_sms_opt_out_checkbox() {
        if ( 'yes' !== get_option( 'shsms_show_opt_out', 'no' ) ) {
            return;
        }

        woocommerce_form_field( 'shsms_opt_out', array(
            'type'  => 'checkbox',
            'class' => array( 'form-row-wide' ),
            'label' => __( 'I do not want to receive SMS notifications about my order', 'api-to-sms' ),
        ) );
    }

    /**
     * Save SMS opt-out preference.
     *
     * @param int $order_id Order ID.
     */
    public function save_sms_opt_out( $order_id ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce checkout process.
        if ( isset( $_POST['shsms_opt_out'] ) && sanitize_text_field( wp_unslash( $_POST['shsms_opt_out'] ) ) ) {
            $order = wc_get_order( $order_id );
            if ( $order ) {
                $order->update_meta_data( '_shsms_opt_out', 'yes' );
                $order->save();
            }
        }
    }

    /**
     * Add meta box to order page.
     */
    public function add_order_meta_box() {
        $screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' )
            && wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
            ? wc_get_page_screen_id( 'shop-order' )
            : 'shop_order';

        add_meta_box(
            'shsms_order_sms',
            __( 'SelfHosted SMS', 'api-to-sms' ),
            array( $this, 'render_order_meta_box' ),
            $screen,
            'side',
            'default'
        );
    }

    /**
     * Render order meta box.
     *
     * @param WP_Post|WC_Order $post_or_order Post or order object.
     */
    public function render_order_meta_box( $post_or_order ) {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );

        if ( ! $order ) {
            return;
        }

        $phone = $order->get_billing_phone();
        ?>
        <div class="shsms-order-box">
            <p>
                <strong><?php esc_html_e( 'Phone:', 'api-to-sms' ); ?></strong>
                <?php echo esc_html( $phone ?: __( 'Not provided', 'api-to-sms' ) ); ?>
            </p>

            <?php if ( $order->get_meta( '_shsms_opt_out' ) === 'yes' ) : ?>
                <p class="shsms-opt-out-notice">
                    <?php esc_html_e( 'Customer opted out of SMS notifications.', 'api-to-sms' ); ?>
                </p>
            <?php endif; ?>

            <?php if ( $phone && $this->api->is_configured() ) : ?>
                <p>
                    <label for="shsms-custom-message">
                        <?php esc_html_e( 'Custom Message:', 'api-to-sms' ); ?>
                    </label>
                    <textarea id="shsms-custom-message" name="shsms_custom_message" rows="3" style="width: 100%;"></textarea>
                </p>
                <p>
                    <button type="button" class="button shsms-send-sms" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
                        <?php esc_html_e( 'Send SMS', 'api-to-sms' ); ?>
                    </button>
                    <span class="shsms-send-status"></span>
                </p>
                <script>
                    jQuery(function($) {
                        $('.shsms-send-sms').on('click', function() {
                            var $btn = $(this);
                            var $status = $btn.siblings('.shsms-send-status');
                            var orderId = $btn.data('order-id');
                            var message = $('#shsms-custom-message').val();

                            if (!message) {
                                alert('<?php esc_html_e( 'Please enter a message.', 'api-to-sms' ); ?>');
                                return;
                            }

                            $btn.prop('disabled', true);
                            $status.text('<?php esc_html_e( 'Sending...', 'api-to-sms' ); ?>');

                            $.post(ajaxurl, {
                                action: 'shsms_send_order_sms',
                                order_id: orderId,
                                message: message,
                                nonce: '<?php echo esc_js( wp_create_nonce( 'shsms_send_order_sms' ) ); ?>'
                            }, function(response) {
                                $btn.prop('disabled', false);
                                if (response.success) {
                                    $status.text('<?php esc_html_e( 'Sent!', 'api-to-sms' ); ?>');
                                    $('#shsms-custom-message').val('');
                                } else {
                                    $status.text(response.data.message || '<?php esc_html_e( 'Failed', 'api-to-sms' ); ?>');
                                }
                            }).fail(function() {
                                $btn.prop('disabled', false);
                                $status.text('<?php esc_html_e( 'Error', 'api-to-sms' ); ?>');
                            });
                        });
                    });
                </script>
            <?php elseif ( ! $this->api->is_configured() ) : ?>
                <p class="shsms-not-configured">
                    <?php
                    printf(
                        /* translators: %s: settings link */
                        esc_html__( 'SMS not configured. %s', 'api-to-sms' ),
                        '<a href="' . esc_url( admin_url( 'admin.php?page=shsms-settings' ) ) . '">' . esc_html__( 'Configure now', 'api-to-sms' ) . '</a>'
                    );
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * AJAX handler for sending SMS from order page.
     */
    public function ajax_send_order_sms() {
        check_ajax_referer( 'shsms_send_order_sms', 'nonce' );

        if ( ! current_user_can( 'edit_shop_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'api-to-sms' ) ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $message  = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

        if ( ! $order_id || ! $message ) {
            wp_send_json_error( array( 'message' => __( 'Invalid request.', 'api-to-sms' ) ) );
        }

        $result = shsms_send_order_sms( $order_id, $message );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array( 'message' => __( 'SMS sent successfully.', 'api-to-sms' ) ) );
    }

    /**
     * Register custom order statuses.
     */
    public function register_custom_statuses() {
        register_post_status( 'wc-shipped', array(
            'label'                     => _x( 'Shipped', 'Order status', 'api-to-sms' ),
            'public'                    => true,
            'exclude_from_search'       => false,
            'show_in_admin_all_list'    => true,
            'show_in_admin_status_list' => true,
            /* translators: %s: number of orders */
            'label_count'               => _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'api-to-sms' ),
        ) );
    }

    /**
     * Add custom statuses to WooCommerce.
     *
     * @param array $statuses Existing statuses.
     * @return array
     */
    public function add_custom_statuses( $statuses ) {
        $statuses['wc-shipped'] = _x( 'Shipped', 'Order status', 'api-to-sms' );
        return $statuses;
    }

    /**
     * Get available order statuses for notifications.
     *
     * @return array
     */
    public static function get_notification_statuses() {
        $statuses = wc_get_order_statuses();

        /**
         * Filter the available notification statuses.
         *
         * @since 1.0.0
         * @param array $statuses The available order statuses.
         */
        return apply_filters( 'shsms_notification_statuses', $statuses );
    }
}
