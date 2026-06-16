# Order Cancellation — User Guide

## Overview

The Order Cancellation plugin allows customers to submit cancellation requests via a Fluent Forms form and lets administrators review, approve, or deny those requests. A secure token-based link system lets customers undo their own request if they change their mind.

## Requirements

- WordPress 6.0+
- WooCommerce 8.0+
- Fluent Forms 6.0+
- PHP 8.0+

## Installation

1. Copy the `order-cancellation` folder into `/wp-content/plugins/`.
2. Activate the plugin from **Plugins → Installed Plugins**.
3. Verify the **Order Cancellation** menu appears in the admin sidebar.

## Setup

### 1. Create the Cancellation Form in Fluent Forms

Build a form with **at least** these fields:

| Field Type | Label (example)      | Purpose                                 |
| ---------- | -------------------- | --------------------------------------- |
| Email      | Your Email           | Required. Used to verify order ownership |
| Text / Number / Repeater | Order ID(s) | One or more order IDs to cancel          |

**Guidelines:**
- The email field element must be `input_email`.
- The order ID field can be a text input, number field, textarea, or repeater.
- If you use a simple text/number field, customers can enter multiple IDs separated by commas, semicolons, or whitespace.
- A **repeater field** gives a structured multi-row interface and is recommended for multiple orders.
- Other fields (name, reason, notes) are optional.

### 2. Configure the Plugin

Go to **Order Cancellation → Settings**.

#### Form Selection
- Select the Fluent Forms form you created from the dropdown.
- A compatibility check will confirm the form has an email field.

#### Token Expiry
- The cancellation link sent to customers expires after this many days (default: 30).
- After expiry, the link shows an error message and cannot be used.

#### Rate Limiting
- **Max per email per hour** — stops the same email from submitting too many requests (default: 25).
- **Max per IP per hour** — stops a single IP from flooding submissions (default: 50).

#### Whitelist
- **Emails** — one per line. Whitelisted emails bypass rate limits entirely.
- **IPs** — one per line. Whitelisted IPs bypass rate limits.

#### Admin Notification Emails
- One email per line. These recipients get notified of new cancellation requests.
- Leave empty to send notifications to the WordPress admin email.

#### Data Retention
- Requests with a final status (`Refunded`, `Denied`, `Request Cancelled`) are automatically purged after this many months (default: 24).
- Audit logs and email logs for those requests are deleted at the same time.

### 3. Flush Permalinks

Visit **Settings → Permalinks** and click **Save Changes** (no changes needed). This ensures the cancellation URL endpoint works. The plugin attempts this automatically on first load.

## Customer Workflow

### Submitting a Cancellation Request

1. Customer fills in the cancellation form with their email and order ID(s).
2. **Validation performed:**
   - Email is valid.
   - Each order ID exists in WooCommerce.
   - Each order belongs to the submitted email address.
   - No duplicate active request exists for any of the order IDs.
   - Rate limits are respected.
3. On success, the request is stored with status **Pending**.
4. The customer receives a confirmation email.
5. Admins receive a notification email.

### Cancelling the Request (Customer Self-Service)

1. The confirmation email contains a link like:
   `https://yoursite.com/order-cancellation/cancel/{token}`
2. Visiting the link shows a confirmation page with the request details and a **"Yes, cancel my request"** button.
3. Clicking the button changes the request status to **Request Cancelled**.
4. The token is marked as used and cannot be reused.
5. Both the customer and admin receive confirmation emails.

## Admin Workflow

### Viewing Requests

Go to **Order Cancellation → Requests**.

- **Status filter tabs** — view All, Pending, Refunded, Denied, or Request Cancelled requests.
- **Search** — search by email, order ID, or request ID.
- **Sort** — click column headers to sort by ID or submission date.

### Processing a Pending Request

1. Click **View** on any request to see full details.
2. The detail page shows:
   - Request details (email, order IDs, token, dates).
   - **Update Status** form (only for Pending requests).
   - **Audit Trail** — every status change with timestamp and admin identity.
   - **Email Delivery Log** — each email sent and whether it succeeded.
3. Choose a new status:
   - **Refunded** — approve the cancellation. Customer receives a refund notification.
   - **Denied** — reject the cancellation. Customer receives a denial notification.
4. Optionally add an **Administrative Note** visible in the audit trail.
5. Click **Update Status**.

### Bulk Actions

Select multiple requests and use the **Bulk Actions** dropdown to mark them all Refunded or Denied at once.

## Status Transitions

Once a request leaves the Pending state, it cannot be changed again. The valid transitions are:

```
Pending ──► Refunded
Pending ──► Denied
Pending ──► Request Cancelled (customer self-service only, via token link)
```

## Email Notifications

| Email Type                | Trigger                        | Recipient       |
| ------------------------- | ------------------------------ | --------------- |
| Customer Confirmation     | Request submitted              | Customer        |
| Admin Notification        | Request submitted              | Admin(s)        |
| Customer Cancellation     | Customer cancels via link      | Customer        |
| Admin Cancellation Notice | Customer cancels via link      | Admin(s)        |
| Refund Notification       | Admin marks as Refunded        | Customer        |
| Denial Notification       | Admin marks as Denied          | Customer        |

Email failures are logged but never block request processing.

## Error Log

Go to **Order Cancellation → Error Log**.

Any PHP exceptions thrown during plugin execution are recorded here with:
- Timestamp
- Source (which function threw the error)
- Error message
- JSON context (request IDs, form IDs, file + line number)

Use the **Clear Log** button to wipe all entries.

## Uninstalling

Deactivating the plugin only stops scheduled cleanup tasks. To fully remove data, use **Plugins → Delete** (this triggers `uninstall.php`), which drops all custom database tables and removes plugin settings.
