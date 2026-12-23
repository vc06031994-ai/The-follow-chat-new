<?php
/** Paperwork exception dialog, using the existing document reminder action. */
if (!defined('ABSPATH')) exit;
?>
<div class="tfp-identity-dialog-overlay" data-paperwork-dialog-overlay hidden>
    <div class="tfp-identity-dialog-backdrop" data-paperwork-dialog-close></div>
    <section class="tfp-identity-dialog" id="tfp-verification-paperwork-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-paperwork-dialog-title" aria-describedby="tfp-paperwork-dialog-subtitle" tabindex="-1">
        <header class="tfp-identity-dialog-header">
            <div><h2 id="tfp-paperwork-dialog-title" data-paperwork-name></h2><p id="tfp-paperwork-dialog-subtitle"><?php esc_html_e('Paperwork Exception', 'tfp-dashboard'); ?></p></div>
            <button type="button" class="tfp-identity-dialog-close" data-paperwork-dialog-close aria-label="<?php esc_attr_e('Close paperwork details', 'tfp-dashboard'); ?>">&times;</button>
        </header>
        <div class="tfp-identity-dialog-person">
            <img data-paperwork-avatar alt="" hidden>
            <div><strong data-paperwork-name></strong><small><?php esc_html_e('Paperwork', 'tfp-dashboard'); ?></small></div>
        </div>
        <h3><?php esc_html_e('Exception Details', 'tfp-dashboard'); ?></h3>
        <dl class="tfp-identity-dialog-details">
            <div><dt><?php esc_html_e('Issue', 'tfp-dashboard'); ?></dt><dd data-paperwork-issue></dd></div>
            <div><dt><?php esc_html_e('Priority', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
            <div><dt><?php esc_html_e('Status', 'tfp-dashboard'); ?></dt><dd><span class="tfp-identity-dialog-status" data-paperwork-status></span></dd></div>
            <div><dt><?php esc_html_e('Flagged', 'tfp-dashboard'); ?></dt><dd>&mdash;</dd></div>
        </dl>
        <h3><?php esc_html_e('Document Preview', 'tfp-dashboard'); ?></h3>
        <div class="tfp-identity-dialog-evidence"><article>
            <svg viewBox="0 0 40 44" width="40" height="44" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 2h16l9 9v27a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V6a4 4 0 0 1 4-4Z"/><path d="M24 2v9h9M11 24h15M11 30h15"/></svg>
            <strong data-paperwork-document></strong>
            <small><span><?php esc_html_e('Issued:', 'tfp-dashboard'); ?></span> <span data-paperwork-issued>&mdash;</span> &middot; <span><?php esc_html_e('Signature:', 'tfp-dashboard'); ?></span> <span data-paperwork-signature>&mdash;</span></small>
            <button type="button" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Vector.png'); ?>" alt="" aria-hidden="true" width="14" height="14"><?php esc_html_e('Preview Document', 'tfp-dashboard'); ?></button>
        </article></div>
        <h3><label for="tfp-paperwork-reminder-message"><?php esc_html_e('Reminder Message', 'tfp-dashboard'); ?></label></h3>
        <textarea id="tfp-paperwork-reminder-message" rows="4" disabled placeholder="<?php esc_attr_e('The standard reminder message is sent automatically.', 'tfp-dashboard'); ?>"></textarea>
        <h3><label for="tfp-paperwork-admin-notes"><?php esc_html_e('Admin Notes', 'tfp-dashboard'); ?></label></h3>
        <textarea id="tfp-paperwork-admin-notes" rows="4" disabled placeholder="<?php esc_attr_e('Notes are not connected yet.', 'tfp-dashboard'); ?>"></textarea>
        <p class="tfp-identity-dialog-notice"><?php esc_html_e('Document preview, custom messages and admin notes are not connected. Send Reminder uses the existing standard email when available.', 'tfp-dashboard'); ?></p>
        <footer class="tfp-identity-dialog-actions">
            <button type="button" data-paperwork-dialog-close><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/></svg><?php esc_html_e('Cancel', 'tfp-dashboard'); ?></button>
            <button type="button" class="is-primary" data-paperwork-send data-remind-type="document" data-remind-id="" data-default-label="<?php esc_attr_e('Send Reminder', 'tfp-dashboard'); ?>" disabled><img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Check.png'); ?>" alt="" aria-hidden="true" width="24" height="24"><span data-paperwork-send-label><?php esc_html_e('Send Reminder', 'tfp-dashboard'); ?></span></button>
        </footer>
    </section>
</div>
