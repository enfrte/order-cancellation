<?php

namespace OrderCancellation;

class AuditLogger {

    public function log(
        int $request_id,
        ?string $previous_status,
        string $new_status,
        string $admin_note = '',
        ?int $admin_user_id = null
    ): void {
        global $wpdb;

        $wpdb->insert(
            Database::get_audit_table(),
            [
                'request_id'      => $request_id,
                'previous_status' => $previous_status,
                'new_status'      => $new_status,
                'admin_note'      => ! empty( $admin_note ) ? $admin_note : null,
                'admin_user_id'   => $admin_user_id,
                'created_at'      => current_time( 'mysql' ),
            ],
            [ '%d', '%s', '%s', '%s', '%d', '%s' ]
        );
    }

    public function get_audit_trail( int $request_id ): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_audit_table() . "
                WHERE request_id = %d
                ORDER BY created_at ASC",
                $request_id
            )
        );

        return $rows ?: [];
    }
}
