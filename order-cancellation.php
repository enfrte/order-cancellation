<?php
/**
 * Plugin Name: Order Cancellation
 * Plugin URI:  https://example.com/order-cancellation
 * Description: Manage order cancellation requests via Fluent Forms with secure tokens, admin workflow, and audit logging.
 * Version:     1.0.0
 * Author:      Your Name
 * Text Domain: order-cancellation
 * Domain Path: /languages
 * Requires PHP: 8.0
 * Requires at least: 6.0
 * WC requires at least: 8.0
 * WC tested up to: 10.8
 */

defined( 'ABSPATH' ) || exit;

define( 'ORDER_CANCELLATION_VERSION', '1.0.0' );
define( 'ORDER_CANCELLATION_FILE', __FILE__ );
define( 'ORDER_CANCELLATION_PATH', plugin_dir_path( __FILE__ ) );
define( 'ORDER_CANCELLATION_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register( function ( $class ) {
    $prefix = 'OrderCancellation\\';
    $base_dir = ORDER_CANCELLATION_PATH . 'src/';

    $len = strlen( $prefix );
    if ( strncmp( $prefix, $class, $len ) !== 0 ) {
        return;
    }

    $relative_class = substr( $class, $len );
    $file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

register_activation_hook( __FILE__, 'order_cancellation_activate' );
register_deactivation_hook( __FILE__, 'order_cancellation_deactivate' );

function order_cancellation_activate(): void {
    OrderCancellation\Database::create_tables();
    OrderCancellation\Database::maybe_upgrade();

    if ( ! wp_next_scheduled( 'order_cancellation_cleanup' ) ) {
        wp_schedule_event( time(), 'hourly', 'order_cancellation_cleanup' );
    }

    if ( ! wp_next_scheduled( 'order_cancellation_retention_cleanup' ) ) {
        wp_schedule_event( time(), 'daily', 'order_cancellation_retention_cleanup' );
    }

    update_option( 'order_cancellation_rewrite_rules_flushed', 0 );
}

function order_cancellation_deactivate(): void {
    $timestamp_cleanup = wp_next_scheduled( 'order_cancellation_cleanup' );
    if ( $timestamp_cleanup ) {
        wp_unschedule_event( $timestamp_cleanup, 'order_cancellation_cleanup' );
    }

    $timestamp_retention = wp_next_scheduled( 'order_cancellation_retention_cleanup' );
    if ( $timestamp_retention ) {
        wp_unschedule_event( $timestamp_retention, 'order_cancellation_retention_cleanup' );
    }
}

function order_cancellation_init(): void {
    $rate_limiter = new OrderCancellation\RateLimiter();
    $validation = new OrderCancellation\Validation( $rate_limiter );
    $audit_logger = new OrderCancellation\AuditLogger();
    $email_manager = new OrderCancellation\EmailManager();
    $cancellation_token = new OrderCancellation\CancellationToken();
    $status_manager = new OrderCancellation\StatusManager( $audit_logger, $email_manager );

    $admin = new OrderCancellation\Admin();
    $admin->register_hooks();

    $frontend = new OrderCancellation\FrontendHandler(
        $validation,
        $cancellation_token,
        $status_manager
    );
    $frontend->register_hooks();

    add_action( 'order_cancellation_cleanup', [ $rate_limiter, 'cleanup' ] );
    add_action( 'order_cancellation_retention_cleanup', 'order_cancellation_retention_cleanup' );
    add_action( 'init', 'order_cancellation_flush_rewrite_rules', 20 );
    add_action( 'admin_notices', 'order_cancellation_admin_notices' );

    OrderCancellation\Database::maybe_upgrade();
}
add_action( 'plugins_loaded', 'order_cancellation_init' );

function order_cancellation_flush_rewrite_rules(): void {
    if ( ! get_option( 'order_cancellation_rewrite_rules_flushed' ) ) {
        flush_rewrite_rules();
        update_option( 'order_cancellation_rewrite_rules_flushed', 1 );
    }
}

function order_cancellation_retention_cleanup(): void {
    global $wpdb;

    $settings = get_option( 'order_cancellation_settings', [] );
    $retention_months = (int) ( $settings['retention_months'] ?? 24 );

    $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_months} months" ) );

    $requests_table = OrderCancellation\Database::get_requests_table();
    $audit_table = OrderCancellation\Database::get_audit_table();
    $email_log_table = OrderCancellation\Database::get_email_log_table();

    $final_statuses = [ 'Refunded', 'Denied', 'Request Cancelled' ];

    OrderCancellation\ErrorLog::prune( 30 );

    foreach ( $final_statuses as $status ) {
        $old_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id FROM {$requests_table} WHERE status = %s AND updated_at < %s",
                $status,
                $cutoff
            )
        );

        if ( empty( $old_ids ) ) {
            continue;
        }

        $ids_placeholder = implode( ',', array_fill( 0, count( $old_ids ), '%d' ) );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$audit_table} WHERE request_id IN ({$ids_placeholder})",
                $old_ids
            )
        );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$email_log_table} WHERE request_id IN ({$ids_placeholder})",
                $old_ids
            )
        );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$requests_table} WHERE id IN ({$ids_placeholder})",
                $old_ids
            )
        );
    }
}

function order_cancellation_admin_notices(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen || strpos( $screen->id, 'order-cancellation' ) === false ) {
        return;
    }

    $message = $_GET['message'] ?? '';

    $notices = [
        'status_updated' => [
            'type' => 'success',
            'text' => __( 'Status updated successfully.', 'order-cancellation' ),
        ],
        'status_error' => [
            'type' => 'error',
            'text' => __( 'Failed to update status. Please check the transition is valid.', 'order-cancellation' ),
        ],
        'bulk_updated' => [
            'type' => 'success',
            'text' => __( 'Bulk status update completed.', 'order-cancellation' ),
        ],
        'settings_saved' => [
            'type' => 'success',
            'text' => __( 'Settings saved successfully.', 'order-cancellation' ),
        ],
    ];

    if ( isset( $notices[ $message ] ) ) {
        $notice = $notices[ $message ];
        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            esc_attr( $notice['type'] ),
            esc_html( $notice['text'] )
        );
    }

    $settings = get_option( 'order_cancellation_settings', [] );
    $form_id = (int) ( $settings['form_id'] ?? 0 );

    if ( $form_id > 0 ) {
        global $wpdb;
        $forms_table = $wpdb->prefix . 'fluentform_forms';

        $table_exists = $wpdb->get_var(
            $wpdb->prepare( "SHOW TABLES LIKE %s", $forms_table )
        );

        if ( $table_exists ) {
            $form_exists = $wpdb->get_var(
                $wpdb->prepare( "SELECT id FROM {$forms_table} WHERE id = %d", $form_id )
            );

            if ( ! $form_exists ) {
                printf(
                    '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                    esc_html__( 'The selected cancellation request form was not found. Please update your Order Cancellation settings.', 'order-cancellation' )
                );
            }
        }
    }
}
