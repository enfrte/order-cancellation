<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

$tables = [
    $wpdb->prefix . 'order_cancellation_requests',
    $wpdb->prefix . 'order_cancellation_audit',
    $wpdb->prefix . 'order_cancellation_email_log',
    $wpdb->prefix . 'order_cancellation_rate_limits',
];

foreach ( $tables as $table ) {
    $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

delete_option( 'order_cancellation_settings' );
delete_option( 'order_cancellation_db_version' );
delete_option( 'order_cancellation_rewrite_rules_flushed' );

$timestamp_cleanup = wp_next_scheduled( 'order_cancellation_cleanup' );
if ( $timestamp_cleanup ) {
    wp_unschedule_event( $timestamp_cleanup, 'order_cancellation_cleanup' );
}

$timestamp_retention = wp_next_scheduled( 'order_cancellation_retention_cleanup' );
if ( $timestamp_retention ) {
    wp_unschedule_event( $timestamp_retention, 'order_cancellation_retention_cleanup' );
}
