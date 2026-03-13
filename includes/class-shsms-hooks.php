<?php
/**
 * SelfHosted SMS Developer Hooks
 *
 * Provides a clean API for developers to send SMS from their plugins/themes.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Developer Hooks class.
 *
 * This class provides a simplified API for other developers to send SMS
 * using the SelfHosted SMS plugin. All functions are available both as
 * static methods and as WordPress functions.
 */
class SHSMS_Hooks {

    /**
     * Send an SMS message.
     *
     * @param string $phone   Phone number.
     * @param string $message Message text.
     * @return array|WP_Error Response on success, WP_Error on failure.
     *
     * @example
     * // Using the function
     * $result = shsms_send_sms( '+1234567890', 'Hello from WordPress!' );
     *
     * // Using the static method
     * $result = SHSMS_Hooks::send( '+1234567890', 'Hello from WordPress!' );
     */
    public static function send( $phone, $message ) {
        /**
         * Filter the phone number before sending.
         *
         * @since 1.0.0
         * @param string $phone   The phone number.
         * @param string $message The message text.
         */
        $phone = apply_filters( 'shsms_send_phone', $phone, $message );

        /**
         * Filter the message text before sending.
         *
         * @since 1.0.0
         * @param string $message The message text.
         * @param string $phone   The phone number.
         */
        $message = apply_filters( 'shsms_send_message', $message, $phone );

        /**
         * Fires before an SMS is sent.
         *
         * @since 1.0.0
         * @param string $phone   The phone number.
         * @param string $message The message text.
         */
        do_action( 'shsms_before_send', $phone, $message );

        $api    = SHSMS()->api;
        $result = $api->send( $phone, $message );

        // Log the message
        self::log_message( $phone, $message, $result );

        /**
         * Fires after an SMS is sent.
         *
         * @since 1.0.0
         * @param string         $phone   The phone number.
         * @param string         $message The message text.
         * @param array|WP_Error $result  The API response or error.
         */
        do_action( 'shsms_after_send', $phone, $message, $result );

        return $result;
    }

    /**
     * Send multiple SMS messages.
     *
     * @param array $messages Array of messages with 'phone' and 'message' keys.
     * @return array|WP_Error Response on success, WP_Error on failure.
     *
     * @example
     * $messages = array(
     *     array( 'phone' => '+1234567890', 'message' => 'Hello!' ),
     *     array( 'phone' => '+0987654321', 'message' => 'Hi there!' ),
     * );
     * $result = shsms_send_bulk( $messages );
     */
    public static function send_bulk( $messages ) {
        /**
         * Filter the messages array before sending.
         *
         * @since 1.0.0
         * @param array $messages The messages to send.
         */
        $messages = apply_filters( 'shsms_send_bulk_messages', $messages );

        /**
         * Fires before bulk SMS is sent.
         *
         * @since 1.0.0
         * @param array $messages The messages to send.
         */
        do_action( 'shsms_before_send_bulk', $messages );

        $api    = SHSMS()->api;
        $result = $api->send_bulk( $messages );

        // Log messages
        foreach ( $messages as $msg ) {
            self::log_message(
                isset( $msg['phone'] ) ? $msg['phone'] : '',
                isset( $msg['message'] ) ? $msg['message'] : '',
                $result
            );
        }

        /**
         * Fires after bulk SMS is sent.
         *
         * @since 1.0.0
         * @param array          $messages The messages that were sent.
         * @param array|WP_Error $result   The API response or error.
         */
        do_action( 'shsms_after_send_bulk', $messages, $result );

        return $result;
    }

    /**
     * Send SMS to a WooCommerce order's customer.
     *
     * @param int|WC_Order $order   Order ID or object.
     * @param string       $message Message text (supports placeholders).
     * @return array|WP_Error Response on success, WP_Error on failure.
     *
     * @example
     * // Send with placeholders
     * shsms_send_order_sms( 123, 'Hi {customer_name}, your order #{order_id} is ready!' );
     */
    public static function send_order_sms( $order, $message ) {
        if ( is_numeric( $order ) ) {
            $order = wc_get_order( $order );
        }

        if ( ! $order instanceof WC_Order ) {
            return new WP_Error( 'invalid_order', __( 'Invalid order.', 'api-to-sms' ) );
        }

        $phone = $order->get_billing_phone();

        if ( empty( $phone ) ) {
            return new WP_Error( 'no_phone', __( 'Order has no billing phone number.', 'api-to-sms' ) );
        }

        // Parse message with order placeholders
        $parsed_message = SHSMS_Message::from_template( $message )
            ->set_from_order( $order )
            ->parse();

        /**
         * Fires before an order SMS is sent.
         *
         * @since 1.0.0
         * @param WC_Order $order   The order object.
         * @param string   $message The parsed message.
         */
        do_action( 'shsms_before_order_sms', $order, $parsed_message );

        $result = self::send( $phone, $parsed_message );

        // Update log with order ID
        if ( ! is_wp_error( $result ) ) {
            self::update_log_order_id( $phone, $order->get_id() );
        }

        /**
         * Fires after an order SMS is sent.
         *
         * @since 1.0.0
         * @param WC_Order       $order   The order object.
         * @param string         $message The parsed message.
         * @param array|WP_Error $result  The API response or error.
         */
        do_action( 'shsms_after_order_sms', $order, $parsed_message, $result );

        return $result;
    }

