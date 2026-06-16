<?php

namespace OrderCancellation;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Requests_List_Table extends \WP_List_Table {

    public function __construct() {
        parent::__construct( [
            'singular' => __( 'Cancellation Request', 'order-cancellation' ),
            'plural'   => __( 'Cancellation Requests', 'order-cancellation' ),
            'ajax'     => false,
        ] );
    }

    public function get_columns(): array {
        return [
            'cb'             => '<input type="checkbox" />',
            'id'             => __( 'ID', 'order-cancellation' ),
            'customer_email' => __( 'Customer Email', 'order-cancellation' ),
            'order_ids'      => __( 'Order ID(s)', 'order-cancellation' ),
            'status'         => __( 'Status', 'order-cancellation' ),
            'created_at'     => __( 'Submitted', 'order-cancellation' ),
            'actions'        => __( 'Actions', 'order-cancellation' ),
        ];
    }

    protected function get_sortable_columns(): array {
        return [
            'id'         => [ 'id', true ],
            'created_at' => [ 'created_at', false ],
        ];
    }

    protected function column_cb( $item ): string {
        return sprintf(
            '<input type="checkbox" name="request_ids[]" value="%d" />',
            (int) $item->id
        );
    }

    protected function column_status( $item ): string {
        $status = esc_html( $item->status );
        return '<span class="order-cancellation-status status-' . esc_attr( strtolower( str_replace( ' ', '-', $status ) ) ) . '">' . $status . '</span>';
    }

    protected function column_order_ids( $item ): string {
        $order_ids = maybe_unserialize( $item->order_ids );
        if ( is_array( $order_ids ) ) {
            return esc_html( implode( ', ', $order_ids ) );
        }
        return esc_html( $item->order_ids );
    }

    protected function column_actions( $item ): string {
        $view_url = add_query_arg( [
            'page'   => 'order-cancellation',
            'action' => 'view',
            'id'     => (int) $item->id,
        ], admin_url( 'admin.php' ) );

        return sprintf(
            '<a href="%s" class="button button-small">%s</a>',
            esc_url( $view_url ),
            esc_html__( 'View', 'order-cancellation' )
        );
    }

    protected function column_default( $item, $column_name ): string {
        if ( isset( $item->$column_name ) ) {
            return esc_html( $item->$column_name );
        }
        return '';
    }

    public function get_bulk_actions(): array {
        return [
            'bulk_refund'  => __( 'Mark Refunded', 'order-cancellation' ),
            'bulk_deny'    => __( 'Mark Denied', 'order-cancellation' ),
        ];
    }

    public function prepare_items(): void {
        global $wpdb;

        $per_page = 20;
        $current_page = $this->get_pagenum();

        $table = Database::get_requests_table();

        $where = '1=1';
        $where_args = [];

        $status = $_GET['status'] ?? '';
        if ( ! empty( $status ) && StatusManager::is_valid_status( $status ) ) {
            $where .= ' AND status = %s';
            $where_args[] = $status;
        }

        $search = $_GET['s'] ?? '';
        if ( ! empty( $search ) ) {
            $search_term = '%' . $wpdb->esc_like( $search ) . '%';
            $where .= ' AND ( customer_email LIKE %s OR order_ids LIKE %s OR id LIKE %s )';
            $where_args[] = $search_term;
            $where_args[] = $search_term;
            $where_args[] = $search_term;
        }

        $orderby = sanitize_sql_orderby( $_GET['orderby'] ?? 'id' );
        if ( ! $orderby ) {
            $orderby = 'id';
        }
        $order = strtoupper( $_GET['order'] ?? 'DESC' );
        if ( ! in_array( $order, [ 'ASC', 'DESC' ], true ) ) {
            $order = 'DESC';
        }

        $count_query = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $total_items = ! empty( $where_args )
            ? (int) $wpdb->get_var( $wpdb->prepare( $count_query, $where_args ) )
            : (int) $wpdb->get_var( $count_query );

        $offset = ( $current_page - 1 ) * $per_page;

        $data_query = "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        $items = ! empty( $where_args )
            ? $wpdb->get_results( $wpdb->prepare( $data_query, array_merge( $where_args, [ $per_page, $offset ] ) ) )
            : $wpdb->get_results( $wpdb->prepare( $data_query, [ $per_page, $offset ] ) );

        $this->items = $items;

        $this->set_pagination_args( [
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil( $total_items / $per_page ),
        ] );

        $this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns() ];
    }

    protected function get_views(): array {
        global $wpdb;

        $table = Database::get_requests_table();
        $current_status = $_GET['status'] ?? '';
        $views = [];

        $counts = $wpdb->get_results(
            "SELECT status, COUNT(*) as count FROM {$table} GROUP BY status"
        );

        $total = 0;
        $status_counts = [];
        foreach ( $counts as $row ) {
            $status_counts[ $row->status ] = (int) $row->count;
            $total += (int) $row->count;
        }

        $all_url = add_query_arg( [ 'page' => 'order-cancellation' ], admin_url( 'admin.php' ) );
        $views['all'] = sprintf(
            '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
            esc_url( $all_url ),
            empty( $current_status ) ? ' class="current"' : '',
            __( 'All', 'order-cancellation' ),
            $total
        );

        foreach ( StatusManager::get_valid_statuses() as $status ) {
            $count = $status_counts[ $status ] ?? 0;
            $url = add_query_arg( [
                'page'   => 'order-cancellation',
                'status' => $status,
            ], admin_url( 'admin.php' ) );

            $views[ $status ] = sprintf(
                '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
                esc_url( $url ),
                $current_status === $status ? ' class="current"' : '',
                esc_html( $status ),
                $count
            );
        }

        return $views;
    }
}

