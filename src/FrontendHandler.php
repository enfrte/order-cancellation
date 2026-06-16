<?php

namespace OrderCancellation;

class FrontendHandler {

    private Validation $validation;
    private CancellationToken $cancellation_token;
    private StatusManager $status_manager;

    public function __construct(
        Validation $validation,
        CancellationToken $cancellation_token,
        StatusManager $status_manager
    ) {
        $this->validation = $validation;
        $this->cancellation_token = $cancellation_token;
        $this->status_manager = $status_manager;
    }

    public function register_hooks(): void {
        add_filter( 'fluentform/validation_errors', [ $this, 'validate_form_submission' ], 10, 4 );
        add_action( 'fluentform/submission_inserted', [ $this, 'handle_form_submission' ], 10, 3 );
        add_action( 'init', [ $this, 'register_rewrite_rule' ] );
        add_filter( 'query_vars', [ $this, 'register_query_var' ] );
        add_action( 'template_redirect', [ $this, 'handle_cancel_endpoint' ] );
    }

    public function register_rewrite_rule(): void {
        add_rewrite_rule(
            '^order-cancellation/cancel/([^/]*)/?',
            'index.php?cancel_token=$matches[1]',
            'top'
        );
    }

    public function register_query_var( array $vars ): array {
        $vars[] = 'cancel_token';
        return $vars;
    }

    public function validate_form_submission( $errors, $formData, $form, $fields ) {
        try {
            $settings = get_option( 'order_cancellation_settings', [] );
            $form_id = (int) ( $settings['form_id'] ?? 0 );

            if ( $form_id <= 0 || (int) $form->id !== $form_id ) {
                return $errors;
            }

            $field_mapping = $this->get_field_mapping( $form );

            if ( ! $field_mapping ) {
                return $errors;
            }

            $email = $formData[ $field_mapping['email'] ] ?? '';
            $raw_value = $formData[ $field_mapping['order'] ] ?? '';
            $order_ids = $this->parse_order_ids( $raw_value, $field_mapping['is_repeater'] );

            $validation_errors = $this->validation->validate( $email, $order_ids );

            foreach ( $validation_errors as $error ) {
                $errors[] = $error;
            }
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'validate_form_submission', $e->getMessage(), [
                'form_id' => $form->id ?? 0,
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ] );
        }

