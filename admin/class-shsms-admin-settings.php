<?php
/**
 * SelfHosted SMS Admin Settings
 *
 * Handles the settings page and options.
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin Settings class.
 */
class SHSMS_Admin_Settings {

    /**
     * Settings sections.
     *
     * @var array
     */
    private $sections = array();

    /**
     * Settings fields.
     *
     * @var array
     */
    private $fields = array();

    /**
     * Constructor.
     */
    public function __construct() {
        $this->init_sections();
        $this->init_fields();

        add_action( 'admin_init', array( $this, 'register_settings' ) );
    }

    /**
     * Initialize sections.
     */
    private function init_sections() {
        $this->sections = array(
            'api'           => array(
                'title'       => __( 'API Settings', 'api-to-sms' ),
                'description' => __( 'Configure your SelfHosted SMS server connection.', 'api-to-sms' ),
            ),
            'notifications' => array(
                'title'       => __( 'Notification Settings', 'api-to-sms' ),
                'description' => __( 'Configure when and how SMS notifications are sent.', 'api-to-sms' ),
            ),
            'templates'     => array(
                'title'       => __( 'Message Templates', 'api-to-sms' ),
                'description' => __( 'Customize the SMS messages sent for each order status.', 'api-to-sms' ),
            ),
            'admin'         => array(
                'title'       => __( 'Admin Notifications', 'api-to-sms' ),
                'description' => __( 'Configure notifications sent to store administrators.', 'api-to-sms' ),
            ),
        );
    }

    /**
     * Initialize fields.
     */
    private function init_fields() {
        $this->fields = array(
            // API Settings
            'api_token' => array(
                'section'     => 'api',
                'title'       => __( 'API Token', 'api-to-sms' ),
                'type'        => 'password',
                'description' => __( 'Your 64-character API token from SelfHosted SMS. Get it from your account at apitosms.com', 'api-to-sms' ),
            ),

            // Notification Settings
            'enable_order_notifications' => array(
                'section'     => 'notifications',
                'title'       => __( 'Enable Order Notifications', 'api-to-sms' ),
                'type'        => 'checkbox',
                'label'       => __( 'Send SMS notifications when order status changes', 'api-to-sms' ),
                'default'     => 'yes',
            ),
            'order_statuses'             => array(
                'section'     => 'notifications',
                'title'       => __( 'Notify on Status', 'api-to-sms' ),
                'type'        => 'multicheck',
                'description' => __( 'Select which order statuses should trigger SMS notifications.', 'api-to-sms' ),
                'options'     => array(), // Populated dynamically
                'default'     => array( 'processing', 'completed' ),
            ),
            'show_opt_out'               => array(
                'section'     => 'notifications',
                'title'       => __( 'SMS Opt-out', 'api-to-sms' ),
                'type'        => 'checkbox',
                'label'       => __( 'Show opt-out checkbox at checkout', 'api-to-sms' ),
                'description' => __( 'Allow customers to opt out of SMS notifications.', 'api-to-sms' ),
                'default'     => 'no',
            ),

            // Admin Notifications
            'admin_notifications'        => array(
                'section'     => 'admin',
                'title'       => __( 'New Order Notifications', 'api-to-sms' ),
                'type'        => 'checkbox',
                'label'       => __( 'Send SMS to admin when new orders are placed', 'api-to-sms' ),
                'default'     => 'no',
            ),
            'admin_phone'                => array(
                'section'     => 'admin',
                'title'       => __( 'Admin Phone Number', 'api-to-sms' ),
                'type'        => 'tel',
                'description' => __( 'Phone number to receive admin notifications.', 'api-to-sms' ),
                'placeholder' => '+1234567890',
            ),
        );

        // Add message template fields for each status
        if ( function_exists( 'wc_get_order_statuses' ) ) {
            $statuses = wc_get_order_statuses();

            foreach ( $statuses as $status => $label ) {
                $status_key = str_replace( 'wc-', '', $status );

                $this->fields['order_statuses']['options'][ $status_key ] = $label;

                $this->fields[ 'template_' . $status_key ] = array(
                    'section'     => 'templates',
                    'title'       => $label,
                    'type'        => 'textarea',
                    'description' => sprintf(
                        /* translators: %s: status name */
                        __( 'Message sent when order status changes to %s.', 'api-to-sms' ),
                        $label
                    ),
                    'placeholder' => $this->get_default_template( $status_key ),
                    'rows'        => 3,
                );
            }
        }
    }

