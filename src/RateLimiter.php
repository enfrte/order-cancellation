<?php

namespace OrderCancellation;

class RateLimiter {

    public function is_whitelisted( string $email, string $ip ): bool {
        $settings = get_option( 'order_cancellation_settings', [] );

        $whitelist_emails = $settings['whitelist_emails'] ?? [];
        if ( is_string( $whitelist_emails ) ) {
            $whitelist_emails = array_map( 'trim', explode( "\n", $whitelist_emails ) );
        }

        $whitelist_ips = $settings['whitelist_ips'] ?? [];
        if ( is_string( $whitelist_ips ) ) {
            $whitelist_ips = array_map( 'trim', explode( "\n", $whitelist_ips ) );
        }

        if ( in_array( strtolower( trim( $email ) ), array_map( 'strtolower', $whitelist_emails ), true ) ) {
            return true;
        }

        if ( in_array( $ip, $whitelist_ips, true ) ) {
            return true;
        }

        return false;
    }

    public function check_rate_limit( string $email, string $ip ): bool {
        if ( $this->is_whitelisted( $email, $ip ) ) {
            return true;
        }

        $settings = get_option( 'order_cancellation_settings', [] );
        $max_per_email = (int) ( $settings['rate_limit_email'] ?? 25 );
        $max_per_ip = (int) ( $settings['rate_limit_ip'] ?? 50 );

        $email_count = $this->count_recent( $email, 'email' );
        if ( $email_count >= $max_per_email ) {
            return false;
        }

        $ip_count = $this->count_recent( $ip, 'ip' );
        if ( $ip_count >= $max_per_ip ) {
            return false;
        }

        return true;
    }

    public function increment( string $email, string $ip ): void {
        global $wpdb;

        $table = Database::get_rate_limits_table();

        $wpdb->insert(
            $table,
            [
                'identifier' => sanitize_email( $email ),
                'type'       => 'email',
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%s' ]
        );

        $wpdb->insert(
            $table,
            [
                'identifier' => $ip,
                'type'       => 'ip',
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%s' ]
        );
    }

    public function count_recent( string $identifier, string $type ): int {
        global $wpdb;

        $table = Database::get_rate_limits_table();
        $since = gmdate( 'Y-m-d H:i:s', strtotime( '-1 hour' ) );

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE identifier = %s AND type = %s AND created_at >= %s",
                $identifier,
                $type,
                $since
            )
        );
    }

    public function cleanup(): void {
        global $wpdb;

        $table = Database::get_rate_limits_table();
        $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-1 hour' ) );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE created_at < %s",
                $cutoff
            )
        );
    }
}
