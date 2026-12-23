<?php
/** Escalation case dialog. Resolution and legal-hold integrations are not configured. */
if (!defined('ABSPATH')) exit;
?>
<div class="tfp-identity-dialog-overlay" data-escalation-dialog-overlay hidden>
    <div class="tfp-identity-dialog-backdrop" data-escalation-dialog-close></div>
    <section class="tfp-identity-dialog" id="tfp-verification-escalation-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-escalation-dialog-title" aria-describedby="tfp-escalation-dialog-subtitle" tabindex="-1">
        <header class="tfp-identity-dialog-header">
            <div><h2 id="tfp-escalation-dialog-title" data-escalation-name></h2><p id="tfp-escalation-dialog-subtitle"><?php esc_html_e('Escalation Exception', 'tfp-dashboard'); ?></p></div>
            <button type="button" class="tfp-identity-dialog-close" data-escalation-dialog-close aria-label="<?php esc_attr_e('Close escalation details', 'tfp-dashboard'); ?>">&times;</button>
        </header>
        <div class="tfp-identity-dialog-person">
            <img data-escalation-avatar alt="" hidden>
            <div><strong data-escalation-name></strong><small><?php esc_html_e('Escalation Exception', 'tfp-dashboard'); ?></small></div>
        </div>
        <h3><?php esc_html_e('Exception Details', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Issue', 'tfp-dashboard'); ?></dt><dd data-escalation-issue></dd></div>
            <div><dt><?php esc_html_e('Priority', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Status', 'tfp-dashboard'); ?></dt><dd><span class="tfp-identity-dialog-status" data-escalation-status></span></dd></div>
            <div><dt><?php esc_html_e('Flagged', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><?php esc_html_e('Case Notes', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Escalated By', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Date Escalated', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Legal Hold', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><label for="tfp-escalation-admin-notes"><?php esc_html_e('Admin Notes', 'tfp-dashboard'); ?></label></h3>
        <textarea id="tfp-escalation-admin-notes" rows="4" disabled placeholder="<?php esc_attr_e('Notes are not connected yet.', 'tfp-dashboard'); ?>"></textarea>
        <p class="tfp-identity-dialog-notice"><?php esc_html_e('Escalation details, legal hold, notes and case resolution are not connected yet.', 'tfp-dashboard'); ?></p>
        <footer class="tfp-identity-dialog-actions">
            <button type="button" data-escalation-dialog-close><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/></svg><?php esc_html_e('Close', 'tfp-dashboard'); ?></button>
            <button type="button" class="is-primary" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Check.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><?php esc_html_e('Mark Resolved', 'tfp-dashboard'); ?></button>
        </footer>
    </section>
</div>
