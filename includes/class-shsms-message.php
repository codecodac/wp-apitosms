<?php
/**
 * SelfHosted SMS Message
 *
 * Handles message template parsing and placeholder replacement.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Message class.
 */
class SHSMS_Message {

    /**
     * Message template.
     *
     * @var string
     */
    private $template;

    /**
     * Placeholder values.
     *
     * @var array
     */
    private $placeholders = array();

    /**
     * Constructor.
     *
     * @param string $template Message template with placeholders.
     */
    public function __construct( $template = '' ) {
        $this->template = $template;
    }

    /**
     * Set the message template.
     *
     * @param string $template Message template.
     * @return self
     */
    public function set_template( $template ) {
        $this->template = $template;
        return $this;
    }

    /**
     * Set a placeholder value.
     *
     * @param string $key   Placeholder key (without braces).
     * @param string $value Placeholder value.
     * @return self
     */
    public function set( $key, $value ) {
        $this->placeholders[ $key ] = $value;
        return $this;
    }

    /**
     * Set multiple placeholder values.
     *
     * @param array $placeholders Key-value pairs of placeholders.
     * @return self
     */
    public function set_many( $placeholders ) {
        foreach ( $placeholders as $key => $value ) {
            $this->set( $key, $value );
        }
        return $this;
    }

    /**
     * Set placeholders from a WooCommerce order.
     *
     * @param WC_Order $order WooCommerce order object.
     * @return self
     */
    public function set_from_order( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return $this;
        }

        $placeholders = array(
            'order_id'         => $order->get_order_number(),
            'order_number'     => $order->get_order_number(),
            'order_total'      => $order->get_formatted_order_total(),
            'order_date'       => wc_format_datetime( $order->get_date_created() ),
            'order_status'     => wc_get_order_status_name( $order->get_status() ),
            'customer_name'    => $order->get_billing_first_name(),
            'customer_first'   => $order->get_billing_first_name(),
            'customer_last'    => $order->get_billing_last_name(),
            'customer_full'    => $order->get_formatted_billing_full_name(),
            'customer_email'   => $order->get_billing_email(),
            'customer_phone'   => $order->get_billing_phone(),
            'billing_address'  => $order->get_formatted_billing_address(),
            'shipping_address' => $order->get_formatted_shipping_address(),
            'payment_method'   => $order->get_payment_method_title(),
            'shipping_method'  => $order->get_shipping_method(),
            'item_count'       => $order->get_item_count(),
            'shop_name'        => get_bloginfo( 'name' ),
            'shop_url'         => home_url(),
            'order_url'        => $order->get_view_order_url(),
        );

        // Add tracking info if available (common meta keys)
        $tracking_number = $order->get_meta( '_tracking_number' );
        if ( empty( $tracking_number ) ) {
            $tracking_number = $order->get_meta( 'tracking_number' );
        }
        $placeholders['tracking_number'] = $tracking_number ?: '';

        $tracking_url = $order->get_meta( '_tracking_url' );
        if ( empty( $tracking_url ) ) {
            $tracking_url = $order->get_meta( 'tracking_url' );
        }
        $placeholders['tracking_url'] = $tracking_url ?: '';

        // Get first product name
        $items = $order->get_items();
        if ( ! empty( $items ) ) {
            $first_item                  = reset( $items );
            $placeholders['first_item']  = $first_item->get_name();
            $placeholders['items_count'] = count( $items );
        } else {
            $placeholders['first_item']  = '';
            $placeholders['items_count'] = 0;
        }

        /**
         * Filter the placeholders extracted from an order.
         *
         * @since 1.0.0
         * @param array    $placeholders The placeholder values.
         * @param WC_Order $order        The order object.
         */
        $placeholders = apply_filters( 'shsms_order_placeholders', $placeholders, $order );

