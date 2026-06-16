# Order Cancellation — Developer Guide

## Architecture

The plugin follows a single-class-per-responsibility pattern under the `OrderCancellation` namespace. All business logic lives in `src/` with PSR-4-compatible autoloading.

```
┌─────────────────────────────┐
│  order-cancellation.php     │  Bootstrap (constants, autoloader,
│                             │  activation, deactivation, cron, init)
└────────────┬────────────────┘
             │ instantiates
     ┌───────┼───────┬──────────────────┐
     ▼       ▼       ▼                  ▼
┌────────┐ ┌─────────┐ ┌────────────┐ ┌────────────────┐
│ Admin  │ │Frontend │ │ RateLimiter │ │ CancellationToken│
│        │ │Handler  │ │ Validation  │ │                │
│        │ │         │ │             │ │                │
│        │ │         │ │ StatusMgr   │ │ EmailManager   │
│        │ │         │ │ AuditLogger │ │                │
└────────┘ └─────────┘ └────────────┘ └────────────────┘
     │          │
     │          └──── Fluent Forms hooks (validation, submission)
     │                 Rewrite endpoint /order-cancellation/cancel/{token}
     │
     └──── Admin menu pages, WP_List_Table, settings, error log
```

## File Structure

```
order-cancellation/
├── order-cancellation.php      # Plugin bootstrap
├── uninstall.php               # Cleanup on deletion
├── assets/
│   └── admin.css               # Admin status badge styling
├── templates/
│   └── cancel-request.php      # Customer-facing cancellation confirmation page
└── src/
    ├── Admin.php               # Admin menus, settings, WP_List_Table
    ├── AuditLogger.php          # Immutable insert-only audit trail
    ├── CancellationToken.php    # Secure token generation & validation
    ├── Database.php             # Schema management, table name helpers
    ├── EmailManager.php         # Email sending with delivery logging
    ├── ErrorLog.php             # Plugin error logging & viewing
    ├── FrontendHandler.php      # Fluent Forms hooks + rewrite endpoint
    ├── RateLimiter.php          # Per-email and per-IP rate limiting
    ├── StatusManager.php        # Enforced status transitions
    └── Validation.php           # Order existence, email ownership, duplicates
```

## Database Schema

All tables use the WordPress `{$wpdb->prefix}` prefix and are created via `dbDelta()`.

### `order_cancellation_requests`

| Column              | Type                       | Description                            |
| ------------------- | -------------------------- | -------------------------------------- |
| id                  | BIGINT(20) UNSIGNED AI PK  |                                        |
| entry_id            | BIGINT(20) UNSIGNED        | Fluent Forms entry ID                  |
| customer_email      | VARCHAR(255)               | Billing email                          |
| order_ids           | TEXT                       | Serialized array of WooCommerce order IDs |
| status              | VARCHAR(20)                | Pending, Refunded, Denied, Request Cancelled |
| cancellation_token  | VARCHAR(128) UNIQUE        | 64-char hex token                      |
| token_expires_at    | DATETIME                   | Expiry date                            |
| token_used          | TINYINT(1)                 | 0 = unused, 1 = used                   |
| created_at          | DATETIME                   |                                        |
| updated_at          | DATETIME                   | Auto-updates on change                 |

Indexes: `customer_email`, `status`

### `order_cancellation_audit`

| Column          | Type                       | Description              |
| --------------- | -------------------------- | ------------------------ |
| id              | BIGINT(20) UNSIGNED AI PK  |                          |
| request_id      | BIGINT(20) UNSIGNED        | FK to requests table     |
| previous_status | VARCHAR(20)                | Nullable for initial log |
| new_status      | VARCHAR(20)                |                          |
| admin_note      | TEXT                       | Optional                 |
| admin_user_id   | BIGINT(20) UNSIGNED        | Null for customer action |
| created_at      | DATETIME                   |                          |

Indexes: `request_id`

### `order_cancellation_email_log`

| Column         | Type                       | Description            |
| -------------- | -------------------------- | ---------------------- |
| id             | BIGINT(20) UNSIGNED AI PK  |                        |
| request_id     | BIGINT(20) UNSIGNED        | FK to requests table   |
| email_type     | VARCHAR(50)                | e.g. customer_confirmation |
| recipient      | VARCHAR(255)               |                        |
| success        | TINYINT(1)                 | 1 = sent, 0 = failed   |
| error_message  | TEXT                       | Nullable               |
| created_at     | DATETIME                   |                        |

Indexes: `request_id`

### `order_cancellation_rate_limits`

| Column      | Type                       | Description          |
| ----------- | -------------------------- | -------------------- |
| id          | BIGINT(20) UNSIGNED AI PK  |                      |
| identifier  | VARCHAR(255)               | Email or IP address  |
| type        | VARCHAR(10)                | `email` or `ip`      |
| created_at  | DATETIME                   |                      |