class Admin {

    public function register_hooks(): void {
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_post_order_cancellation_update_status', [ $this, 'handle_status_update' ] );
        add_action( 'admin_post_order_cancellation_bulk_action', [ $this, 'handle_bulk_action' ] );
        add_action( 'admin_post_order_cancellation_save_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'admin_post_order_cancellation_clear_error_log', [ $this, 'handle_clear_error_log' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( ORDER_CANCELLATION_FILE ), [ $this, 'add_plugin_action_links' ] );
    }

    private function get_admin_capability(): string {
        if ( function_exists( 'wc_get_order' ) ) {
            return 'manage_woocommerce';
        }
        return 'manage_options';
    }

    private function is_fluent_forms_active(): bool {
        global $wpdb;

        if ( ! function_exists( 'wpFluentForm' ) ) {
            return false;
        }

        $table = $this->get_forms_table();
        $table_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $table
            )
        );

        return (bool) $table_exists;
    }

    public function add_admin_menu(): void {
        $capability = $this->get_admin_capability();

        add_menu_page(
            __( 'Order Cancellation', 'order-cancellation' ),
            __( 'Order Cancellation', 'order-cancellation' ),
            $capability,
            'order-cancellation',
            [ $this, 'render_requests_page' ],
            'dashicons-undo',
            55
        );

        add_submenu_page(
            'order-cancellation',
            __( 'Cancellation Requests', 'order-cancellation' ),
            __( 'Requests', 'order-cancellation' ),
            $capability,
            'order-cancellation',
            [ $this, 'render_requests_page' ]
        );

        add_submenu_page(
            'order-cancellation',
            __( 'Settings', 'order-cancellation' ),
            __( 'Settings', 'order-cancellation' ),
            'manage_options',
            'order-cancellation-settings',
            [ $this, 'render_settings_page' ]
        );

        add_submenu_page(
            'order-cancellation',
            __( 'Error Log', 'order-cancellation' ),
            __( 'Error Log', 'order-cancellation' ),
            'manage_options',
            'order-cancellation-error-log',
            [ $this, 'render_error_log_page' ]
        );
    }

    public function enqueue_assets( string $hook ): void {
        if ( strpos( $hook, 'order-cancellation' ) === false ) {
            return;
        }

        wp_enqueue_style(
            'order-cancellation-admin',
            plugin_dir_url( ORDER_CANCELLATION_FILE ) . 'assets/admin.css',
            [],
            '1.0.0'
        );
    }

    public function add_plugin_action_links( array $links ): array {
        $settings_url = admin_url( 'admin.php?page=order-cancellation-settings' );
        $links['settings'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url( $settings_url ),
            __( 'Settings', 'order-cancellation' )
        );
        return $links;
    }

    public function render_requests_page(): void {
        $action = $_GET['action'] ?? '';

        if ( $action === 'view' && ! empty( $_GET['id'] ) ) {
            $this->render_detail_view( (int) $_GET['id'] );
            return;
        }

        $this->render_list_table();
    }

    private function render_list_table(): void {
        $table = new Requests_List_Table();
        $table->prepare_items();

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Cancellation Requests', 'order-cancellation' ); ?></h1>

            <form method="get">
                <input type="hidden" name="page" value="order-cancellation" />
                <?php
                $table->views();
                $table->search_box( __( 'Search requests', 'order-cancellation' ), 'search_id' );
                ?>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="order_cancellation_bulk_action" />
                <?php wp_nonce_field( 'order_cancellation_bulk_action', '_wpnonce' ); ?>
                <?php $table->display(); ?>
            </form>
        </div>
        <?php
    }

    private function render_detail_view( int $request_id ): void {
        global $wpdb;

        $request = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_requests_table() . " WHERE id = %d",
                $request_id
            )
        );

        if ( ! $request ) {
            echo '<div class="wrap"><h1>' . esc_html__( 'Request Not Found', 'order-cancellation' ) . '</h1></div>';
            return;
        }

        $audit_logger = new AuditLogger();
        $audit_trail = $audit_logger->get_audit_trail( $request_id );

        $email_log = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM " . Database::get_email_log_table() . " WHERE request_id = %d ORDER BY created_at DESC",
                $request_id
            )
        );

        $order_ids = maybe_unserialize( $request->order_ids );
        $order_list = is_array( $order_ids ) ? implode( ', ', $order_ids ) : $request->order_ids;

        $back_url = add_query_arg( 'page', 'order-cancellation', admin_url( 'admin.php' ) );

        ?>
        <div class="wrap">
            <h1>
                <?php echo esc_html__( 'Cancellation Request', 'order-cancellation' ); ?> #<?php echo (int) $request->id; ?>
                <a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">
                    <?php echo esc_html__( 'Back to list', 'order-cancellation' ); ?>
                </a>
            </h1>

            <div id="poststuff">
                <div id="post-body" class="metabox-holder columns-2">
                    <div id="post-body-content">
                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Request Details', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><?php echo esc_html__( 'ID', 'order-cancellation' ); ?></th>
                                        <td>#<?php echo (int) $request->id; ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Fluent Forms Entry ID', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $request->entry_id ?: '—' ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Customer Email', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $request->customer_email ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Order ID(s)', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $order_list ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Status', 'order-cancellation' ); ?></th>
                                        <td><span class="order-cancellation-status status-<?php echo esc_attr( strtolower( str_replace( ' ', '-', $request->status ) ) ); ?>"><?php echo esc_html( $request->status ); ?></span></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Cancellation Token', 'order-cancellation' ); ?></th>
                                        <td><code><?php echo esc_html( $request->cancellation_token ?: '—' ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Token Expires', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $request->token_expires_at ?: '—' ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Token Used', 'order-cancellation' ); ?></th>
                                        <td><?php echo $request->token_used ? esc_html__( 'Yes', 'order-cancellation' ) : esc_html__( 'No', 'order-cancellation' ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Submitted', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $request->created_at ); ?></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo esc_html__( 'Last Updated', 'order-cancellation' ); ?></th>
                                        <td><?php echo esc_html( $request->updated_at ); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <?php if ( $request->status === 'Pending' ) : ?>
                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Update Status', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                    <input type="hidden" name="action" value="order_cancellation_update_status" />
                                    <input type="hidden" name="request_id" value="<?php echo (int) $request->id; ?>" />
                                    <?php wp_nonce_field( 'order_cancellation_update_status_' . $request->id, '_wpnonce' ); ?>

                                    <table class="form-table">
                                        <tr>
                                            <th><label for="new_status"><?php echo esc_html__( 'New Status', 'order-cancellation' ); ?></label></th>
                                            <td>
                                                <select name="new_status" id="new_status" required>
                                                    <option value=""><?php echo esc_html__( '— Select —', 'order-cancellation' ); ?></option>
                                                    <option value="Refunded"><?php echo esc_html__( 'Refunded', 'order-cancellation' ); ?></option>
                                                    <option value="Denied"><?php echo esc_html__( 'Denied', 'order-cancellation' ); ?></option>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th><label for="admin_note"><?php echo esc_html__( 'Administrative Note', 'order-cancellation' ); ?></label></th>
                                            <td>
                                                <textarea name="admin_note" id="admin_note" rows="4" class="large-text" placeholder="<?php echo esc_attr__( 'Optional note about this status change...', 'order-cancellation' ); ?>"></textarea>
                                            </td>
                                        </tr>
                                    </table>

                                    <p class="submit">
                                        <button type="submit" class="button button-primary"><?php echo esc_html__( 'Update Status', 'order-cancellation' ); ?></button>
                                    </p>
                                </form>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Audit Trail', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <?php if ( empty( $audit_trail ) ) : ?>
                                    <p><?php echo esc_html__( 'No audit records yet.', 'order-cancellation' ); ?></p>
                                <?php else : ?>
                                    <table class="widefat fixed striped">
                                        <thead>
                                            <tr>
                                                <th><?php echo esc_html__( 'Date', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Previous Status', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'New Status', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Note', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Admin', 'order-cancellation' ); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ( $audit_trail as $record ) : ?>
                                                <tr>
                                                    <td><?php echo esc_html( $record->created_at ); ?></td>
                                                    <td><?php echo esc_html( $record->previous_status ?: '—' ); ?></td>
                                                    <td><span class="order-cancellation-status status-<?php echo esc_attr( strtolower( str_replace( ' ', '-', $record->new_status ) ) ); ?>"><?php echo esc_html( $record->new_status ); ?></span></td>
                                                    <td><?php echo esc_html( $record->admin_note ?: '—' ); ?></td>
                                                    <td>
                                                        <?php
                                                        if ( $record->admin_user_id ) {
                                                            $user = get_userdata( $record->admin_user_id );
                                                            echo $user ? esc_html( $user->display_name ) : '#' . esc_html( $record->admin_user_id );
                                                        } else {
                                                            echo esc_html__( 'Customer', 'order-cancellation' );
                                                        }
                                                        ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Email Delivery Log', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <?php if ( empty( $email_log ) ) : ?>
                                    <p><?php echo esc_html__( 'No email records yet.', 'order-cancellation' ); ?></p>
                                <?php else : ?>
                                    <table class="widefat fixed striped">
                                        <thead>
                                            <tr>
                                                <th><?php echo esc_html__( 'Date', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Type', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Recipient', 'order-cancellation' ); ?></th>
                                                <th><?php echo esc_html__( 'Status', 'order-cancellation' ); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ( $email_log as $record ) : ?>
                                                <tr>
                                                    <td><?php echo esc_html( $record->created_at ); ?></td>
                                                    <td><?php echo esc_html( $record->email_type ); ?></td>
                                                    <td><?php echo esc_html( $record->recipient ); ?></td>
                                                    <td>
                                                        <?php if ( $record->success ) : ?>
                                                            <span style="color: green;"><?php echo esc_html__( 'Delivered', 'order-cancellation' ); ?></span>
                                                        <?php else : ?>
                                                            <span style="color: red;"><?php echo esc_html__( 'Failed', 'order-cancellation' ); ?></span>
                                                            <?php if ( $record->error_message ) : ?>
                                                                &mdash; <?php echo esc_html( $record->error_message ); ?>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_settings_page(): void {
        $settings = get_option( 'order_cancellation_settings', [] );
        $form_id = $settings['form_id'] ?? '';
        $token_expiry_days = $settings['token_expiry_days'] ?? 30;
        $rate_limit_email = $settings['rate_limit_email'] ?? 25;
        $rate_limit_ip = $settings['rate_limit_ip'] ?? 50;
        $whitelist_emails = $settings['whitelist_emails'] ?? '';
        $whitelist_ips = $settings['whitelist_ips'] ?? '';
        $admin_emails = $settings['admin_emails'] ?? '';
        $retention_months = $settings['retention_months'] ?? 24;

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Order Cancellation Settings', 'order-cancellation' ); ?></h1>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="order_cancellation_save_settings" />
                <?php wp_nonce_field( 'order_cancellation_save_settings', '_wpnonce' ); ?>

                <div id="poststuff">
                    <div id="post-body" class="metabox-holder columns-1">
                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Fluent Forms Integration', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="form_id"><?php echo esc_html__( 'Cancellation Request Form', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <select name="form_id" id="form_id">
                                                <option value=""><?php echo esc_html__( '— Select Form —', 'order-cancellation' ); ?></option>
                                                <?php $this->render_form_options( $form_id ); ?>
                                            </select>
                                            <p class="description">
                                                <?php echo esc_html__( 'Select the Fluent Forms form used for cancellation requests.', 'order-cancellation' ); ?>
                                            </p>
                                            <?php if ( ! empty( $form_id ) ) : ?>
                                                <?php $this->render_form_compatibility( (int) $form_id ); ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="admin_emails"><?php echo esc_html__( 'Admin Notification Emails', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <textarea name="admin_emails" id="admin_emails" rows="3" class="large-text"><?php echo esc_textarea( $admin_emails ); ?></textarea>
                                            <p class="description">
                                                <?php echo esc_html__( 'One email per line. Leave empty to use the WordPress admin email.', 'order-cancellation' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Cancellation Token', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="token_expiry_days"><?php echo esc_html__( 'Token Expiry (days)', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <input type="number" name="token_expiry_days" id="token_expiry_days" value="<?php echo (int) $token_expiry_days; ?>" min="1" max="365" class="small-text" />
                                            <p class="description">
                                                <?php echo esc_html__( 'Number of days before the cancellation link expires.', 'order-cancellation' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Rate Limiting', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="rate_limit_email"><?php echo esc_html__( 'Max Submissions per Email per Hour', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <input type="number" name="rate_limit_email" id="rate_limit_email" value="<?php echo (int) $rate_limit_email; ?>" min="0" class="small-text" />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="rate_limit_ip"><?php echo esc_html__( 'Max Submissions per IP per Hour', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <input type="number" name="rate_limit_ip" id="rate_limit_ip" value="<?php echo (int) $rate_limit_ip; ?>" min="0" class="small-text" />
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Whitelist', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="whitelist_emails"><?php echo esc_html__( 'Whitelisted Emails', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <textarea name="whitelist_emails" id="whitelist_emails" rows="3" class="large-text"><?php echo esc_textarea( $whitelist_emails ); ?></textarea>
                                            <p class="description">
                                                <?php echo esc_html__( 'One email per line. These emails bypass rate limiting.', 'order-cancellation' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="whitelist_ips"><?php echo esc_html__( 'Whitelisted IP Addresses', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <textarea name="whitelist_ips" id="whitelist_ips" rows="3" class="large-text"><?php echo esc_textarea( $whitelist_ips ); ?></textarea>
                                            <p class="description">
                                                <?php echo esc_html__( 'One IP per line. These IPs bypass rate limiting.', 'order-cancellation' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><?php echo esc_html__( 'Data Retention', 'order-cancellation' ); ?></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="retention_months"><?php echo esc_html__( 'Retention Period (months)', 'order-cancellation' ); ?></label></th>
                                        <td>
                                            <input type="number" name="retention_months" id="retention_months" value="<?php echo (int) $retention_months; ?>" min="1" max="120" class="small-text" />
                                            <p class="description">
                                                <?php echo esc_html__( 'Data older than this period will be automatically deleted.', 'order-cancellation' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="submit">
                    <button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Settings', 'order-cancellation' ); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    private function get_forms_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'fluentform_forms';
    }

    private function render_form_options( $selected_form_id ): void {
        if ( ! $this->is_fluent_forms_active() ) {
            echo '<option disabled>' . esc_html__( 'Fluent Forms not active', 'order-cancellation' ) . '</option>';
            return;
        }

        global $wpdb;
        $table = $this->get_forms_table();

        $forms = $wpdb->get_results(
            "SELECT id, title FROM {$table} ORDER BY id ASC"
        );

        if ( empty( $forms ) ) {
            echo '<option disabled>' . esc_html__( 'No forms found', 'order-cancellation' ) . '</option>';
            return;
        }

        foreach ( $forms as $form ) {
            printf(
                '<option value="%d" %s>%s</option>',
                (int) $form->id,
                selected( (int) $selected_form_id, (int) $form->id, false ),
                esc_html( $form->title )
            );
        }
    }

    private function render_form_compatibility( int $form_id ): void {
        if ( ! $this->is_fluent_forms_active() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Fluent Forms is not active.', 'order-cancellation' ) . '</p></div>';
            return;
        }

        global $wpdb;
        $table = $this->get_forms_table();

        $form = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $form_id
            )
        );

        if ( ! $form ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Selected form not found.', 'order-cancellation' ) . '</p></div>';
            return;
        }

        $form_fields = json_decode( $form->form_fields, true );
        $fields = $form_fields['fields'] ?? [];
        $has_email = false;

        foreach ( $fields as $field ) {
            $element = $field['element'] ?? '';

            if ( $element === 'input_email' ) {
                $has_email = true;
            }
        }

        if ( $has_email ) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Form compatibility check passed. The form has the required fields.', 'order-cancellation' ) . '</p></div>';
        } else {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Form compatibility issue: Missing email field (input_email).', 'order-cancellation' ) . '</p></div>';
        }
    }

    public function render_error_log_page(): void {
        if ( isset( $_GET['cleared'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Error log cleared.', 'order-cancellation' ) . '</p></div>';
        }

        $total = ErrorLog::get_total();
        $logs = ErrorLog::get_all();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Error Log', 'order-cancellation' ); ?></h1>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="float: right;">
                <input type="hidden" name="action" value="order_cancellation_clear_error_log" />
                <?php wp_nonce_field( 'order_cancellation_clear_error_log', '_wpnonce' ); ?>
                <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Clear all error log entries?', 'order-cancellation' ) ); ?>');">
                    <?php echo esc_html__( 'Clear Log', 'order-cancellation' ); ?>
                </button>
            </form>

            <p><?php printf( esc_html__( 'Total entries: %d', 'order-cancellation' ), (int) $total ); ?></p>

            <?php if ( empty( $logs ) ) : ?>
                <p><?php echo esc_html__( 'No errors logged yet.', 'order-cancellation' ); ?></p>
            <?php else : ?>
                <table class="widefat fixed striped">
                    <thead>
                        <tr>
                            <th style="width: 10%;"><?php echo esc_html__( 'Date', 'order-cancellation' ); ?></th>
                            <th style="width: 12%;"><?php echo esc_html__( 'Source', 'order-cancellation' ); ?></th>
                            <th><?php echo esc_html__( 'Message', 'order-cancellation' ); ?></th>
                            <th style="width: 25%;"><?php echo esc_html__( 'Context', 'order-cancellation' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $logs as $log ) : ?>
                            <tr>
                                <td><?php echo esc_html( $log->created_at ); ?></td>
                                <td><code><?php echo esc_html( $log->source ); ?></code></td>
                                <td><?php echo esc_html( $log->message ); ?></td>
                                <td>
                                    <?php if ( $log->context ) : ?>
                                        <pre style="margin: 0; font-size: 11px; max-height: 80px; overflow: auto;"><?php echo esc_html( $log->context ); ?></pre>
                                    <?php else : ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public function handle_clear_error_log(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized.', 'order-cancellation' ) );
        }

        check_admin_referer( 'order_cancellation_clear_error_log', '_wpnonce' );

        ErrorLog::clear();

        $redirect_url = add_query_arg( [
            'page'    => 'order-cancellation-error-log',
            'cleared' => 1,
        ], admin_url( 'admin.php' ) );

        wp_safe_redirect( $redirect_url );
        exit;
    }

    public function handle_status_update(): void {
        try {
            if ( ! current_user_can( $this->get_admin_capability() ) ) {
                wp_die( esc_html__( 'Unauthorized.', 'order-cancellation' ) );
            }

            $request_id = (int) ( $_POST['request_id'] ?? 0 );
            $new_status = sanitize_text_field( $_POST['new_status'] ?? '' );
            $admin_note = sanitize_textarea_field( $_POST['admin_note'] ?? '' );

            check_admin_referer( 'order_cancellation_update_status_' . $request_id, '_wpnonce' );

            $audit_logger = new AuditLogger();
            $email_manager = new EmailManager();
            $status_manager = new StatusManager( $audit_logger, $email_manager );

            $result = $status_manager->change_status(
                $request_id,
                $new_status,
                $admin_note,
                get_current_user_id()
            );

            $redirect_url = add_query_arg( [
                'page'   => 'order-cancellation',
                'action' => 'view',
                'id'     => $request_id,
                'message' => $result['success'] ? 'status_updated' : 'status_error',
            ], admin_url( 'admin.php' ) );

            wp_safe_redirect( $redirect_url );
            exit;
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'handle_status_update', $e->getMessage(), [
                'request_id' => $_POST['request_id'] ?? 0,
                'file'       => $e->getFile(),
                'line'       => $e->getLine(),
            ] );

            $redirect_url = add_query_arg( [
                'page'    => 'order-cancellation',
                'message' => 'status_error',
            ], admin_url( 'admin.php' ) );

            wp_safe_redirect( $redirect_url );
            exit;
        }
    }

    public function handle_bulk_action(): void {
        try {
            if ( ! current_user_can( $this->get_admin_capability() ) ) {
                wp_die( esc_html__( 'Unauthorized.', 'order-cancellation' ) );
            }

            check_admin_referer( 'order_cancellation_bulk_action', '_wpnonce' );

            $action = $_POST['action'] ?? '';
            $request_ids = $_POST['request_ids'] ?? [];

            if ( empty( $action ) || empty( $request_ids ) ) {
                $redirect_url = add_query_arg( 'page', 'order-cancellation', admin_url( 'admin.php' ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }

            $status_map = [
                'bulk_refund'  => 'Refunded',
                'bulk_deny'    => 'Denied',
            ];

            $new_status = $status_map[ $action ] ?? '';

            if ( empty( $new_status ) ) {
                $redirect_url = add_query_arg( 'page', 'order-cancellation', admin_url( 'admin.php' ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }

            $audit_logger = new AuditLogger();
            $email_manager = new EmailManager();
            $status_manager = new StatusManager( $audit_logger, $email_manager );

            foreach ( $request_ids as $id ) {
                $status_manager->change_status(
                    (int) $id,
                    $new_status,
                    '',
                    get_current_user_id()
                );
            }
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'handle_bulk_action', $e->getMessage(), [
                'action' => $_POST['action'] ?? '',
                'file'   => $e->getFile(),
                'line'   => $e->getLine(),
            ] );
        }

        $redirect_url = add_query_arg( [
            'page'    => 'order-cancellation',
            'message' => 'bulk_updated',
        ], admin_url( 'admin.php' ) );

        wp_safe_redirect( $redirect_url );
        exit;
    }

    public function handle_save_settings(): void {
        try {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized.', 'order-cancellation' ) );
            }

            check_admin_referer( 'order_cancellation_save_settings', '_wpnonce' );

            $settings = [
                'form_id'          => (int) ( $_POST['form_id'] ?? 0 ),
                'token_expiry_days' => (int) ( $_POST['token_expiry_days'] ?? 30 ),
                'rate_limit_email'  => (int) ( $_POST['rate_limit_email'] ?? 25 ),
                'rate_limit_ip'     => (int) ( $_POST['rate_limit_ip'] ?? 50 ),
                'whitelist_emails'  => sanitize_textarea_field( $_POST['whitelist_emails'] ?? '' ),
                'whitelist_ips'     => sanitize_textarea_field( $_POST['whitelist_ips'] ?? '' ),
                'admin_emails'      => sanitize_textarea_field( $_POST['admin_emails'] ?? '' ),
                'retention_months'  => max( 1, (int) ( $_POST['retention_months'] ?? 24 ) ),
            ];

            update_option( 'order_cancellation_settings', $settings );
        } catch ( \Throwable $e ) {
            ErrorLog::add( 'handle_save_settings', $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ] );
        }

        $redirect_url = add_query_arg( [
            'page'    => 'order-cancellation-settings',
            'message' => 'settings_saved',
        ], admin_url( 'admin.php' ) );

        wp_safe_redirect( $redirect_url );
        exit;
    }
}