        return $errors;
    }

    public function handle_form_submission( $insertId, $formData, $form ): void {
        try {
            $settings = get_option( 'order_cancellation_settings', [] );
            $form_id = (int) ( $settings['form_id'] ?? 0 );

            if ( $form_id <= 0 || (int) $form->id !== $form_id ) {
                return;
            }

            $field_mapping = $this->get_field_mapping( $form );

            if ( ! $field_mapping ) {
                return;
            }

            $email = $formData[ $field_mapping['email'] ] ?? '';
            $raw_value = $formData[ $field_mapping['order'] ] ?? '';
            $order_ids = $this->parse_order_ids( $raw_value, $field_mapping['is_repeater'] );

            if ( empty( $email ) || empty( $order_ids ) ) {
                return;
            }

            global $wpdb;

            $wpdb->insert(
                Database::get_requests_table(),
                [
                    'entry_id'      => $insertId,
                    'customer_email' => sanitize_email( $email ),
                    'order_ids'     => serialize( $order_ids ),
                    'status'        => 'Pending',
                    'created_at'    => current_time( 'mysql' ),
                    'updated_at'    => current_time( 'mysql' ),
                ],
                [ '%d', '%s', '%s', '%s', '%s', '%s' ]
            );

            $request_id = $wpdb->insert_id;

            $audit_logger = new AuditLogger();
            $audit_logger->log(
                $request_id,
                null,
                'Pending',
                '',
                null
            );

            $this->cancellation_token->generate( $request_id );

            $request = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM " . Database::get_requests_table() . " WHERE id = %d",
                    $request_id
                )
            );

            if ( $request ) {
                $email_manager = new EmailManager();
                $email_manager->send_customer_confirmation( $request );
                $email_manager->send_admin_notification( $request );
            }
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'handle_form_submission', $e->getMessage(), [
                'entry_id' => $insertId ?? 0,
                'form_id'  => $form->id ?? 0,
                'file'     => $e->getFile(),
                'line'     => $e->getLine(),
            ] );
        }
    }

    public function handle_cancel_endpoint(): void {
        $token = get_query_var( 'cancel_token' );

        if ( empty( $token ) ) {
            return;
        }

        $token = sanitize_text_field( $token );

        if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
            $this->process_cancellation( $token );
        } else {
            $this->show_cancellation_confirmation( $token );
        }

        exit;
    }

    private function show_cancellation_confirmation( string $token ): void {
        try {
            $result = $this->cancellation_token->is_valid( $token );

            status_header( 200 );

            if ( ! $result['valid'] ) {
                $this->render_template( 'cancel-request', [
                    'valid'   => false,
                    'message' => $result['message'],
                ] );
                return;
            }

            $request = $result['request'];
            $order_ids = maybe_unserialize( $request->order_ids );
            $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

            $this->render_template( 'cancel-request', [
                'valid'      => true,
                'token'      => $token,
                'order_list' => $order_list,
                'created_at' => $request->created_at,
                'email'      => $request->customer_email,
                'message'    => '',
            ] );
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'show_cancellation_confirmation', $e->getMessage(), [
                'token' => $token,
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ] );

            status_header( 500 );
            $this->render_template( 'cancel-request', [
                'valid'   => false,
                'message' => __( 'An unexpected error occurred. Please try again later.', 'order-cancellation' ),
            ] );
        }
    }

    private function process_cancellation( string $token ): void {
        try {
            if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'cancel_request_' . $token ) ) {
                $this->render_template( 'cancel-request', [
                    'valid'   => false,
                    'message' => __( 'Security check failed. Please try again.', 'order-cancellation' ),
                ] );
                return;
            }

            $result = $this->cancellation_token->is_valid( $token );

            if ( ! $result['valid'] ) {
                $this->render_template( 'cancel-request', [
                    'valid'   => false,
                    'message' => $result['message'],
                ] );
                return;
            }

            $request = $result['request'];

            $status_result = $this->status_manager->change_status(
                (int) $request->id,
                'Request Cancelled',
                '',
                null
            );

            if ( ! $status_result['success'] ) {
                $this->render_template( 'cancel-request', [
                    'valid'   => false,
                    'message' => $status_result['message'],
                ] );
                return;
            }

            $this->cancellation_token->mark_as_used( (int) $request->id );

            $this->render_template( 'cancel-request', [
                'valid'   => true,
                'success' => true,
                'message' => __( 'Your cancellation request has been successfully cancelled.', 'order-cancellation' ),
            ] );
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'process_cancellation', $e->getMessage(), [
                'token' => $token,
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ] );

            status_header( 500 );
            $this->render_template( 'cancel-request', [
                'valid'   => false,
                'message' => __( 'An unexpected error occurred. Please try again later.', 'order-cancellation' ),
            ] );
        }
    }

    private function get_field_mapping( $form ): ?array {
        $form_fields = json_decode( $form->form_fields, true );
        $fields = $form_fields['fields'] ?? [];

        $email_field = null;
        $order_field = null;
        $is_repeater = false;

        foreach ( $fields as $field ) {
            $element = $field['element'] ?? '';
            $attributes = $field['attributes'] ?? [];

            if ( $element === 'input_email' && ! $email_field ) {
                $email_field = $attributes['name'] ?? '';
            }

            if ( ! $order_field ) {
                if ( in_array( $element, [ 'input_repeatier', 'repeater_field', 'input_repeater' ], true ) ) {
                    $order_field = $attributes['name'] ?? '';
                    $is_repeater = true;
                } elseif ( in_array( $element, [ 'input_text', 'input_number', 'textarea' ], true ) ) {
                    $order_field = $attributes['name'] ?? '';
                }
            }
        }

        if ( empty( $email_field ) ) {
            return null;
        }

        return [
            'email'      => $email_field,
            'order'       => $order_field ?? '',
            'is_repeater' => $is_repeater,
        ];
    }

    private function parse_order_ids( $raw_value, bool $is_repeater ): array {
        $order_ids = [];

        if ( $is_repeater ) {
            if ( is_string( $raw_value ) ) {
                $decoded = json_decode( $raw_value, true );
                if ( is_array( $decoded ) ) {
                    foreach ( $decoded as $row ) {
                        if ( is_array( $row ) ) {
                            foreach ( $row as $val ) {
                                $order_ids[] = $val;
                            }
                        } else {
                            $order_ids[] = $row;
                        }
                    }
                }
            } elseif ( is_array( $raw_value ) ) {
                foreach ( $raw_value as $row ) {
                    if ( is_array( $row ) ) {
                        foreach ( $row as $val ) {
                            $order_ids[] = $val;
                        }
                    } elseif ( is_string( $row ) || is_numeric( $row ) ) {
                        $order_ids[] = $row;
                    }
                }
            }
        } else {
            $parts = preg_split( '/[\s,;]+/', (string) $raw_value );
            foreach ( $parts as $part ) {
                $part = trim( $part );
                if ( $part !== '' ) {
                    $order_ids[] = $part;
                }
            }
        }

        return array_filter( array_map( 'trim', $order_ids ), function( $v ) {
            return $v !== '';
        } );
    }

    private function render_template( string $template, array $data ): void {
        $template_path = ORDER_CANCELLATION_PATH . 'templates/' . $template . '.php';

        if ( ! file_exists( $template_path ) ) {
            wp_die( 'Template not found.' );
        }

        get_header();
        extract( $data );
        include $template_path;
        get_footer();
    }
}
