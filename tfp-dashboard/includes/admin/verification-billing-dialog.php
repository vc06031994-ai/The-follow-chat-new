<?php
/** Billing exception dialog. Compliance actions are not connected yet. */
if (!defined('ABSPATH')) exit;
?>
<div class="tfp-identity-dialog-overlay" data-billing-dialog-overlay hidden>
    <div class="tfp-identity-dialog-backdrop" data-billing-dialog-close></div>
    <section class="tfp-identity-dialog" id="tfp-verification-billing-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-billing-dialog-title" aria-describedby="tfp-billing-dialog-subtitle" tabindex="-1">
        <header class="tfp-identity-dialog-header">
            <div><h2 id="tfp-billing-dialog-title" data-billing-name></h2><p id="tfp-billing-dialog-subtitle"><?php esc_html_e('Billing Exception', 'tfp-dashboard'); ?></p></div>
            <button type="button" class="tfp-identity-dialog-close" data-billing-dialog-close aria-label="<?php esc_attr_e('Close billing details', 'tfp-dashboard'); ?>">&times;</button>
        </header>
        <div class="tfp-identity-dialog-person">
            <img data-billing-avatar alt="" hidden>
            <div><strong data-billing-name></strong><small><?php esc_html_e('Billing', 'tfp-dashboard'); ?></small></div>
        </div>
        <h3><?php esc_html_e('Exception Details', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Issue', 'tfp-dashboard'); ?></dt><dd data-billing-issue></dd></div>
            <div><dt><?php esc_html_e('Priority', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Status', 'tfp-dashboard'); ?></dt><dd><span class="tfp-identity-dialog-status" data-billing-status></span></dd></div>
            <div><dt><?php esc_html_e('Flagged', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><?php esc_html_e('Billing Record', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Form Type', 'tfp-dashboard'); ?></dt><dd data-billing-form>&mdash;</dd></div>
            <div><dt><?php esc_html_e('TIN Status', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Held Funds', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Payout Account', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><label for="tfp-billing-admin-notes"><?php esc_html_e('Admin Notes', 'tfp-dashboard'); ?></label></h3>
        <textarea id="tfp-billing-admin-notes" rows="4" disabled placeholder="<?php esc_attr_e('Notes are not connected yet.', 'tfp-dashboard'); ?>"></textarea>
        <p class="tfp-identity-dialog-notice"><?php esc_html_e('TIN verification, held funds, payout status, notes and billing actions are not connected yet.', 'tfp-dashboard'); ?></p>
        <footer class="tfp-identity-dialog-actions">
            <button type="button" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Arrow_Sub_Down_Left.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><?php esc_html_e('Re-request Form', 'tfp-dashboard'); ?></button>
            <button type="button" class="is-primary" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Check.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><?php esc_html_e('Manual Override', 'tfp-dashboard'); ?></button>
        </footer>
    </section>
</div>
