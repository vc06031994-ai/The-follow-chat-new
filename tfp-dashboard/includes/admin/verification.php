<?php
if (!defined('ABSPATH')) exit;

/** Build the live verification ledger from the existing student-document and financial-aid records. */
function tfp_admin_verification_rows() {
    $rows = [];
    $category_for = static function ($title, $type) {
        $text = strtolower($title . ' ' . $type);
        if (strpos($text, 'identity') !== false || strpos($text, 'passport') !== false || strpos($text, 'verification') !== false || preg_match('/\bid\b/', $text)) return 'identity';
        if (strpos($text, 'tax') !== false || strpos($text, 'w-9') !== false || strpos($text, 'w-8') !== false || strpos($text, 'billing') !== false || strpos($text, 'receipt') !== false || strpos($text, 'payment') !== false) return 'billing';
        return 'paperwork';
    };
    $status_label = static function ($status, $kind) {
        if ($kind === 'aid') return ['pending' => __('Needs Review', 'tfp-dashboard'), 'approved' => __('Active', 'tfp-dashboard'), 'rejected' => __('Closed', 'tfp-dashboard')][$status] ?? ucfirst($status);
        return ['pending' => __('Pending', 'tfp-dashboard'), 'signed' => __('Active', 'tfp-dashboard'), 'active' => __('Active', 'tfp-dashboard'), 'expired' => __('Needs Review', 'tfp-dashboard'), 'cancelled' => __('Closed', 'tfp-dashboard')][$status] ?? ucfirst(str_replace('_', ' ', $status));
    };

    $documents = get_posts(['post_type' => 'tfp_student_document', 'post_status' => ['publish', 'private', 'pending'], 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    foreach ($documents as $post) {
        $user_id = absint(get_post_meta($post->ID, '_user_id', true));
        $user = $user_id ? get_userdata($user_id) : false;
        $title = get_the_title($post);
        $type = (string) get_post_meta($post->ID, '_type', true) ?: __('Document', 'tfp-dashboard');
        $raw_status = (string) get_post_meta($post->ID, '_status', true) ?: 'pending';
        $category = $category_for($title, $type);
        $rows[] = [
            'id' => (int) $post->ID, 'kind' => 'document', 'user_id' => $user_id,
            'name' => $user ? $user->display_name : __('Unassigned', 'tfp-dashboard'),
            'category' => $category, 'issue' => $title, 'priority' => $type,
            'status' => $status_label($raw_status, 'document'), 'raw_status' => $raw_status,
            'date' => get_the_date('Y-m-d', $post), 'avatar' => get_avatar_url($user_id, ['size' => 64]),
            'url' => get_edit_post_link($post->ID, ''),
            'escalated' => (bool) get_post_meta($post->ID, '_tfp_verification_escalated', true),
            'search' => strtolower(($user ? $user->display_name : '') . ' ' . $title . ' ' . $type . ' ' . $category . ' ' . $raw_status),
        ];
    }

    $applications = get_posts(['post_type' => 'tfp_financial_aid', 'post_status' => ['publish', 'private', 'pending'], 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    foreach ($applications as $post) {
        $user_id = absint(get_post_meta($post->ID, '_tfp_student_id', true));
        $user = $user_id ? get_userdata($user_id) : false;
        $raw_status = (string) get_post_meta($post->ID, '_tfp_status', true) ?: 'pending';
        $aid_type = (string) get_post_meta($post->ID, '_tfp_aid_type', true) ?: __('Financial assistance application', 'tfp-dashboard');
        $program_id = absint(get_post_meta($post->ID, '_tfp_program_id', true));
        $program = $program_id ? get_the_title($program_id) : '';
        $issue = $program ? sprintf(__('%1$s — %2$s', 'tfp-dashboard'), $aid_type, $program) : $aid_type;
        $rows[] = [
            'id' => (int) $post->ID, 'kind' => 'financial_aid', 'user_id' => $user_id,
            'name' => $user ? $user->display_name : get_the_title($post),
            'category' => 'billing', 'issue' => $issue, 'priority' => __('Financial Aid', 'tfp-dashboard'),
            'status' => $status_label($raw_status, 'aid'), 'raw_status' => $raw_status,
            'date' => get_the_date('Y-m-d', $post), 'avatar' => get_avatar_url($user_id, ['size' => 64]),
            'url' => get_edit_post_link($post->ID, ''),
            'escalated' => (bool) get_post_meta($post->ID, '_tfp_verification_escalated', true),
            'search' => strtolower(($user ? $user->display_name : '') . ' ' . $issue . ' billing ' . $raw_status),
        ];
    }

    usort($rows, static function ($a, $b) { return strcmp($b['date'], $a['date']); });
    return $rows;
}

/** Print safely escaped data for the identity details dialog. */
function tfp_admin_verification_identity_trigger_attrs($row) {
    echo ' data-verification-identity-open aria-haspopup="dialog" aria-controls="tfp-verification-identity-dialog"';
    echo ' data-case-name="' . esc_attr($row['name']) . '"';
    echo ' data-case-issue="' . esc_attr($row['issue']) . '"';
    echo ' data-case-status="' . esc_attr($row['status']) . '"';
    echo ' data-case-status-class="' . esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))) . '"';
    echo ' data-case-avatar="' . esc_url($row['avatar']) . '"';
}

/** Print safely escaped data for the billing details dialog. */
function tfp_admin_verification_billing_trigger_attrs($row) {
    echo ' data-verification-billing-open aria-haspopup="dialog" aria-controls="tfp-verification-billing-dialog"';
    echo ' data-case-name="' . esc_attr($row['name']) . '"';
    echo ' data-case-issue="' . esc_attr($row['issue']) . '"';
    echo ' data-case-form="' . esc_attr($row['kind'] === 'document' ? $row['issue'] : '') . '"';
    echo ' data-case-status="' . esc_attr($row['status']) . '"';
    echo ' data-case-status-class="' . esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))) . '"';
    echo ' data-case-avatar="' . esc_url($row['avatar']) . '"';
}

