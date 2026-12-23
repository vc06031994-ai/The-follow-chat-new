<?php
/** Escalation tab: uses existing flagged verification records. */
if (!defined('ABSPATH')) exit;
?>
<section class="tfp-admin-verification-panel tfp-admin-verification-escalations" aria-labelledby="tfp-verification-escalation-title">
    <h2 id="tfp-verification-escalation-title"><?php esc_html_e('Escalation Queue', 'tfp-dashboard'); ?></h2>
    <div class="tfp-admin-verification-table-wrap">
        <table class="tfp-admin-verification-table tfp-admin-overview-table tfp-admin-verification-escalations-table">
            <thead><tr>
                <th scope="col"><?php esc_html_e('Person', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Issue', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Escalated By', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Date', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'tfp-dashboard'); ?></th>
                <th scope="col"><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($visible as $row) : ?>
                    <tr data-verification-row>
                        <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                        <td><?php echo esc_html($row['issue']); ?></td>
                        <?php // The current escalation flag does not record who escalated it or when. ?>
                        <td><span aria-label="<?php esc_attr_e('Escalated by unavailable', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span aria-label="<?php esc_attr_e('Escalation date unavailable', 'tfp-dashboard'); ?>">&mdash;</span></td>
                        <td><span class="tfp-escalation-status is-<?php echo esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))); ?>"><?php echo esc_html($row['status']); ?></span></td>
                        <td>
                            <?php if (!empty($row['url'])) : ?>
                                <a class="tfp-escalation-view" href="<?php echo esc_url($row['url']); ?>"<?php tfp_admin_verification_escalation_trigger_attrs($row); ?>><?php esc_html_e('View Case', 'tfp-dashboard'); ?></a>
                            <?php else : ?>
                                <span aria-label="<?php esc_attr_e('Case view unavailable', 'tfp-dashboard'); ?>">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visible) : ?>
                    <tr data-verification-empty><td colspan="6"><?php esc_html_e('No escalated cases are available.', 'tfp-dashboard'); ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
