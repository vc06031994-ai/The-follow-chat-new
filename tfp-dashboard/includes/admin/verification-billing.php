<?php
/** Billing compliance tab. Only show information supported by existing records. */
if (!defined('ABSPATH')) exit;
?>
<section class="tfp-admin-verification-panel tfp-admin-verification-billing" aria-labelledby="tfp-verification-billing-title">
    <h2 id="tfp-verification-billing-title"><?php esc_html_e('Billing Compliance', 'tfp-dashboard'); ?></h2>
    <div class="tfp-admin-verification-table-wrap">
        <table class="tfp-admin-verification-table tfp-admin-overview-table tfp-admin-verification-billing-table">
            <thead><tr>
                <th scope="col"><?php esc_html_e('Person', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Form', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('TIN Status', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Payout Account', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Held Funds', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($visible as $row) : ?>
                    <tr data-verification-row>
                        <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                        <td><?php echo esc_html($row['issue']); ?></td>
                        <?php // TIN verification, payout status and held funds have no verified data source here. ?>
                        <td><span aria-label="<?php esc_attr_e('TIN status unavailable', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span aria-label="<?php esc_attr_e('Payout account status unavailable', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span aria-label="<?php esc_attr_e('Held funds unavailable', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td>
                            <?php if (!empty($row['url'])) : ?>
                                <a class="tfp-billing-review" href="<?php echo esc_url($row['url']); ?>"<?php tfp_admin_verification_billing_trigger_attrs($row); ?>><?php esc_html_e('Review', 'tfp-dashboard'); ?></a>
                            <?php else : ?>
                                <span aria-label="<?php esc_attr_e('Review unavailable', 'tfp-dashboard'); ?>">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visible) : ?>
                    <tr data-verification-empty><td colspan="6"><?php esc_html_e('No billing compliance records are available.', 'tfp-dashboard'); ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