    /**
     * Send SMS to a WordPress user.
     *
     * @param int|WP_User $user    User ID or object.
     * @param string      $message Message text (supports placeholders).
     * @param string      $phone   Phone number (optional, uses user meta if not provided).
     * @return array|WP_Error Response on success, WP_Error on failure.
     *
     * @example
     * shsms_send_user_sms( 1, 'Welcome {first_name}!', '+1234567890' );
     */
    public static function send_user_sms( $user, $message, $phone = '' ) {
        if ( is_numeric( $user ) ) {
            $user = get_user_by( 'id', $user );
        }

        if ( ! $user instanceof WP_User ) {
            return new WP_Error( 'invalid_user', __( 'Invalid user.', 'api-to-sms' ) );
        }

        // Try to get phone from user meta if not provided
        if ( empty( $phone ) ) {
            $phone = get_user_meta( $user->ID, 'billing_phone', true );
        }

        if ( empty( $phone ) ) {
            $phone = get_user_meta( $user->ID, 'phone', true );
        }

        if ( empty( $phone ) ) {
            return new WP_Error( 'no_phone', __( 'User has no phone number.', 'api-to-sms' ) );
        }

        // Parse message with user placeholders
        $parsed_message = SHSMS_Message::from_template( $message )
            ->set_from_user( $user )
            ->parse();

        /**
         * Fires before a user SMS is sent.
         *
         * @since 1.0.0
         * @param WP_User $user    The user object.
         * @param string  $message The parsed message.
         */
        do_action( 'shsms_before_user_sms', $user, $parsed_message );

        $result = self::send( $phone, $parsed_message );

        // Update log with user ID
        if ( ! is_wp_error( $result ) ) {
            self::update_log_user_id( $phone, $user->ID );
        }

        /**
         * Fires after a user SMS is sent.
         *
         * @since 1.0.0
         * @param WP_User        $user    The user object.
         * @param string         $message The parsed message.
         * @param array|WP_Error $result  The API response or error.
         */
        do_action( 'shsms_after_user_sms', $user, $parsed_message, $result );

        return $result;
    }

    /**
     * Log an SMS message to the database.
     *
     * @param string         $phone   Phone number.
     * @param string         $message Message text.
     * @param array|WP_Error $result  API response or error.
     */
    private static function log_message( $phone, $message, $result ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'shsms_log';

        $data = array(
            'phone'      => $phone,
            'message'    => $message,
            'status'     => is_wp_error( $result ) ? 'failed' : 'queued',
            'created_at' => current_time( 'mysql' ),
        );

        if ( is_wp_error( $result ) ) {
            $data['error_message'] = $result->get_error_message();
        } elseif ( isset( $result['items'] ) && ! empty( $result['items'] ) ) {
            $data['message_hash'] = $result['items'][0]['hash'] ?? '';
        }

        $wpdb->insert( $table_name, $data );
    }

    /**
     * Update log entry with order ID.
     *
     * @param string $phone    Phone number.
     * @param int    $order_id Order ID.
     */
    private static function update_log_order_id( $phone, $order_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'shsms_log';

        $wpdb->update(
            $table_name,
            array( 'order_id' => $order_id ),
            array( 'phone' => $phone ),
            array( '%d' ),
            array( '%s' )
        );
    }

    /**
     * Update log entry with user ID.
     *
     * @param string $phone   Phone number.
     * @param int    $user_id User ID.
     */
    private static function update_log_user_id( $phone, $user_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'shsms_log';

        $wpdb->update(
            $table_name,
            array( 'user_id' => $user_id ),
            array( 'phone' => $phone ),
            array( '%d' ),
            array( '%s' )
        );
    }

    /**
     * Check if SMS sending is available.
     *
     * @return bool
     */
    public static function is_available() {
        return SHSMS()->api->is_configured();
    }

    /**
     * Get remaining SMS quota (if applicable).
     *
     * @return int|string Number of remaining SMS or 'unlimited'.
     */
    public static function get_remaining() {
        /**
         * Filter the remaining SMS count.
         *
         * @since 1.0.0
         * @param string $remaining The remaining count ('unlimited' by default).
         */
        return apply_filters( 'shsms_remaining_sms', 'unlimited' );
    }
}

// Register global functions for easier access

if ( ! function_exists( 'shsms_send_sms' ) ) {
    /**
     * Send an SMS message.
     *
     * @param string $phone   Phone number.
     * @param string $message Message text.
     * @return array|WP_Error
     */
    function shsms_send_sms( $phone, $message ) {
        return SHSMS_Hooks::send( $phone, $message );
    }
}

if ( ! function_exists( 'shsms_send_bulk' ) ) {
    /**
     * Send multiple SMS messages.
     *
     * @param array $messages Array of messages.
     * @return array|WP_Error
     */
    function shsms_send_bulk( $messages ) {
        return SHSMS_Hooks::send_bulk( $messages );
    }
}

if ( ! function_exists( 'shsms_send_order_sms' ) ) {
    /**
     * Send SMS to order customer.
     *
     * @param int|WC_Order $order   Order ID or object.
     * @param string       $message Message text.
     * @return array|WP_Error
     */
    function shsms_send_order_sms( $order, $message ) {
        return SHSMS_Hooks::send_order_sms( $order, $message );
    }
}

if ( ! function_exists( 'shsms_send_user_sms' ) ) {
    /**
     * Send SMS to WordPress user.
     *
     * @param int|WP_User $user    User ID or object.
     * @param string      $message Message text.
     * @param string      $phone   Phone number (optional).
     * @return array|WP_Error
     */
    function shsms_send_user_sms( $user, $message, $phone = '' ) {
        return SHSMS_Hooks::send_user_sms( $user, $message, $phone );
    }
}

if ( ! function_exists( 'shsms_is_available' ) ) {
    /**
     * Check if SMS sending is available.
     *
     * @return bool
     */
    function shsms_is_available() {
        return SHSMS_Hooks::is_available();
    }
}
