<?php

namespace OrderCancellation;

class Database {

    private const DB_VERSION = 2;
    private const DB_VERSION_OPTION = 'order_cancellation_db_version';

    public static function get_requests_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'order_cancellation_requests';
    }

    public static function get_audit_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'order_cancellation_audit';
    }

    public static function get_email_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'order_cancellation_email_log';
    }

    public static function get_rate_limits_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'order_cancellation_rate_limits';
    }

    public static function get_error_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'order_cancellation_error_log';
    }

    public static function create_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $requests_table = self::get_requests_table();
        $audit_table = self::get_audit_table();
        $email_log_table = self::get_email_log_table();
        $rate_limits_table = self::get_rate_limits_table();
        $error_log_table = self::get_error_log_table();

        $sql = [];

        $sql[] = "CREATE TABLE IF NOT EXISTS {$requests_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            entry_id BIGINT(20) UNSIGNED DEFAULT NULL,
            customer_email VARCHAR(255) NOT NULL,
            order_ids TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            cancellation_token VARCHAR(128) DEFAULT NULL,
            token_expires_at DATETIME DEFAULT NULL,
            token_used TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_cancellation_token (cancellation_token),
            KEY idx_customer_email (customer_email),
            KEY idx_status (status)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE IF NOT EXISTS {$audit_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT(20) UNSIGNED NOT NULL,
            previous_status VARCHAR(20) DEFAULT NULL,
            new_status VARCHAR(20) NOT NULL,
            admin_note TEXT DEFAULT NULL,
            admin_user_id BIGINT(20) UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_request_id (request_id)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE IF NOT EXISTS {$email_log_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT(20) UNSIGNED NOT NULL,
            email_type VARCHAR(50) NOT NULL,
            recipient VARCHAR(255) NOT NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            error_message TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_request_id (request_id)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE IF NOT EXISTS {$rate_limits_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            identifier VARCHAR(255) NOT NULL,
            type VARCHAR(10) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_identifier_type (identifier, type),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE IF NOT EXISTS {$error_log_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(100) NOT NULL,
            message TEXT NOT NULL,
            context TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_source (source),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        foreach ($sql as $statement) {
            dbDelta($statement);
        }

        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    public static function drop_tables(): void {
        global $wpdb;

        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_requests_table() );
        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_audit_table() );
        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_email_log_table() );
        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_rate_limits_table() );
        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::get_error_log_table() );

        delete_option( self::DB_VERSION_OPTION );
    }

    public static function maybe_upgrade(): void {
        $current_version = (int) get_option( self::DB_VERSION_OPTION, 0 );

        if ( $current_version < self::DB_VERSION ) {
            self::create_tables();
        }
    }
}