Indexes: `(identifier, type)`, `created_at`

### `order_cancellation_error_log`

| Column      | Type                       | Description              |
| ----------- | -------------------------- | ------------------------ |
| id          | BIGINT(20) UNSIGNED AI PK  |                          |
| source      | VARCHAR(100)               | Calling function name    |
| message     | TEXT                       | Exception message        |
| context     | TEXT                       | JSON-encoded debug data  |
| created_at  | DATETIME                   |                          |

Indexes: `source`, `created_at`

## Class Reference

### `Database` (static)

- `get_requests_table()`, `get_audit_table()`, `get_email_log_table()`, `get_rate_limits_table()`, `get_error_log_table()` — return full table names with prefix.
- `create_tables()` — runs `dbDelta()` for all tables. Idempotent.
- `drop_tables()` — destroys all tables and options. Called on uninstall.
- `maybe_upgrade()` — compares stored version with `DB_VERSION`. Called on each `plugins_loaded`.

### `Validation`

- `validate(string $email, array $order_ids): array` — runs all checks and returns an array of error messages (empty = valid).
- Validates email format, order existence (`wc_get_order`), email ownership (`get_billing_email()`), duplicate detection, and rate limits.
- `record_submission(string $email)` — increments rate limit counters.

### `CancellationToken`

- `generate(int $request_id): string` — creates a `bin2hex(random_bytes(32))` token, stores it on the request with an expiration date.
- `is_valid(string $token): array` — returns `['valid' => bool, 'request' => object|null, 'message' => string]`.
- `mark_as_used(int $request_id)` — sets `token_used = 1`.
- `get_cancel_url(string $token): string` — returns the full URL for the cancellation link.

### `RateLimiter`

- `check_rate_limit(string $email, string $ip): bool` — returns false if either per-email or per-IP limit is exceeded.
- `increment(string $email, string $ip)` — inserts rows into the rate_limits table.
- `cleanup()` — deletes entries older than 1 hour. Hooked to `order_cancellation_cleanup` (hourly cron).

### `StatusManager`

- `change_status(int $request_id, string $new_status, string $admin_note, ?int $admin_user_id): array` — validates the transition, updates the request, logs to audit, sends relevant emails.
- `can_transition(string $from, string $to): bool` — validates against the transition map.
- `get_valid_statuses(): array` — returns `['Pending', 'Refunded', 'Denied', 'Request Cancelled']`.

Valid transitions are hard-coded:
```
Pending ───► Refunded
Pending ───► Denied
Pending ───► Request Cancelled
```
All other transitions return `['success' => false]`.

### `EmailManager`

- `send_customer_confirmation(object $request): bool`
- `send_admin_notification(object $request): bool`
- `send_cancellation_confirmed(object $request): bool`
- `send_admin_cancellation_notification(object $request): bool`
- `send_refund_notification(object $request, string $admin_note): bool`
- `send_denial_notification(object $request, string $admin_note): bool`

All methods log delivery status to the email_log table. Failures never throw exceptions — they return `false` and the caller continues.

Emails use `wp_mail()` with `Content-Type: text/plain; charset=UTF-8`.

### `AuditLogger`

- `log(int $request_id, ?string $previous_status, string $new_status, string $admin_note, ?int $admin_user_id)` — appends an immutable audit record.
- `get_audit_trail(int $request_id): array` — returns all records for a request in chronological order.

### `ErrorLog`

- `add(string $source, string $message, array $context = [])` — insert an error log entry.
- `get_all(int $limit = 100, int $offset = 0): array` — fetch entries descending by date.
- `get_total(): int` — count of all entries.
- `clear()` — truncates the error_log table.
- `prune(int $days = 30)` — deletes entries older than the threshold. Called daily in retention cleanup.

### `Admin`

- `register_hooks()` — attaches all admin_menu, admin_post, and script/style hooks.
- `add_admin_menu()` — registers the main menu and three submenus: Requests, Settings, Error Log.
- `render_requests_page()` — renders `Requests_List_Table` or detail view.
- `render_settings_page()` — form for form selection, token expiry, rate limits, whitelist, admin emails, retention.
- `handle_status_update()` — POST handler for single status change.
- `handle_bulk_action()` — POST handler for bulk status changes.
- `handle_save_settings()` — POST handler for settings form.
- `render_error_log_page()` — table view of error log with clear button.
- `handle_clear_error_log()` — POST handler to truncate error log.

### `FrontendHandler`