/** Print safely escaped data for the escalation details dialog. */
function tfp_admin_verification_escalation_trigger_attrs($row) {
    echo ' data-verification-escalation-open aria-haspopup="dialog" aria-controls="tfp-verification-escalation-dialog"';
    echo ' data-case-name="' . esc_attr($row['name']) . '"';
    echo ' data-case-issue="' . esc_attr($row['issue']) . '"';
    echo ' data-case-status="' . esc_attr($row['status']) . '"';
    echo ' data-case-status-class="' . esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))) . '"';
    echo ' data-case-avatar="' . esc_url($row['avatar']) . '"';
}

/** Print safely escaped data for the paperwork details dialog. */
function tfp_admin_verification_paperwork_trigger_attrs($row) {
    $issued = (string) get_post_meta($row['id'], '_date_issued', true);
    $issued_label = $issued !== '' ? mysql2date('M j, Y', $issued) : '';
    $signed_at = (string) get_post_meta($row['id'], '_signed_at', true);
    $signed = $row['raw_status'] === 'signed' || $signed_at !== '';
    $signature_label = $signed ? __('Signed', 'tfp-dashboard') : ($row['raw_status'] === 'pending' ? __('Pending', 'tfp-dashboard') : '');
    $can_remind = !$signed && in_array($row['raw_status'], ['pending', 'active'], true) && !empty($row['user_id']);
    echo ' data-verification-paperwork-open aria-haspopup="dialog" aria-controls="tfp-verification-paperwork-dialog"';
    echo ' data-case-name="' . esc_attr($row['name']) . '"';
    echo ' data-case-issue="' . esc_attr($row['issue']) . '"';
    echo ' data-case-status="' . esc_attr($row['status']) . '"';
    echo ' data-case-status-class="' . esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))) . '"';
    echo ' data-case-avatar="' . esc_url($row['avatar']) . '"';
    echo ' data-case-issued="' . esc_attr($issued_label) . '"';
    echo ' data-case-signature="' . esc_attr($signature_label) . '"';
    echo ' data-case-id="' . esc_attr($row['id']) . '"';
    echo ' data-case-can-remind="' . ($can_remind ? '1' : '0') . '"';
}

