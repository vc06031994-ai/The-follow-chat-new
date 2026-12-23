<?php
/** Identity exception dialog. Verification integrations are not configured here. */
if (!defined('ABSPATH')) exit;
?>
<div class="tfp-identity-dialog-overlay" data-identity-dialog-overlay hidden>
    <div class="tfp-identity-dialog-backdrop" data-identity-dialog-close></div>
    <section class="tfp-identity-dialog" id="tfp-verification-identity-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-identity-dialog-title" aria-describedby="tfp-identity-dialog-subtitle" tabindex="-1">
        <header class="tfp-identity-dialog-header">
            <div><h2 id="tfp-identity-dialog-title" data-identity-name></h2><p id="tfp-identity-dialog-subtitle"><?php esc_html_e('Identity', 'tfp-dashboard'); ?></p></div>
            <button type="button" class="tfp-identity-dialog-close" data-identity-dialog-close aria-label="<?php esc_attr_e('Close identity details', 'tfp-dashboard'); ?>">&times;</button>
        </header>
        <div class="tfp-identity-dialog-person">
            <img data-identity-avatar alt="" hidden>
            <div><strong data-identity-name></strong><small><?php esc_html_e('Identity', 'tfp-dashboard'); ?></small></div>
        </div>
        <h3><?php esc_html_e('Exception Details', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Issue', 'tfp-dashboard'); ?></dt><dd data-identity-issue></dd></div>
            <div><dt><?php esc_html_e('Priority', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Status', 'tfp-dashboard'); ?></dt><dd><span class="tfp-identity-dialog-status" data-identity-status></span></dd></div>
            <div><dt><?php esc_html_e('Flagged', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><?php esc_html_e('Evidence Gallery', 'tfp-dashboard'); ?></h3>
        <div class="tfp-identity-dialog-evidence">
            <article>
                <svg viewBox="0 0 40 32" width="40" height="32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="38" height="26" rx="4"/><circle cx="13" cy="13" r="4"/><path d="M5 25c1-5 4-7 8-7s7 2 8 7M26 12h8M26 19h8"/></svg>
                <strong><?php esc_html_e('Government ID Upload', 'tfp-dashboard'); ?></strong>
                <small><?php esc_html_e('OCR quality score: unavailable', 'tfp-dashboard'); ?></small>
                <button type="button" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Vector.png'); ?>" alt="" aria-hidden="true" width="14" height="14"><?php esc_html_e('View Full Image', 'tfp-dashboard'); ?></button>
            </article>
            <article>
                <svg viewBox="0 0 40 40" width="40" height="40" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="36" height="36" rx="4"/><circle cx="20" cy="15" r="6"/><path d="M8 36c1-8 5-12 12-12s11 4 12 12"/></svg>
                <strong><?php esc_html_e('Selfie Verification', 'tfp-dashboard'); ?></strong>
                <small><?php esc_html_e('Face match score: unavailable', 'tfp-dashboard'); ?></small>
                <button type="button" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Vector.png'); ?>" alt="" aria-hidden="true" width="14" height="14"><?php esc_html_e('View Selfie', 'tfp-dashboard'); ?></button>
            </article>
        </div>
        <h3><label for="tfp-identity-admin-notes"><?php esc_html_e('Admin Notes', 'tfp-dashboard'); ?></label></h3>
        <textarea id="tfp-identity-admin-notes" rows="4" disabled placeholder="<?php esc_attr_e('Notes are not connected yet.', 'tfp-dashboard'); ?>"></textarea>
        <p class="tfp-identity-dialog-notice"><?php esc_html_e('Evidence, notes and verification actions are not connected yet.', 'tfp-dashboard'); ?></p>
        <footer class="tfp-identity-dialog-actions">
            <button type="button" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Arrow_Sub_Down_Left.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><?php esc_html_e('Re-request Upload', 'tfp-dashboard'); ?></button>
            <button type="button" class="is-primary" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Check.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><?php esc_html_e('Override & Approve', 'tfp-dashboard'); ?></button>
        </footer>
    </section>
</div>
