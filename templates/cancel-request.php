<?php
/**
 * Template for displaying the cancellation request page.
 *
 * Available variables:
 * @var bool   $valid      Whether the token is valid
 * @var string $message    Status or error message
 * @var string $token      The cancellation token (only when valid)
 * @var string $order_list Comma-separated order IDs (only when valid)
 * @var string $created_at Submission timestamp (only when valid)
 * @var string $email      Customer email (only when valid)
 * @var bool   $success    Whether cancellation was processed (only on POST success)
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="order-cancellation-page" style="max-width: 600px; margin: 40px auto; padding: 20px;">

    <?php if ( ! $valid && ! empty( $message ) ) : ?>

        <div style="padding: 20px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #dc3232; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h2 style="margin-top: 0; color: #dc3232;"><?php echo esc_html__( 'Error', 'order-cancellation' ); ?></h2>
            <p><?php echo esc_html( $message ); ?></p>
        </div>

    <?php elseif ( isset( $success ) && $success ) : ?>

        <div style="padding: 20px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #46b450; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h2 style="margin-top: 0; color: #46b450;"><?php echo esc_html__( 'Request Cancelled', 'order-cancellation' ); ?></h2>
            <p><?php echo esc_html( $message ); ?></p>
        </div>

    <?php elseif ( $valid ) : ?>

        <div style="padding: 20px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #ffb900; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h2 style="margin-top: 0;"><?php echo esc_html__( 'Cancel Your Cancellation Request', 'order-cancellation' ); ?></h2>

            <table style="width: 100%; border-collapse: collapse; margin: 15px 0;">
                <tr>
                    <th style="text-align: left; padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html__( 'Order ID(s)', 'order-cancellation' ); ?></th>
                    <td style="padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html( $order_list ); ?></td>
                </tr>
                <tr>
                    <th style="text-align: left; padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html__( 'Submitted', 'order-cancellation' ); ?></th>
                    <td style="padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html( $created_at ); ?></td>
                </tr>
                <tr>
                    <th style="text-align: left; padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html__( 'Email', 'order-cancellation' ); ?></th>
                    <td style="padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html( $email ); ?></td>
                </tr>
                <tr>
                    <th style="text-align: left; padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html__( 'Status', 'order-cancellation' ); ?></th>
                    <td style="padding: 8px; border-bottom: 1px solid #eee;"><?php echo esc_html__( 'Pending', 'order-cancellation' ); ?></td>
                </tr>
            </table>

            <p><?php echo esc_html__( 'Are you sure you want to cancel this cancellation request?', 'order-cancellation' ); ?></p>

            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field( 'cancel_request_' . $token, '_wpnonce' ); ?>
                <button type="submit" style="background: #dc3232; color: #fff; border: none; padding: 10px 20px; cursor: pointer; font-size: 16px;">
                    <?php echo esc_html__( 'Yes, cancel my request', 'order-cancellation' ); ?>
                </button>
            </form>
        </div>

    <?php endif; ?>

</div>