    /**
     * Get default template for a status.
     *
     * @param string $status Status key.
     * @return string
     */
    private function get_default_template( $status ) {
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

        return isset( $templates[ $status ] )
            ? $templates[ $status ]
            : __( 'Hi {customer_name}, your order #{order_id} status has been updated. Thank you for shopping with {shop_name}!', 'api-to-sms' );
    }

    /**
     * Register settings.
     */
    public function register_settings() {
        // Register sections
        foreach ( $this->sections as $id => $section ) {
            add_settings_section(
                'shsms_' . $id,
                $section['title'],
                function() use ( $section ) {
                    echo '<p>' . esc_html( $section['description'] ) . '</p>';
                },
                'shsms-settings'
            );
        }

        // Register fields
        foreach ( $this->fields as $id => $field ) {
            register_setting( 'shsms_settings', 'shsms_' . $id, array(
                'sanitize_callback' => array( $this, 'sanitize_' . $field['type'] ),
                'default'           => isset( $field['default'] ) ? $field['default'] : '',
            ) );

            add_settings_field(
                'shsms_' . $id,
                $field['title'],
                array( $this, 'render_field' ),
                'shsms-settings',
                'shsms_' . $field['section'],
                array_merge( $field, array( 'id' => $id ) )
            );
        }

        // Register template settings as an array
        register_setting( 'shsms_settings', 'shsms_message_templates', array(
            'sanitize_callback' => array( $this, 'sanitize_templates' ),
            'default'           => array(),
        ) );
    }

    /**
     * Render a settings field.
     *
     * @param array $args Field arguments.
     */
    public function render_field( $args ) {
        $id          = $args['id'];
        $type        = $args['type'];
        $value       = get_option( 'shsms_' . $id, isset( $args['default'] ) ? $args['default'] : '' );
        $description = isset( $args['description'] ) ? $args['description'] : '';
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        $label       = isset( $args['label'] ) ? $args['label'] : '';

        switch ( $type ) {
            case 'text':
            case 'url':
            case 'tel':
            case 'password':
                ?>
                <input
                    type="<?php echo esc_attr( $type ); ?>"
                    id="shsms_<?php echo esc_attr( $id ); ?>"
                    name="shsms_<?php echo esc_attr( $id ); ?>"
                    value="<?php echo esc_attr( $value ); ?>"
                    class="regular-text"
                    placeholder="<?php echo esc_attr( $placeholder ); ?>"
                >
                <?php
                break;

            case 'textarea':
                $templates = get_option( 'shsms_message_templates', array() );
                $status    = str_replace( 'template_', '', $id );
                // Use saved value, or fall back to default template.
                $value     = isset( $templates[ $status ] ) && '' !== $templates[ $status ]
                    ? $templates[ $status ]
                    : $placeholder;
                ?>
                <textarea
                    id="shsms_<?php echo esc_attr( $id ); ?>"
                    name="shsms_message_templates[<?php echo esc_attr( $status ); ?>]"
                    rows="<?php echo esc_attr( isset( $args['rows'] ) ? $args['rows'] : 5 ); ?>"
                    class="large-text"
                ><?php echo esc_textarea( $value ); ?></textarea>
                <?php
                break;

            case 'checkbox':
                ?>
                <label>
                    <input
                        type="checkbox"
                        id="shsms_<?php echo esc_attr( $id ); ?>"
                        name="shsms_<?php echo esc_attr( $id ); ?>"
                        value="yes"
                        <?php checked( $value, 'yes' ); ?>
                    >
                    <?php echo esc_html( $label ); ?>
                </label>
                <?php
                break;

            case 'multicheck':
                $options = isset( $args['options'] ) ? $args['options'] : array();
                $values  = is_array( $value ) ? $value : array();
                ?>
                <fieldset>
                    <?php foreach ( $options as $key => $option_label ) : ?>
                        <label style="display: block; margin-bottom: 5px;">
                            <input
                                type="checkbox"
                                name="shsms_<?php echo esc_attr( $id ); ?>[]"
                                value="<?php echo esc_attr( $key ); ?>"
                                <?php checked( in_array( $key, $values, true ) ); ?>
                            >
                            <?php echo esc_html( $option_label ); ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?php
                break;

            case 'select':
                $options = isset( $args['options'] ) ? $args['options'] : array();
                ?>
                <select
                    id="shsms_<?php echo esc_attr( $id ); ?>"
                    name="shsms_<?php echo esc_attr( $id ); ?>"
                >
                    <?php foreach ( $options as $key => $option_label ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
                            <?php echo esc_html( $option_label ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php
                break;
        }

        if ( $description ) {
            echo '<p class="description">' . esc_html( $description ) . '</p>';
        }
    }

    /**
     * Sanitize text field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_text( $value ) {
        return sanitize_text_field( $value );
    }

    /**
     * Sanitize URL field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_url( $value ) {
        return esc_url_raw( rtrim( $value, '/' ) );
    }

    /**
     * Sanitize tel field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_tel( $value ) {
        return preg_replace( '/[^0-9+]/', '', $value );
    }

    /**
     * Sanitize password field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_password( $value ) {
        return sanitize_text_field( $value );
    }

    /**
     * Sanitize textarea field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_textarea( $value ) {
        return sanitize_textarea_field( $value );
    }

    /**
     * Sanitize checkbox field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_checkbox( $value ) {
        return 'yes' === $value ? 'yes' : 'no';
    }

    /**
     * Sanitize multicheck field.
     *
     * @param array $value Value.
     * @return array
     */
    public function sanitize_multicheck( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }
        return array_map( 'sanitize_text_field', $value );
    }

    /**
     * Sanitize select field.
     *
     * @param string $value Value.
     * @return string
     */
    public function sanitize_select( $value ) {
        return sanitize_text_field( $value );
    }

    /**
     * Sanitize templates.
     *
     * @param array $value Templates array.
     * @return array
     */
    public function sanitize_templates( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }

        return array_map( 'sanitize_textarea_field', $value );
    }

