<?php

namespace OrderCancellation;

class CancellationToken {

    public function generate( int $request_id ): string {
        global $wpdb;

        $token = bin2hex( random_bytes( 32 ) );
        $expires_days = (int) $this->get_settings( 'token_expiry_days', 30 );
        $expires_at = gmdate( 'Y-m-d H:i:s', strtotime( "+{$expires_days} days" ) );

        $wpdb->update(
            Database::get_requests_table(),
            [
                'cancellation_token' => $token,
                'token_expires_at'   => $expires_at,
                'token_used'         => 0,
            ],
            [ 'id' => $request_id ],
            [ '%s', '%s', '%d' ],
            [ '%d' ]
        );

        return $token;
    }

    public function get_request_by_token( string $token ): ?object {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_requests_table() . " WHERE cancellation_token = %s",
                $token
            )
        );

        return $row ? $row : null;
    }

    public function is_valid( string $token ): array {
        $request = $this->get_request_by_token( $token );

        if ( ! $request ) {
            return [
                'valid'   => false,
                'message' => __( 'The cancellation link is invalid.', 'order-cancellation' ),
            ];
        }

        if ( (int) $request->token_used === 1 ) {
            return [
                'valid'   => false,
                'message' => __( 'This cancellation link has already been used.', 'order-cancellation' ),
            ];
        }

        if ( strtotime( $request->token_expires_at ) < time() ) {
            return [
                'valid'   => false,
                'message' => __( 'This cancellation link has expired.', 'order-cancellation' ),
            ];
        }

        if ( ! in_array( $request->status, [ 'Pending' ], true ) ) {
            return [
                'valid'   => false,
                'message' => __( 'This cancellation request is no longer eligible for cancellation.', 'order-cancellation' ),
            ];
        }

        return [
            'valid'   => true,
            'request' => $request,
            'message' => '',
        ];
    }

    public function mark_as_used( int $request_id ): void {
        global $wpdb;

        $wpdb->update(
            Database::get_requests_table(),
            [ 'token_used' => 1 ],
            [ 'id' => $request_id ],
            [ '%d' ],
            [ '%d' ]
        );
    }

    public function get_cancel_url( string $token ): string {
        return home_url( '/order-cancellation/cancel/' . $token );
    }

    private function get_settings( string $key, $default = null ) {
        $settings = get_option( 'order_cancellation_settings', [] );
        return $settings[ $key ] ?? $default;
    }
}