/** Render Verification Ledger in the shared Admin Dashboard shell. */
add_action('wp_ajax_tfp_admin_verification_remind', function () {
    check_ajax_referer('tfp_admin_verification', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => __('Not allowed.', 'tfp-dashboard')], 403);
    $case_id = isset($_POST['case_id']) ? absint($_POST['case_id']) : 0;
    $kind = isset($_POST['case_type']) ? sanitize_key(wp_unslash($_POST['case_type'])) : '';
    $expected_type = $kind === 'document' ? 'tfp_student_document' : ($kind === 'financial_aid' ? 'tfp_financial_aid' : '');
    if (!$case_id || !$expected_type || get_post_type($case_id) !== $expected_type) wp_send_json_error(['message' => __('Verification record not found.', 'tfp-dashboard')], 404);
    $user_id = $kind === 'document' ? absint(get_post_meta($case_id, '_user_id', true)) : absint(get_post_meta($case_id, '_tfp_student_id', true));
    $user = $user_id ? get_userdata($user_id) : false;
    if (!$user || !is_email($user->user_email)) wp_send_json_error(['message' => __('Applicant email is not available.', 'tfp-dashboard')], 400);
    $subject = sprintf(__('[%s] Verification follow-up', 'tfp-dashboard'), get_bloginfo('name'));
    if ($kind === 'document') {
        $body = sprintf(__('Hello %1$s,\n\nThis is a reminder about “%2$s”. Please sign in to your account and review the document in your dashboard. If you have already completed this, you can ignore this message.\n\nThank you,\n%3$s', 'tfp-dashboard'), $user->display_name, get_the_title($case_id), get_bloginfo('name'));
    } else {
        $body = sprintf(__('Hello %1$s,\n\nWe are following up about your financial assistance application. Please sign in to your account and review your application details. If no action is needed, our team will contact you with an update.\n\nThank you,\n%2$s', 'tfp-dashboard'), $user->display_name, get_bloginfo('name'));
    }
    if (!wp_mail($user->user_email, $subject, $body)) wp_send_json_error(['message' => __('The reminder email could not be sent.', 'tfp-dashboard')], 500);
    update_post_meta($case_id, '_tfp_verification_last_reminded_at', current_time('mysql'));
    update_post_meta($case_id, '_tfp_verification_last_reminded_by', get_current_user_id());
    wp_send_json_success(['message' => __('Reminder sent.', 'tfp-dashboard')]);
});

