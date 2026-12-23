<?php
/** Identity tab content. The shared Verification shell and other tabs remain unchanged. */
if (!defined('ABSPATH')) exit;
?>
<section class="tfp-admin-verification-panel tfp-admin-verification-identity" aria-labelledby="tfp-verification-identity-title">
    <h2 id="tfp-verification-identity-title"><?php esc_html_e('Identity Verification (KYC)', 'tfp-dashboard'); ?></h2>
    <div class="tfp-admin-verification-table-wrap">
        <table class="tfp-admin-verification-table tfp-admin-overview-table tfp-admin-verification-identity-table">
            <thead><tr>
                <th scope="col"><?php esc_html_e('Disciple / Facilitator', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('ID Type', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('OCR Score', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Selfie Match', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('AML Check', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($visible as $row) : ?>
                    <tr data-verification-row>
                        <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                        <td><?php echo esc_html($row['priority']); ?></td>
                        <?php // No OCR, selfie-match or AML source is configured; never imply a verification result. ?>
                        <td><span aria-label="<?php esc_attr_e('OCR score not available', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span aria-label="<?php esc_attr_e('Selfie match not available', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span aria-label="<?php esc_attr_e('AML check not available', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td>
                            <?php if (!empty($row['url'])) : ?>
                                <a class="tfp-admin-verification-identity-review" href="<?php echo esc_url($row['url']); ?>"<?php tfp_admin_verification_identity_trigger_attrs($row); ?>><?php esc_html_e('Review ID', 'tfp-dashboard'); ?></a>
                            <?php else : ?>
                                <span aria-label="<?php esc_attr_e('Review is unavailable', 'tfp-dashboard'); ?>">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visible) : ?>
                    <tr data-verification-empty><td colspan="6"><?php esc_html_e('No identity verification records are available.', 'tfp-dashboard'); ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