    /**
     * Render the settings page.
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div class="shsms-settings-wrapper">
                <form action="options.php" method="post" class="shsms-settings-form">
                    <?php
                    settings_fields( 'shsms_settings' );

                    // Custom tabs
                    ?>
                    <nav class="nav-tab-wrapper shsms-tabs">
                        <?php foreach ( $this->sections as $id => $section ) : ?>
                            <a href="#shsms-tab-<?php echo esc_attr( $id ); ?>" class="nav-tab <?php echo 'api' === $id ? 'nav-tab-active' : ''; ?>">
                                <?php echo esc_html( $section['title'] ); ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <?php foreach ( $this->sections as $id => $section ) : ?>
                        <div id="shsms-tab-<?php echo esc_attr( $id ); ?>" class="shsms-tab-content" <?php echo 'api' !== $id ? 'style="display:none;"' : ''; ?>>
                            <h2><?php echo esc_html( $section['title'] ); ?></h2>
                            <p><?php echo esc_html( $section['description'] ); ?></p>

                            <table class="form-table" role="presentation">
                                <?php
                                foreach ( $this->fields as $field_id => $field ) {
                                    if ( $field['section'] !== $id ) {
                                        continue;
                                    }
                                    ?>
                                    <tr>
                                        <th scope="row">
                                            <label for="shsms_<?php echo esc_attr( $field_id ); ?>">
                                                <?php echo esc_html( $field['title'] ); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <?php $this->render_field( array_merge( $field, array( 'id' => $field_id ) ) ); ?>
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </table>

                            <?php if ( 'api' === $id ) : ?>
                                <p>
                                    <button type="button" class="button" id="shsms-test-connection">
                                        <?php esc_html_e( 'Test Connection', 'api-to-sms' ); ?>
                                    </button>
                                    <span id="shsms-test-result"></span>
                                </p>
                            <?php endif; ?>

                            <?php if ( 'templates' === $id ) : ?>
                                <p>
                                    <button type="button" class="button" id="shsms-reset-templates">
                                        <?php esc_html_e( 'Reset to Default Messages', 'api-to-sms' ); ?>
                                    </button>
                                    <span id="shsms-reset-result"></span>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <?php submit_button(); ?>
                </form>
            </div>
        </div>
        <?php
    }
}