- `register_hooks()` — attaches Fluent Forms filters/actions and rewrite endpoint.
- `validate_form_submission($errors, $formData, $form, $fields)` — hooked to `fluentform/validation_errors`. Runs all validation and appends errors.
- `handle_form_submission($insertId, $formData, $form)` — hooked to `fluentform/submission_inserted`. Creates the request record, generates token, sends emails.
- `handle_cancel_endpoint()` — hooked to `template_redirect`. Dispatches GET (show confirmation) or POST (process cancellation).

### `Requests_List_Table` (extends `WP_List_Table`)

- Displays requests with columns: ID, Customer Email, Order IDs, Status, Submitted, Actions.
- Supports status filter views, search, sorting by ID and date.
- Bulk actions: Mark Refunded, Mark Denied.

## Fluent Forms Integration

The plugin integrates at two hook points:

1. **`fluentform/validation_errors`** (filter, priority 10, 4 args)
   - Fires before submission is saved.
   - Returns custom validation errors for email format, order existence, duplicates, rate limits.
   - Errors are displayed inline in the Fluent Forms form.

2. **`fluentform/submission_inserted`** (action, priority 10, 3 args)
   - Fires after submission is saved.
   - Inserts a row into `order_cancellation_requests`.
   - Generates a cancellation token.
   - Sends confirmation emails.

### Field Mapping Logic

`FrontendHandler::get_field_mapping()` scans the form's `form_fields` JSON and identifies:

- **Email field** — element type `input_email`. Required.
- **Order ID field** — checked in order: repeater (`input_repeatier`, `repeater_field`, `input_repeater`) → `input_text` → `input_number` → `textarea`. Optional.

If no email field is found, `get_field_mapping()` returns `null` and both hooks silently return without processing.

### Order ID Parsing

`FrontendHandler::parse_order_ids()` handles two formats:

- **Repeater fields**: The value is parsed as either a JSON string (common in Fluent Forms) or a nested array. Each row's values are flattened into a single array.
- **Simple inputs**: The value is split by whitespace, commas, or semicolons.

## Cancellation Endpoint

Registered via `add_rewrite_rule()`:

```
^order-cancellation/cancel/([^/]*)/?
  → index.php?cancel_token=$matches[1]
```

The `cancel_token` query variable is registered via `query_vars` filter.

**GET request**: Renders `templates/cancel-request.php` with the request details and a confirmation form. The template uses `get_header()` / `get_footer()` so it inherits the active theme.

**POST request**: Validates nonce (`cancel_request_{token}`), checks token validity, changes status to Request Cancelled, marks token as used.

## Cron Jobs

| Hook                                  | Schedule | Purpose                                   |
| ------------------------------------- | -------- | ----------------------------------------- |
| `order_cancellation_cleanup`          | hourly   | Purge rate limit entries older than 1 hour |
| `order_cancellation_retention_cleanup` | daily    | Purge old requests + audit + email logs   |

Both are registered during plugin activation and unscheduled on deactivation.

## Error Handling

All request processing entry points are wrapped in `try/catch (\Throwable $e)` blocks:

- `FrontendHandler::validate_form_submission()`
- `FrontendHandler::handle_form_submission()`
- `FrontendHandler::show_cancellation_confirmation()`
- `FrontendHandler::process_cancellation()`
- `Admin::handle_status_update()`
- `Admin::handle_bulk_action()`
- `Admin::handle_save_settings()`

Caught exceptions are logged via `ErrorLog::add()` with source, message, and contextual data. The user-facing flow continues gracefully without exposing internal errors.

Email failures are also logged to the `email_log` table but never throw — the `send_*` methods return `bool`.

## Extending the Plugin

### Custom Statuses

Edit `StatusManager::TRANSITIONS` and `StatusManager::VALID_STATUSES`. Add corresponding email methods to `EmailManager`. Update the admin status update form in `Admin::render_detail_view()`.

### Additional Validation Rules

Extend `Validation::validate()`. The method receives the customer's email and an array of validated order IDs. Return additional error messages as strings in the array.

### Custom Email Templates

Override `EmailManager::send_*` methods. Each method builds a plain-text message string. Replace with HTML by changing the `Content-Type` header and using proper HTML templates.

### Fluent Forms Hook Replacement

If you want to use a different form plugin, replace the hooks in `FrontendHandler::register_hooks()`:
- Replace `fluentform/validation_errors` with your new form's validation filter.
- Replace `fluentform/submission_inserted` with your new form's post-submission action.
- The `validate_form_submission()` and `handle_form_submission()` methods accept `($formData, $form)` — adapt the interface as needed.

## Adding New DB Tables

1. Add a static table name method to `Database` (e.g., `get_foo_table()`).
2. Add the `CREATE TABLE` SQL to the `$sql` array in `create_tables()`.
3. Add the `DROP TABLE` line to `drop_tables()`.
4. Bump `DB_VERSION` constant to trigger `maybe_upgrade()` on existing installs.