        return $this->set_many( $placeholders );
    }

    /**
     * Set placeholders from a WordPress user.
     *
     * @param WP_User|int $user User object or ID.
     * @return self
     */
    public function set_from_user( $user ) {
        if ( is_numeric( $user ) ) {
            $user = get_user_by( 'id', $user );
        }

        if ( ! $user instanceof WP_User ) {
            return $this;
        }

        $placeholders = array(
            'user_id'       => $user->ID,
            'username'      => $user->user_login,
            'user_email'    => $user->user_email,
            'user_name'     => $user->display_name,
            'first_name'    => $user->first_name,
            'last_name'     => $user->last_name,
            'user_url'      => $user->user_url,
            'register_date' => date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ),
        );

        /**
         * Filter the placeholders extracted from a user.
         *
         * @since 1.0.0
         * @param array   $placeholders The placeholder values.
         * @param WP_User $user         The user object.
         */
        $placeholders = apply_filters( 'shsms_user_placeholders', $placeholders, $user );

        return $this->set_many( $placeholders );
    }

    /**
     * Parse the template and replace placeholders.
     *
     * @return string The parsed message.
     */
    public function parse() {
        $message = $this->template;

        /**
         * Filter the placeholders before parsing.
         *
         * @since 1.0.0
         * @param array  $placeholders The placeholder values.
         * @param string $template     The message template.
         */
        $placeholders = apply_filters( 'shsms_message_placeholders', $this->placeholders, $this->template );

        foreach ( $placeholders as $key => $value ) {
            $message = str_replace( '{' . $key . '}', $value, $message );
        }

        // Remove any remaining placeholders
        $message = preg_replace( '/\{[a-z_]+\}/', '', $message );

        // Clean up extra whitespace
        $message = preg_replace( '/\s+/', ' ', $message );
        $message = trim( $message );

        /**
         * Filter the final parsed message.
         *
         * @since 1.0.0
         * @param string $message      The parsed message.
         * @param string $template     The original template.
         * @param array  $placeholders The placeholder values used.
         */
        return apply_filters( 'shsms_parsed_message', $message, $this->template, $placeholders );
    }

    /**
     * Get all available placeholders.
     *
     * @return array List of placeholder keys and descriptions.
     */
    public static function get_available_placeholders() {
        $placeholders = array(
            // Order placeholders
            'order_id'         => __( 'Order ID/Number', 'api-to-sms' ),
            'order_number'     => __( 'Order Number', 'api-to-sms' ),
            'order_total'      => __( 'Order Total (formatted)', 'api-to-sms' ),
            'order_date'       => __( 'Order Date', 'api-to-sms' ),
            'order_status'     => __( 'Order Status', 'api-to-sms' ),
            'customer_name'    => __( 'Customer First Name', 'api-to-sms' ),
            'customer_first'   => __( 'Customer First Name', 'api-to-sms' ),
            'customer_last'    => __( 'Customer Last Name', 'api-to-sms' ),
            'customer_full'    => __( 'Customer Full Name', 'api-to-sms' ),
            'customer_email'   => __( 'Customer Email', 'api-to-sms' ),
            'customer_phone'   => __( 'Customer Phone', 'api-to-sms' ),
            'billing_address'  => __( 'Billing Address', 'api-to-sms' ),
            'shipping_address' => __( 'Shipping Address', 'api-to-sms' ),
            'payment_method'   => __( 'Payment Method', 'api-to-sms' ),
            'shipping_method'  => __( 'Shipping Method', 'api-to-sms' ),
            'item_count'       => __( 'Number of Items', 'api-to-sms' ),
            'first_item'       => __( 'First Item Name', 'api-to-sms' ),
            'tracking_number'  => __( 'Tracking Number', 'api-to-sms' ),
            'tracking_url'     => __( 'Tracking URL', 'api-to-sms' ),
            'order_url'        => __( 'Order View URL', 'api-to-sms' ),

            // Shop placeholders
            'shop_name'        => __( 'Shop Name', 'api-to-sms' ),
            'shop_url'         => __( 'Shop URL', 'api-to-sms' ),

            // User placeholders
            'user_id'          => __( 'User ID', 'api-to-sms' ),
            'username'         => __( 'Username', 'api-to-sms' ),
            'user_email'       => __( 'User Email', 'api-to-sms' ),
            'user_name'        => __( 'Display Name', 'api-to-sms' ),
            'first_name'       => __( 'First Name', 'api-to-sms' ),
            'last_name'        => __( 'Last Name', 'api-to-sms' ),
        );

        /**
         * Filter available message placeholders.
         *
         * @since 1.0.0
         * @param array $placeholders List of placeholder keys and descriptions.
         */
        return apply_filters( 'shsms_available_placeholders', $placeholders );
    }

    /**
     * Create message from template string.
     *
     * @param string $template Message template.
     * @return self
     */
    public static function from_template( $template ) {
        return new self( $template );
    }
}
