<?php

namespace OrderCancellation;

class Validation {

    private RateLimiter $rate_limiter;

    public function __construct( RateLimiter $rate_limiter ) {
        $this->rate_limiter = $rate_limiter;
    }

    public function validate( string $email, array $order_ids ): array {
        $errors = [];

        $email = sanitize_email( $email );

        if ( empty( $email ) || ! is_email( $email ) ) {
            $errors[] = __( 'Please enter a valid email address.', 'order-cancellation' );
        }

        if ( empty( $order_ids ) ) {
            $errors[] = __( 'Please enter at least one order ID.', 'order-cancellation' );
        }

        if ( ! $this->rate_limiter->check_rate_limit( $email, $this->get_client_ip() ) ) {
            $errors[] = __( 'Too many submission attempts. Please try again later.', 'order-cancellation' );
        }

        if ( ! empty( $errors ) ) {
            return $errors;
        }

        $this->rate_limiter->increment( $email, $this->get_client_ip() );

        $orders_valid = true;
        foreach ( $order_ids as $order_id ) {
            $order_id = absint( trim( $order_id ) );

            if ( $order_id <= 0 ) {
                $errors[] = __( 'Invalid order ID provided.', 'order-cancellation' );
                $orders_valid = false;
                break;
            }

            if ( ! $this->order_exists( $order_id ) ) {
                $errors[] = __( 'The order number and email address do not match our records.', 'order-cancellation' );
                $orders_valid = false;
                break;
            }

            if ( ! $this->order_belongs_to_email( $order_id, $email ) ) {
                $errors[] = __( 'The order number and email address do not match our records.', 'order-cancellation' );
                $orders_valid = false;
                break;
            }
        }

        if ( $orders_valid ) {
            $duplicates = $this->find_duplicates( $email, $order_ids );
            if ( ! empty( $duplicates ) ) {
                $ids = implode( ', ', $duplicates );
                $errors[] = sprintf(
                    __( 'Order %s already has an active cancellation request.', 'order-cancellation' ),
                    $ids
                );
            }
        }

        return $errors;
    }

    public function order_exists( int $order_id ): bool {
        if ( ! function_exists( 'wc_get_order' ) ) {
            return false;
        }

        $order = wc_get_order( $order_id );
        return (bool) $order;
    }

    public function order_belongs_to_email( int $order_id, string $email ): bool {
        if ( ! function_exists( 'wc_get_order' ) ) {
            return false;
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return false;
        }

        $order_email = strtolower( trim( $order->get_billing_email() ) );
        $input_email = strtolower( trim( $email ) );

        return $order_email === $input_email;
    }

    public function find_duplicates( string $email, array $order_ids ): array {
        global $wpdb;

        $duplicates = [];

        foreach ( $order_ids as $order_id ) {
            $order_id = absint( trim( $order_id ) );

            if ( $order_id <= 0 ) {
                continue;
            }

            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, order_ids FROM " . Database::get_requests_table() . "
                    WHERE customer_email = %s
                    AND status != 'Request Cancelled'
                    ORDER BY created_at DESC",
                    sanitize_email( $email )
                )
            );

            foreach ( $results as $row ) {
                $stored_ids = maybe_unserialize( $row->order_ids );

                if ( ! is_array( $stored_ids ) ) {
                    continue;
                }

                if ( in_array( (string) $order_id, $stored_ids, true ) ) {
                    $duplicates[] = (string) $order_id;
                    break;
                }
            }
        }

        return array_unique( $duplicates );
    }

    public function record_submission( string $email ): void {
        $this->rate_limiter->increment( $email, $this->get_client_ip() );
    }

    private function get_client_ip(): string {
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        }

        if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
            return trim( $ips[0] );
        }

        if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }

        return '';
    }
}
