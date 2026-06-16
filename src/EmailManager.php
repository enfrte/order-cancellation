<?php

namespace OrderCancellation;

class EmailManager {

    private function get_admin_emails(): array {
        $settings = get_option( 'order_cancellation_settings', [] );
        $emails = $settings['admin_emails'] ?? '';

        if ( ! empty( $emails ) ) {
            $emails = array_map( 'trim', explode( "\n", $emails ) );
            $emails = array_filter( $emails, 'is_email' );
            return array_values( $emails );
        }

        $admin_email = get_option( 'admin_email' );
        return [ $admin_email ];
    }

    public function send_customer_confirmation( object $request ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $token = new CancellationToken();
        $cancel_url = $token->get_cancel_url( $request->cancellation_token );

        $subject = sprintf(
            __( 'Cancellation Request Received – %s', 'order-cancellation' ),
            get_bloginfo( 'name' )
        );

        $message = sprintf(
            __( "Dear Customer,\n\nYour cancellation request has been received and is currently pending review.\n\nOrder ID(s): %s\nSubmitted: %s\nStatus: Pending\nReference: %s\n\nIf you wish to cancel this request, please visit:\n%s\n\nThank you.", 'order-cancellation' ),
            $order_list,
            $request->created_at,
            $request->cancellation_token,
            $cancel_url
        );

        return $this->send_email(
            $request->customer_email,
            $subject,
            $message,
            'customer_confirmation',
            $request->id
        );
    }

    public function send_admin_notification( object $request ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $subject = sprintf(
            __( '[Action Required] Cancellation Request #%d', 'order-cancellation' ),
            $request->id
        );

        $message = sprintf(
            __( "A new cancellation request has been submitted.\n\nRequest ID: %d\nCustomer: %s\nOrder ID(s): %s\nSubmitted: %s\nStatus: %s\n\nPlease review in the admin panel.", 'order-cancellation' ),
            $request->id,
            $request->customer_email,
            $order_list,
            $request->created_at,
            $request->status
        );

        $success = true;

        foreach ( $this->get_admin_emails() as $admin_email ) {
            $result = $this->send_email(
                $admin_email,
                $subject,
                $message,
                'admin_notification',
                $request->id
            );

            if ( ! $result ) {
                $success = false;
            }
        }

        return $success;
    }

    public function send_cancellation_confirmed( object $request ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $subject = sprintf(
            __( 'Cancellation Request Cancelled – %s', 'order-cancellation' ),
            get_bloginfo( 'name' )
        );

        $message = sprintf(
            __( "Dear Customer,\n\nYour cancellation request has been cancelled as requested.\n\nOrder ID(s): %s\nStatus: Request Cancelled\n\nIf you have any questions, please contact our support team.\n\nThank you.", 'order-cancellation' ),
            $order_list
        );

        return $this->send_email(
            $request->customer_email,
            $subject,
            $message,
            'customer_cancellation_confirmed',
            $request->id
        );
    }

    public function send_admin_cancellation_notification( object $request ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $subject = sprintf(
            __( '[Notice] Cancellation Request #%d Cancelled by Customer', 'order-cancellation' ),
            $request->id
        );

        $message = sprintf(
            __( "The customer has cancelled their cancellation request.\n\nRequest ID: %d\nCustomer: %s\nOrder ID(s): %s\nNew Status: Request Cancelled", 'order-cancellation' ),
            $request->id,
            $request->customer_email,
            $order_list
        );

        $success = true;

        foreach ( $this->get_admin_emails() as $admin_email ) {
            $result = $this->send_email(
                $admin_email,
                $subject,
                $message,
                'admin_cancellation_notification',
                $request->id
            );

            if ( ! $result ) {
                $success = false;
            }
        }

        return $success;
    }

    public function send_refund_notification( object $request, string $admin_note = '' ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $subject = sprintf(
            __( 'Refund Approved – %s', 'order-cancellation' ),
            get_bloginfo( 'name' )
        );

        $note_text = ! empty( $admin_note )
            ? "\n" . __( 'Note:', 'order-cancellation' ) . ' ' . $admin_note
            : '';

        $message = sprintf(
            __( "Dear Customer,\n\nYour refund request has been approved.\n\nOrder ID(s): %s\nStatus: Refunded%s\n\nIf you have any questions, please contact our support team.\n\nThank you.", 'order-cancellation' ),
            $order_list,
            $note_text
        );

        return $this->send_email(
            $request->customer_email,
            $subject,
            $message,
            'refund_notification',
            $request->id
        );
    }

    public function send_denial_notification( object $request, string $admin_note = '' ): bool {
        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $subject = sprintf(
            __( 'Refund Request Denied – %s', 'order-cancellation' ),
            get_bloginfo( 'name' )
        );

        $note_text = ! empty( $admin_note )
            ? "\n" . __( 'Reason:', 'order-cancellation' ) . ' ' . $admin_note
            : '';

        $message = sprintf(
            __( "Dear Customer,\n\nYour refund request has been denied.\n\nOrder ID(s): %s\nStatus: Denied%s\n\nIf you have any questions, please contact our support team.\n\nThank you.", 'order-cancellation' ),
            $order_list,
            $note_text
        );

        return $this->send_email(
            $request->customer_email,
            $subject,
            $message,
            'denial_notification',
            $request->id
        );
    }

    private function send_email(
        string $recipient,
        string $subject,
        string $message,
        string $email_type,
        int $request_id
    ): bool {
        $headers = [ 'Content-Type: text/plain; charset=UTF-8' ];

        $sent = wp_mail( $recipient, $subject, $message, $headers );

        $this->log_delivery(
            $request_id,
            $email_type,
            $recipient,
            $sent
        );

        return $sent;
    }

    private function log_delivery(
        int $request_id,
        string $email_type,
        string $recipient,
        bool $success
    ): void {
        global $wpdb;

        $wpdb->insert(
            Database::get_email_log_table(),
            [
                'request_id' => $request_id,
                'email_type' => $email_type,
                'recipient'  => $recipient,
                'success'    => $success ? 1 : 0,
            ],
            [ '%d', '%s', '%s', '%d' ]
        );
    }
}
