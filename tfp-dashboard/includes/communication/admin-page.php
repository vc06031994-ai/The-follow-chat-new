<?php
if (!defined('ABSPATH')) exit;

/** Admin inbox renderer backed by the shared tfp_ticket CPT and message table. */
function tfp_admin_communication_render() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to access this page.', 'tfp-dashboard'), '', ['response' => 403]);
    $tickets = tfp_dashboard_get_visible_tickets(get_current_user_id());
    $categories = tfp_dashboard_ticket_categories();
    $statuses = tfp_dashboard_ticket_statuses();
    $counts = ['open' => 0, 'pending' => 0, 'resolved' => 0];
    foreach ($tickets as $ticket) {
        $status = get_post_meta($ticket->ID, '_tfp_status', true) ?: 'open';
        if ($status === 'in_progress') $counts['open']++;
        elseif (isset($counts[$status])) $counts[$status]++;
    }
    ?>
    <div class="tfp-admin-breadcrumb"><span><?php esc_html_e('Admin', 'tfp-dashboard'); ?></span><b>/</b><strong><?php esc_html_e('Communication', 'tfp-dashboard'); ?></strong></div>
    <header class="tfp-admin-communication-heading"><div><h1><?php esc_html_e('Communication', 'tfp-dashboard'); ?></h1><p><?php esc_html_e('Platform support inbox — access issues, technical help, and admin messaging', 'tfp-dashboard'); ?></p></div></header>
    <main class="tfp-admin-communication" data-admin-communication>
        <section class="tfp-admin-comm-stats" aria-label="<?php esc_attr_e('Support inbox summary', 'tfp-dashboard'); ?>">
            <article><small><?php esc_html_e('Open', 'tfp-dashboard'); ?></small><strong><?php echo esc_html($counts['open']); ?></strong><span><?php esc_html_e('All Active Communications', 'tfp-dashboard'); ?></span></article>
            <article><small><?php esc_html_e('Pending Reply', 'tfp-dashboard'); ?></small><strong><?php echo esc_html($counts['pending']); ?></strong><span><?php esc_html_e('Communications Waiting Reply', 'tfp-dashboard'); ?></span></article>
            <article><small><?php esc_html_e('Resolved', 'tfp-dashboard'); ?></small><strong><?php echo esc_html($counts['resolved']); ?></strong><span><?php esc_html_e('All Completed Communication Tasks', 'tfp-dashboard'); ?></span></article>
        </section>
        <section class="tfp-admin-comm-inbox">
            <aside class="tfp-admin-comm-list">
                <div class="tfp-admin-comm-tools"><div class="tfp-admin-comm-search"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.7"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg><input type="search" placeholder="<?php esc_attr_e('Search Name or Cohort', 'tfp-dashboard'); ?>" data-admin-comm-search aria-label="<?php esc_attr_e('Search communications', 'tfp-dashboard'); ?>"></div>
                    <div class="tfp-admin-comm-filters" data-admin-comm-filters><button class="is-active" data-filter="all" type="button">All</button><button data-filter="open" type="button">Open</button><button data-filter="access" type="button">Access</button><button data-filter="technical" type="button">Technical</button><button data-filter="onboarding" type="button">Onboarding</button></div>
                </div>
                <div class="tfp-admin-comm-items" data-admin-comm-items>
                <?php foreach ($tickets as $ticket) :
                    $owner_id = (int) get_post_meta($ticket->ID, '_tfp_student_id', true);
                    $owner = get_userdata($owner_id);
                    $category = get_post_meta($ticket->ID, '_tfp_category', true) ?: 'access';
                    $status = get_post_meta($ticket->ID, '_tfp_status', true) ?: 'open';
                    $last = tfp_chat_get_last_message($ticket->ID);
                    $name = $owner ? $owner->display_name : $ticket->post_title;
                    $owner_roles = $owner ? (array) $owner->roles : [];
                    $role_label = array_intersect(['facilitator', 'group_leader'], $owner_roles) ? __('Facilitator', 'tfp-dashboard') : __('Disciple', 'tfp-dashboard');
                    $preview = $last ? wp_trim_words(wp_strip_all_tags($last->message), 9) : $ticket->post_title;
                    $time = $last ? human_time_diff(strtotime($last->created_at), current_time('timestamp')) : human_time_diff(get_post_timestamp($ticket), current_time('timestamp'));
                    $cohort = get_user_meta($owner_id, 'tfp_cohort_choice', true);
                    $cohort_name = $cohort ? get_the_title(absint($cohort)) : '';
                    $assignee_id = absint(get_post_meta($ticket->ID, '_tfp_assigned_admin', true));
                    $assignee = $assignee_id ? get_userdata($assignee_id) : null;
                    ?>
                    <button class="tfp-admin-comm-item" type="button" data-admin-comm-item data-ticket-id="<?php echo esc_attr($ticket->ID); ?>" data-status="<?php echo esc_attr($status); ?>" data-category="<?php echo esc_attr($category); ?>" data-search="<?php echo esc_attr(strtolower($name . ' ' . $cohort_name . ' ' . $ticket->post_title . ' ' . $preview)); ?>" data-title="<?php echo esc_attr($ticket->post_title); ?>" data-name="<?php echo esc_attr($name); ?>" data-role="<?php echo esc_attr($role_label); ?>" data-cohort="<?php echo esc_attr($cohort_name); ?>" data-assignee="<?php echo esc_attr($assignee ? $assignee->display_name : 'Unassigned'); ?>" data-assignee-id="<?php echo esc_attr($assignee_id); ?>">
                        <span class="tfp-admin-comm-avatar"><?php echo get_avatar($owner_id, 42); ?></span><span class="tfp-admin-comm-item-info"><span class="tfp-admin-comm-topline"><b><?php echo esc_html($name); ?></b><small><?php echo esc_html($time . ' ' . __('ago', 'tfp-dashboard')); ?></small></span><span class="tfp-admin-comm-category"><i class="is-<?php echo esc_attr($category); ?>"></i><?php echo esc_html($categories[$category] ?? ucfirst($category)); ?></span><span class="tfp-admin-comm-preview"><?php echo esc_html($preview); ?></span></span>
                    </button>
                <?php endforeach; ?>
                <?php if (!$tickets) : ?><p class="tfp-admin-comm-empty"><?php esc_html_e('No support conversations yet.', 'tfp-dashboard'); ?></p><?php endif; ?>
                </div>
            </aside>
            <section class="tfp-admin-comm-thread" data-admin-comm-thread aria-label="<?php esc_attr_e('Conversation thread', 'tfp-dashboard'); ?>">
                <div class="tfp-admin-comm-empty-thread" data-admin-comm-empty><?php esc_html_e('Select a communication to view the conversation.', 'tfp-dashboard'); ?></div>
                <div class="tfp-admin-comm-active" data-admin-comm-active hidden>
                    <header class="tfp-admin-comm-header"><div class="tfp-admin-comm-owner"><span class="tfp-admin-comm-large-avatar" data-admin-comm-avatar></span><div><h2 data-admin-comm-name></h2><small data-admin-comm-subtitle></small><label class="tfp-admin-comm-category-picker" aria-label="<?php esc_attr_e('Issue tag', 'tfp-dashboard'); ?>"><i aria-hidden="true"></i><select data-admin-comm-category><?php foreach ($categories as $key => $label) : ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?><option value="bug"><?php esc_html_e('Bug', 'tfp-dashboard'); ?></option><option value="onboarding"><?php esc_html_e('Onboarding', 'tfp-dashboard'); ?></option><option value="facilitator"><?php esc_html_e('Facilitator', 'tfp-dashboard'); ?></option></select></label></div></div><div class="tfp-admin-comm-actions"><label><?php esc_html_e('Status', 'tfp-dashboard'); ?><select data-admin-comm-status><?php foreach ($statuses as $key => $label) : ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label><label><?php esc_html_e('Assigned to:', 'tfp-dashboard'); ?><select data-admin-comm-assignee aria-label="<?php esc_attr_e('Assign to admin', 'tfp-dashboard'); ?>"><option value="0"><?php esc_html_e('Unassigned', 'tfp-dashboard'); ?></option><?php foreach (get_users(['role' => 'administrator', 'fields' => ['ID', 'display_name']]) as $admin) : ?><option value="<?php echo esc_attr($admin->ID); ?>"><?php echo esc_html($admin->display_name); ?></option><?php endforeach; ?></select></label><button type="button" data-admin-comm-resolve><?php esc_html_e('Mark Resolved', 'tfp-dashboard'); ?></button></div></header>
                    <p class="tfp-admin-comm-save-message" data-admin-comm-save-message aria-live="polite"></p>
                    <div class="tfp-admin-comm-messages" data-admin-comm-messages></div>
                    <form class="tfp-admin-comm-reply" data-admin-comm-reply><input type="text" data-admin-comm-input placeholder="<?php esc_attr_e('Type a reply...', 'tfp-dashboard'); ?>" required><button type="submit"><?php esc_html_e('Reply', 'tfp-dashboard'); ?></button></form>
                </div>
            </section>
        </section>
        <div class="tfp-admin-comm-modal" data-admin-comm-modal hidden>
            <div class="tfp-admin-comm-modal-backdrop" data-admin-comm-modal-close></div>
            <form class="tfp-admin-comm-modal-card" data-admin-comm-new-form>
                <header><div><h2><?php esc_html_e('New message', 'tfp-dashboard'); ?></h2><p><?php esc_html_e('Send a private platform-support message to a Disciple or Facilitator.', 'tfp-dashboard'); ?></p></div><button type="button" aria-label="<?php esc_attr_e('Close', 'tfp-dashboard'); ?>" data-admin-comm-modal-close>×</button></header>
                <label><?php esc_html_e('Find user', 'tfp-dashboard'); ?><input type="search" data-admin-comm-user-search placeholder="<?php esc_attr_e('Search by name or email', 'tfp-dashboard'); ?>" autocomplete="off"></label>
                <div class="tfp-admin-comm-user-results" data-admin-comm-user-results aria-live="polite"></div>
                <input type="hidden" name="recipient_id" data-admin-comm-recipient>
                <p class="tfp-admin-comm-selected-user" data-admin-comm-selected hidden></p>
                <label><?php esc_html_e('Subject', 'tfp-dashboard'); ?><input name="subject" type="text" required></label>
                <label><?php esc_html_e('Message', 'tfp-dashboard'); ?><textarea name="message" rows="4" required></textarea></label>
                <label><?php esc_html_e('Issue tag', 'tfp-dashboard'); ?><select name="category" required><option value="onboarding"><?php esc_html_e('Onboarding', 'tfp-dashboard'); ?></option><option value="access"><?php esc_html_e('Access Issue', 'tfp-dashboard'); ?></option><option value="technical"><?php esc_html_e('Technical', 'tfp-dashboard'); ?></option><option value="bug"><?php esc_html_e('Bug', 'tfp-dashboard'); ?></option><option value="facilitator"><?php esc_html_e('Facilitator', 'tfp-dashboard'); ?></option></select></label>
                <p class="tfp-admin-comm-modal-note"><?php esc_html_e('Use this for targeted support or onboarding only. Cohort discussion, class questions, theology, and homework clarification belong in Discord.', 'tfp-dashboard'); ?></p>
                <p class="tfp-admin-comm-modal-error" data-admin-comm-create-error aria-live="polite"></p>
                <footer><button type="button" data-admin-comm-modal-close><?php esc_html_e('Cancel', 'tfp-dashboard'); ?></button><button type="submit"><?php esc_html_e('Send message', 'tfp-dashboard'); ?></button></footer>
            </form>
        </div>
    </main>
    <?php
}