function tfp_admin_verification_render() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to access this page.', 'tfp-dashboard'), '', ['response' => 403]);
    $rows = tfp_admin_verification_rows();
    $tabs = ['all' => __('Verification Ledger', 'tfp-dashboard'), 'identity' => __('Identity (KYC)', 'tfp-dashboard'), 'paperwork' => __('Paperwork (NDAs)', 'tfp-dashboard'), 'billing' => __('Billing Compliance', 'tfp-dashboard'), 'escalation' => __('Escalations', 'tfp-dashboard')];
    $filter = isset($_GET['verification_category']) ? sanitize_key(wp_unslash($_GET['verification_category'])) : 'all';
    if (!isset($tabs[$filter])) $filter = 'all';
    $counts = ['pending' => 0, 'identity' => 0, 'unsigned' => 0, 'escalated' => 0];
    foreach ($rows as $row) {
        if (in_array($row['status'], [__('Needs Review', 'tfp-dashboard'), __('Pending', 'tfp-dashboard')], true)) $counts['pending']++;
        if ($row['category'] === 'identity' && in_array($row['status'], [__('Needs Review', 'tfp-dashboard'), __('Pending', 'tfp-dashboard')], true)) $counts['identity']++;
        if ($row['kind'] === 'document' && $row['raw_status'] === 'pending') $counts['unsigned']++;
        if ($row['escalated']) $counts['escalated']++;
    }
    $visible = array_values(array_filter($rows, static function ($row) use ($filter) {
        if ($filter === 'all') return true;
        if ($filter === 'escalation') return $row['escalated'];
        return $row['category'] === $filter;
    }));
    ?>
    <div class="tfp-admin-breadcrumb"><span><?php esc_html_e('Admin', 'tfp-dashboard'); ?></span><b>/</b><strong><?php esc_html_e('Verification', 'tfp-dashboard'); ?></strong></div>
    <header class="tfp-admin-verification-heading"><h1><?php esc_html_e('Verification', 'tfp-dashboard'); ?></h1><p><?php esc_html_e('Approval gate for identity, paperwork & billing exceptions requiring admin action.', 'tfp-dashboard'); ?></p></header>
    <main class="tfp-admin-verification-page" data-verification-page data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-remind-nonce="<?php echo esc_attr(wp_create_nonce('tfp_admin_verification')); ?>">
        <section class="tfp-admin-verification-stats" aria-label="<?php esc_attr_e('Verification summary', 'tfp-dashboard'); ?>">
            <article><small><?php esc_html_e('Pending Review', 'tfp-dashboard'); ?></small><strong><?php echo esc_html(number_format_i18n($counts['pending'])); ?></strong><span><?php esc_html_e('Awaiting admin action', 'tfp-dashboard'); ?></span></article>
            <article><small><?php esc_html_e('Identity Flags', 'tfp-dashboard'); ?></small><strong class="is-alert"><?php echo esc_html(number_format_i18n($counts['identity'])); ?></strong><span><?php esc_html_e('KYC / ID quality issues', 'tfp-dashboard'); ?></span></article>
            <article><small><?php esc_html_e('Unsigned Docs', 'tfp-dashboard'); ?></small><strong><?php echo esc_html(number_format_i18n($counts['unsigned'])); ?></strong><span><?php esc_html_e('Contracts & waivers', 'tfp-dashboard'); ?></span></article>
            <article><small><?php esc_html_e('Escalated', 'tfp-dashboard'); ?></small><strong class="is-alert"><?php echo esc_html(number_format_i18n($counts['escalated'])); ?></strong><span><?php esc_html_e('Legal / compliance queue', 'tfp-dashboard'); ?></span></article>
        </section>
        <nav class="tfp-admin-verification-tabs" aria-label="<?php esc_attr_e('Verification categories', 'tfp-dashboard'); ?>">
            <?php foreach ($tabs as $key => $label) : ?><a class="<?php echo $filter === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['view' => 'verification', 'verification_category' => $key], tfp_admin_dashboard_page_url())); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?>
        </nav>
        <?php if ($filter === 'identity') : ?>
            <?php require __DIR__ . '/verification-identity.php'; ?>
        <?php elseif ($filter === 'paperwork') : ?>
            <?php require __DIR__ . '/verification-paperwork.php'; ?>
        <?php elseif ($filter === 'escalation') : ?>
            <?php require __DIR__ . '/verification-escalations.php'; ?>
        <?php elseif ($filter === 'billing') : ?>
            <?php require __DIR__ . '/verification-billing.php'; ?>
        <?php else : ?>
        <section class="tfp-admin-verification-panel"><h2><?php esc_html_e('Outstanding Exceptions', 'tfp-dashboard'); ?></h2>
            <div class="tfp-admin-verification-table-wrap"><table class="tfp-admin-verification-table tfp-admin-overview-table"><thead><tr><th><?php esc_html_e('Disciple / Facilitator', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Category', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Issue / Document', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Priority', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Status', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th></tr></thead><tbody>
            <?php foreach ($visible as $row) : ?><tr data-verification-row data-search="<?php echo esc_attr($row['search']); ?>">
                <td><div class="tfp-admin-verification-person"><img src="<?php echo esc_url($row['avatar']); ?>" alt=""><strong><?php echo esc_html($row['name']); ?></strong></div></td>
                <td><?php echo esc_html(ucfirst($row['category'])); ?></td><td><?php echo esc_html($row['issue']); ?></td><td><?php echo esc_html($row['priority']); ?></td>
                <td><span class="tfp-admin-verification-status is-<?php echo esc_attr(sanitize_html_class(strtolower(str_replace(' ', '-', $row['status'])))); ?>"><?php echo esc_html($row['status']); ?></span></td>
                <td><div class="tfp-admin-verification-actions"><a href="<?php echo esc_url($row['url']); ?>" class="tfp-admin-verification-action"<?php if ($row['category'] === 'identity') { tfp_admin_verification_identity_trigger_attrs($row); } elseif ($row['category'] === 'billing') { tfp_admin_verification_billing_trigger_attrs($row); } elseif ($row['category'] === 'paperwork' && $row['kind'] === 'document') { tfp_admin_verification_paperwork_trigger_attrs($row); } ?>><?php esc_html_e('View', 'tfp-dashboard'); ?></a><a href="<?php echo esc_url($row['url']); ?>" class="tfp-admin-verification-action"><?php esc_html_e('Edit', 'tfp-dashboard'); ?></a><button type="button" class="tfp-admin-verification-remind" data-remind-type="<?php echo esc_attr($row['kind']); ?>" data-remind-id="<?php echo esc_attr($row['id']); ?>"><?php esc_html_e('Remind', 'tfp-dashboard'); ?></button></div></td>
            </tr><?php endforeach; ?>
            <?php if (!$visible) : ?><tr data-verification-empty><td colspan="6"><?php esc_html_e('No verification records are available in this category.', 'tfp-dashboard'); ?></td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
        <?php endif; ?>
        <?php require __DIR__ . '/verification-identity-dialog.php'; ?>
        <?php require __DIR__ . '/verification-billing-dialog.php'; ?>
        <?php require __DIR__ . '/verification-escalation-dialog.php'; ?>
        <?php require __DIR__ . '/verification-paperwork-dialog.php'; ?>
    </main>
    <?php
}
