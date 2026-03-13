<?php
/**
 * SelfHosted SMS Uninstall
 *
 * Runs when the plugin is uninstalled (deleted).
 *
 * @package ApiToSMS
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Check if we should delete data on uninstall
$delete_data = get_option( 'shsms_delete_data_on_uninstall', 'no' );

if ( 'yes' === $delete_data ) {
    global $wpdb;

    // Delete options
    $options = array(
        'shsms_api_url',
        'shsms_api_token',
        'shsms_sender_name',
        'shsms_enable_order_notifications',
        'shsms_order_statuses',
        'shsms_admin_notifications',
        'shsms_admin_phone',
        'shsms_message_templates',
        'shsms_show_opt_out',
        'shsms_delete_data_on_uninstall',
    );

    foreach ( $options as $option ) {
        delete_option( $option );
    }

    // Drop the log table
    $table_name = $wpdb->prefix . 'shsms_log';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup.
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );

    // Delete order meta
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query(
        $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_shsms_opt_out' )
    );

    // If using HPOS (High-Performance Order Storage)
    if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
        $hpos_table = $wpdb->prefix . 'wc_orders_meta';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
        $wpdb->query(
            $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s', $hpos_table, '_shsms_opt_out' )
        );
    }
}
