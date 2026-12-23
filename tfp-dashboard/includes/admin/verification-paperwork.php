<?php
/** Paperwork tab. Values come from the existing student document records. */
if (!defined('ABSPATH')) exit;
$paperwork_statuses = [
    'pending' => __('Pending', 'tfp-dashboard'),
    'signed' => __('Signed', 'tfp-dashboard'),
    'active' => __('Active', 'tfp-dashboard'),
    'expired' => __('Expired', 'tfp-dashboard'),
    'cancelled' => __('Cancelled', 'tfp-dashboard'),
];
?>
<section class="tfp-admin-verification-panel tfp-admin-verification-paperwork" aria-labelledby="tfp-verification-paperwork-title">
    <h2 id="tfp-verification-paperwork-title"><?php esc_html_e('Paperwork & Signature Tracking', 'tfp-dashboard'); ?></h2>
    <div class="tfp-admin-verification-table-wrap">
        <table class="tfp-admin-verification-table tfp-admin-overview-table tfp-admin-verification-paperwork-table">
            <thead><tr>
                <th scope="col"><?php esc_html_e('Person', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Document', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Issued', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Signed', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($visible as $row) :
                    $issued = (string) get_post_meta($row['id'], '_date_issued', true);
                    $signed_at = (string) get_post_meta($row['id'], '_signed_at', true);
                    $raw_status = (string) $row['raw_status'];
                    $signed = $raw_status === 'signed' || $signed_at !== '';
                    $signature_pending = !$signed && $raw_status === 'pending';
                    $status_label = $paperwork_statuses[$raw_status] ?? __('Unknown', 'tfp-dashboard');
                    ?>
                    <tr data-verification-row>
                        <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                        <td><?php echo esc_html($row['issue']); ?></td>
                        <td><?php echo $issued !== '' ? esc_html(mysql2date('M j, Y', $issued)) : '&mdash;'; ?></td>
                        <td>
                            <?php if ($signed) : ?><span class="tfp-paperwork-badge is-signed"><?php esc_html_e('Signed', 'tfp-dashboard'); ?></span>
                            <?php elseif ($signature_pending) : ?><span class="tfp-paperwork-badge is-pending"><?php esc_html_e('Pending', 'tfp-dashboard'); ?></span>
                            <?php else : ?><span aria-label="<?php esc_attr_e('Signature status unavailable', 'tfp-dashboard'); ?>">&mdash;</span><?php endif; ?>
                        </td>
                        <td><span class="tfp-paperwork-badge is-<?php echo esc_attr(sanitize_html_class($raw_status)); ?>"><?php echo esc_html($status_label); ?></span></td>
                        <td>
                            <?php if (!$signed && in_array($raw_status, ['pending', 'active'], true) && !empty($row['user_id'])) : ?>
                                <button type="button" class="tfp-paperwork-remind" data-remind-type="document" data-remind-id="<?php echo esc_attr($row['id']); ?>"><?php esc_html_e('Remind', 'tfp-dashboard'); ?></button>
                            <?php else : ?><span aria-label="<?php esc_attr_e('Reminder unavailable', 'tfp-dashboard'); ?>">&mdash;</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visible) : ?>
                    <tr data-verification-empty><td colspan="6"><?php esc_html_e('No paperwork records are available.', 'tfp-dashboard'); ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
