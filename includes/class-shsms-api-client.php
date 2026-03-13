<?php
/**
 * SelfHosted SMS API Client
 *
 * Handles all communication with the SelfHosted SMS API.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * API Client class.
 */
class SHSMS_API_Client {

    /**
     * API base URL.
     *
     * @var string
     */
    private $api_url = 'https://apitosms.com';

    /**
     * API token.
     *
     * @var string
     */
    private $api_token;

    /**
     * Last error message.
     *
     * @var string
     */
    private $last_error = '';

    /**
     * Last response.
     *
     * @var array
     */
    private $last_response = array();

    /**
     * Constructor.
     */
    public function __construct() {
        $this->api_token = get_option( 'shsms_api_token', '' );
    }

    /**
     * Check if API is configured.
     *
     * @return bool
     */
    public function is_configured() {
        return ! empty( $this->api_token );
    }

    /**
     * Send a single SMS message.
     *
     * @param string $phone   Phone number (with or without + prefix).
     * @param string $message Message text (max 1000 characters).
     * @return array|WP_Error Response array on success, WP_Error on failure.
     */
    public function send( $phone, $message ) {
        return $this->send_bulk( array(
            array(
                'phone'   => $phone,
                'message' => $message,
            ),
        ) );
    }

    /**
     * Send multiple SMS messages.
     *
     * @param array $messages Array of messages. Each message should have 'phone' and 'message' keys.
     * @return array|WP_Error Response array on success, WP_Error on failure.
     */
    public function send_bulk( $messages ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'SelfHosted SMS API is not configured.', 'api-to-sms' ) );
        }

        if ( empty( $messages ) ) {
            return new WP_Error( 'empty_messages', __( 'No messages to send.', 'api-to-sms' ) );
        }

        // Validate and prepare messages
        $prepared = array();
        $errors   = array();

        foreach ( $messages as $index => $msg ) {
            $phone   = isset( $msg['phone'] ) ? $this->sanitize_phone( $msg['phone'] ) : '';
            $text    = isset( $msg['message'] ) ? $msg['message'] : ( isset( $msg['text'] ) ? $msg['text'] : '' );

            // Validate phone
            if ( ! $this->validate_phone( $phone ) ) {
                $errors[] = sprintf(
                    /* translators: %d: message index */
                    __( 'Message %d: Invalid phone number format.', 'api-to-sms' ),
                    $index + 1
                );
                continue;
            }

            // Validate message
            if ( empty( $text ) ) {
                $errors[] = sprintf(
                    /* translators: %d: message index */
                    __( 'Message %d: Message text is required.', 'api-to-sms' ),
                    $index + 1
                );
                continue;
            }

            if ( strlen( $text ) > 1000 ) {
                $text = substr( $text, 0, 1000 );
            }

            /**
             * Filter the message before sending.
             *
             * @since 1.0.0
             * @param array $message The message data.
             * @param int   $index   The message index.
             */
            $prepared[] = apply_filters( 'shsms_prepare_message', array(
                'phone'   => $phone,
                'message' => $text,
            ), $index );
        }

        if ( empty( $prepared ) ) {
            return new WP_Error( 'validation_failed', __( 'All messages failed validation.', 'api-to-sms' ), $errors );
        }

        /**
         * Filter all messages before sending to API.
         *
         * @since 1.0.0
         * @param array $prepared The prepared messages.
         */
        $prepared = apply_filters( 'shsms_before_send_bulk', $prepared );

        // Make API request
        $response = $this->request( 'queue', array(
            'messages' => $prepared,
        ) );

        if ( is_wp_error( $response ) ) {
            /**
             * Fires when SMS sending fails.
             *
             * @since 1.0.0
             * @param WP_Error $response The error object.
             * @param array    $prepared The messages that were attempted.
             */
            do_action( 'shsms_send_failed', $response, $prepared );
            return $response;
        }

        /**
         * Fires after SMS messages are successfully queued.
         *
         * @since 1.0.0
         * @param array $response The API response.
         * @param array $prepared The messages that were sent.
         */
        do_action( 'shsms_send_success', $response, $prepared );

        return $response;
    }

    /**
     * Get pending messages from the server.
     *
     * @param int $limit Maximum number of messages to retrieve (1-200).
     * @return array|WP_Error
     */
    public function get_messages( $limit = 20 ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'SelfHosted SMS API is not configured.', 'api-to-sms' ) );
        }

        $limit = max( 1, min( 200, intval( $limit ) ) );

        return $this->request( 'get_messages', array(), 'GET', array( 'limit' => $limit ) );
    }

    /**
     * Update message status.
     *
     * @param string $hash   Message hash.
     * @param int    $status Status code (2 = success, 3 = fail).
     * @param string $device Device name (optional).
     * @return array|WP_Error
     */
    public function update_status( $hash, $status, $device = '' ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'SelfHosted SMS API is not configured.', 'api-to-sms' ) );
        }

        $data = array( 'status' => intval( $status ) );

        if ( ! empty( $device ) ) {
            $data['device'] = substr( $device, 0, 15 );
        }

        return $this->request( 'status/' . $hash, $data );
    }

    /**
     * Batch update message statuses.
     *
     * @param array  $messages Array of messages with 'hash' and 'status' keys.
     * @param string $device   Device name (optional).
     * @return array|WP_Error
     */
    public function update_status_bulk( $messages, $device = '' ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'SelfHosted SMS API is not configured.', 'api-to-sms' ) );
        }

        $data = array( 'messages' => $messages );

        if ( ! empty( $device ) ) {
            $data['device'] = substr( $device, 0, 15 );
        }

        return $this->request( 'status', $data );
    }

    /**
     * Test API connection.
     *
     * @param string $token API token to test (optional, uses stored token if empty).
     * @return bool|WP_Error True on success, WP_Error on failure.
     */
    public function test_connection( $token = '' ) {
        $original_token = $this->api_token;

        if ( ! empty( $token ) ) {
            $this->api_token = $token;
        }

        if ( ! $this->is_configured() ) {
            $this->api_token = $original_token;
            return new WP_Error( 'not_configured', __( 'API token is required.', 'api-to-sms' ) );
        }

        // Try to get messages (read-only operation)
        $response = $this->request( 'get_messages', array(), 'GET', array( 'limit' => 1 ) );

        $this->api_token = $original_token;

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        return true;
    }

    /**
     * Make API request.
     *
     * @param string $endpoint API endpoint.
     * @param array  $body     Request body.
     * @param string $method   HTTP method.
     * @param array  $query    Query parameters.
     * @return array|WP_Error
     */
    private function request( $endpoint, $body = array(), $method = 'POST', $query = array() ) {
        $url = sprintf( '%s/api/%s/%s', $this->api_url, $this->api_token, $endpoint );

        if ( ! empty( $query ) ) {
            $url = add_query_arg( $query, $url );
        }

        $args = array(
            'method'  => $method,
            'timeout' => 30,
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                'User-Agent'   => 'ApiToSMS-WordPress/' . SHSMS_VERSION,
            ),
        );

        if ( ! empty( $body ) && 'GET' !== $method ) {
            $args['body'] = wp_json_encode( $body );
        }

        /**
         * Filter the API request arguments.
         *
         * @since 1.0.0
         * @param array  $args     Request arguments.
         * @param string $endpoint The API endpoint.
         * @param array  $body     The request body.
         */
        $args = apply_filters( 'shsms_api_request_args', $args, $endpoint, $body );

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            $this->last_error = $response->get_error_message();
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        $this->last_response = array(
            'code' => $code,
            'body' => $data,
        );

        if ( $code >= 400 ) {
            $error_message = isset( $data['error'] ) ? $data['error'] : __( 'Unknown API error.', 'api-to-sms' );
            $error_code    = isset( $data['code'] ) ? $data['code'] : 'api_error';

            $this->last_error = $error_message;

            return new WP_Error( $error_code, $error_message, array(
                'status'   => $code,
                'response' => $data,
            ) );
        }

        return $data;
    }

    /**
     * Sanitize phone number.
     *
     * @param string $phone Phone number.
     * @return string
     */
    public function sanitize_phone( $phone ) {
        // Remove all non-numeric characters except leading +
        $phone = preg_replace( '/[^0-9+]/', '', $phone );

        // Ensure only one + at the start
        if ( strpos( $phone, '+' ) !== false ) {
            $phone = '+' . str_replace( '+', '', $phone );
        }

        return $phone;
    }

    /**
     * Validate phone number.
     *
     * @param string $phone Phone number.
     * @return bool
     */
    public function validate_phone( $phone ) {
        // Must be 6-20 digits, optionally starting with +
        return (bool) preg_match( '/^\+?[0-9]{6,20}$/', $phone );
    }

    /**
     * Get last error message.
     *
     * @return string
     */
    public function get_last_error() {
        return $this->last_error;
    }

    /**
     * Get last response.
     *
     * @return array
     */
    public function get_last_response() {
        return $this->last_response;
    }
}
