<?php

namespace OrderCancellation;

class ErrorLog {

    public static function add( string $source, string $message, array $context = [] ): void {
        global $wpdb;

        $wpdb->insert(
            Database::get_error_log_table(),
            [
                'source'     => $source,
                'message'    => $message,
                'context'    => ! empty( $context ) ? wp_json_encode( $context ) : null,
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%s', '%s' ]
        );
    }

    public static function get_all( int $limit = 100, int $offset = 0 ): array {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_error_log_table() . " ORDER BY id DESC LIMIT %d OFFSET %d",
                $limit,
                $offset
            )
        );
    }

    public static function get_total(): int {
        global $wpdb;

        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM " . Database::get_error_log_table()
        );
    }

    public static function clear(): void {
        global $wpdb;

        $wpdb->query(
            "TRUNCATE TABLE " . Database::get_error_log_table()
        );
    }

    public static function prune( int $days = 30 ): void {
        global $wpdb;

        $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM " . Database::get_error_log_table() . " WHERE created_at < %s",
                $cutoff
            )
        );
    }
}
