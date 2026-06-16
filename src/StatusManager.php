<?php

namespace OrderCancellation;

class StatusManager {

    private const STATUS_PENDING = 'Pending';
    private const STATUS_REFUNDED = 'Refunded';
    private const STATUS_DENIED = 'Denied';
    private const STATUS_REQUEST_CANCELLED = 'Request Cancelled';

    private const VALID_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_REFUNDED,
        self::STATUS_DENIED,
        self::STATUS_REQUEST_CANCELLED,
    ];

    private const TRANSITIONS = [
        self::STATUS_PENDING => [
            self::STATUS_REFUNDED,
            self::STATUS_DENIED,
            self::STATUS_REQUEST_CANCELLED,
        ],
        self::STATUS_REFUNDED => [],
        self::STATUS_DENIED => [],
        self::STATUS_REQUEST_CANCELLED => [],
    ];

    private AuditLogger $audit_logger;
    private EmailManager $email_manager;

    public function __construct( AuditLogger $audit_logger, EmailManager $email_manager ) {
        $this->audit_logger = $audit_logger;
        $this->email_manager = $email_manager;
    }

    public static function get_valid_statuses(): array {
        return self::VALID_STATUSES;
    }

    public static function is_valid_status( string $status ): bool {
        return in_array( $status, self::VALID_STATUSES, true );
    }

    public function can_transition( string $from_status, string $to_status ): bool {
        if ( ! isset( self::TRANSITIONS[ $from_status ] ) ) {
            return false;
        }

        return in_array( $to_status, self::TRANSITIONS[ $from_status ], true );
    }

    public function change_status(
        int $request_id,
        string $new_status,
        string $admin_note = '',
        ?int $admin_user_id = null
    ): array {
        global $wpdb;

        $request = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_requests_table() . " WHERE id = %d",
                $request_id
            )
        );

        if ( ! $request ) {
            return [
                'success' => false,
                'message' => __( 'Cancellation request not found.', 'order-cancellation' ),
            ];
        }

        if ( ! self::is_valid_status( $new_status ) ) {
            return [
                'success' => false,
                'message' => __( 'Invalid status.', 'order-cancellation' ),
            ];
        }

        if ( $request->status === $new_status ) {
            return [
                'success' => false,
                'message' => __( 'The request already has this status.', 'order-cancellation' ),
            ];
        }

        if ( ! $this->can_transition( $request->status, $new_status ) ) {
            return [
                'success' => false,
                'message' => sprintf(
                    __( 'Cannot change status from %s to %s.', 'order-cancellation' ),
                    $request->status,
                    $new_status
                ),
            ];
        }

        $previous_status = $request->status;

        $wpdb->update(
            Database::get_requests_table(),
            [ 'status' => $new_status ],
            [ 'id' => $request_id ],
            [ '%s' ],
            [ '%d' ]
        );

        $this->audit_logger->log(
            $request_id,
            $previous_status,
            $new_status,
            $admin_note,
            $admin_user_id
        );

        $request->status = $new_status;

        $email_result = true;

        switch ( $new_status ) {
            case self::STATUS_REFUNDED:
                $email_result = $this->email_manager->send_refund_notification( $request, $admin_note );
                break;

            case self::STATUS_DENIED:
                $email_result = $this->email_manager->send_denial_notification( $request, $admin_note );
                break;

            case self::STATUS_REQUEST_CANCELLED:
                $this->email_manager->send_cancellation_confirmed( $request );
                $this->email_manager->send_admin_cancellation_notification( $request );
                break;
        }

        return [
            'success'       => true,
            'message'       => __( 'Status updated successfully.', 'order-cancellation' ),
            'email_success' => $email_result,
        ];
    }
}
