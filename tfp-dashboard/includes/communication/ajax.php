<?php
if (!defined('ABSPATH')) exit;

function tfp_chat_check_request()
{
    if (!is_user_logged_in()) {
        wp_send_json(['success' => false, 'message' => __('You must be logged in.', 'tfp-dashboard')], 403);
    }

    if (!isset($_POST['tfp_chat_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tfp_chat_nonce'])), 'tfp_chat_nonce')) {
        wp_send_json(['success' => false, 'message' => __('Security check failed.', 'tfp-dashboard')], 403);
    }
}

function tfp_chat_format_message_row($row)
{
    $sender = get_userdata($row->sender_id);

    return [
        'id'          => (int) $row->id,
        'ticket_id'   => (int) $row->ticket_id,
        'sender_id'   => (int) $row->sender_id,
        'sender_name' => $sender ? $sender->display_name : __('Unknown', 'tfp-dashboard'),
        'avatar_url'  => get_avatar_url((int) $row->sender_id, ['size' => 76]),
        'is_mine'     => (int) $row->sender_id === get_current_user_id(),
        'is_staff'    => tfp_dashboard_user_is_staff($row->sender_id),
        'message'     => wp_kses_post($row->message),
        'created_at'  => mysql2date('M j, g:i A', $row->created_at),
        'timestamp'   => strtotime($row->created_at),
    ];
}

/**
 * Create a new ticket + its first message.
 */
add_action('wp_ajax_tfp_chat_create_ticket', function () {
    tfp_chat_check_request();

    $subject  = isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '';
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash($_POST['category'])) : '';
    $message  = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';

    if (empty($subject) || empty($message) || !array_key_exists($category, tfp_dashboard_ticket_categories())) {
        wp_send_json(['success' => false, 'message' => __('Please fill in all fields.', 'tfp-dashboard')], 400);
    }

    $ticket_id = wp_insert_post([
        'post_type'   => 'tfp_ticket',
        'post_title'  => $subject,
        'post_status' => 'publish',
    ], true);

    if (is_wp_error($ticket_id)) {
        wp_send_json(['success' => false, 'message' => __('Could not create ticket.', 'tfp-dashboard')], 500);
    }

    $user_id = get_current_user_id();
    update_post_meta($ticket_id, '_tfp_status', 'open');
    update_post_meta($ticket_id, '_tfp_category', $category);
    update_post_meta($ticket_id, '_tfp_student_id', $user_id);

    $message_id = tfp_chat_insert_message($ticket_id, $user_id, $message);

    wp_send_json([
        'success'   => true,
        'ticket_id' => $ticket_id,
        'message'   => tfp_chat_format_message_row(tfp_chat_get_last_message($ticket_id)),
    ]);
});

/**
 * Send a message on an existing ticket. Flips status: a student reply
 * re-opens the ticket for staff ("open"); a staff reply hands it back
 * to the student ("pending").
 */
add_action('wp_ajax_tfp_chat_send_message', function () {
    tfp_chat_check_request();

    $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
    $message   = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $user_id   = get_current_user_id();

    if (!$ticket_id || get_post_type($ticket_id) !== 'tfp_ticket') {
        wp_send_json(['success' => false, 'message' => __('Ticket not found.', 'tfp-dashboard')], 404);
    }

    if (!tfp_chat_user_can_access_ticket($ticket_id, $user_id)) {
        wp_send_json(['success' => false, 'message' => __('You cannot access this ticket.', 'tfp-dashboard')], 403);
    }

    if (empty($message)) {
        wp_send_json(['success' => false, 'message' => __('Message cannot be empty.', 'tfp-dashboard')], 400);
    }

    $new_id = tfp_chat_insert_message($ticket_id, $user_id, $message);

    $new_status = current_user_can('manage_options') ? 'pending' : 'open';
    update_post_meta($ticket_id, '_tfp_status', $new_status);
    wp_update_post(['ID' => $ticket_id]); // bumps post_modified for sorting

    wp_send_json([
        'success' => true,
        'message' => tfp_chat_format_message_row(tfp_chat_get_last_message($ticket_id)),
        'status'  => $new_status,
    ]);
});

/**
 * Poll for messages newer than `after_id`. This is what makes the chat
 * feel real-time without needing a WebSocket server.
 */
add_action('wp_ajax_tfp_chat_get_messages', function () {
    tfp_chat_check_request();

    $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
    $after_id  = isset($_POST['after_id']) ? absint($_POST['after_id']) : 0;
    $user_id   = get_current_user_id();

    if (!$ticket_id || get_post_type($ticket_id) !== 'tfp_ticket') {
        wp_send_json(['success' => false, 'message' => __('Ticket not found.', 'tfp-dashboard')], 404);
    }

    if (!tfp_chat_user_can_access_ticket($ticket_id, $user_id)) {
        wp_send_json(['success' => false, 'message' => __('You cannot access this ticket.', 'tfp-dashboard')], 403);
    }

    $rows = tfp_chat_get_messages($ticket_id, $after_id);

    wp_send_json([
        'success'  => true,
        'messages' => array_map('tfp_chat_format_message_row', $rows),
        'status'   => get_post_meta($ticket_id, '_tfp_status', true),
    ]);
});

/** Search only eligible support recipients for admin-initiated messages. */
add_action('wp_ajax_tfp_admin_chat_search_users', function () {
    tfp_chat_check_request();
    if (!current_user_can('manage_options')) wp_send_json(['success' => false, 'message' => __('Not allowed.', 'tfp-dashboard')], 403);
    $term = isset($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';
    if (strlen($term) < 2) wp_send_json(['success' => true, 'users' => []]);
    $users = get_users(['search' => '*' . $term . '*', 'search_columns' => ['user_login', 'user_email', 'display_name'], 'role__in' => ['subscriber', 'student', 'facilitator', 'group_leader'], 'number' => 15, 'orderby' => 'display_name', 'order' => 'ASC']);
    $results = [];
    foreach ($users as $user) {
        $roles = (array) $user->roles;
        $results[] = ['id' => (int) $user->ID, 'name' => $user->display_name, 'email' => $user->user_email, 'role' => array_intersect(['facilitator', 'group_leader'], $roles) ? __('Facilitator', 'tfp-dashboard') : __('Disciple', 'tfp-dashboard'), 'avatar' => get_avatar_url($user->ID, ['size' => 64])];
    }
    wp_send_json(['success' => true, 'users' => $results]);
});

/** Create a targeted admin-to-user conversation in the shared support system. */
add_action('wp_ajax_tfp_admin_chat_create_ticket', function () {
    tfp_chat_check_request();
    if (!current_user_can('manage_options')) wp_send_json(['success' => false, 'message' => __('Not allowed.', 'tfp-dashboard')], 403);
    $recipient_id = isset($_POST['recipient_id']) ? absint($_POST['recipient_id']) : 0;
    $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '';
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash($_POST['category'])) : '';
    $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $recipient = $recipient_id ? get_userdata($recipient_id) : false;
    $roles = $recipient ? (array) $recipient->roles : [];
    $eligible = $recipient && (bool) array_intersect(['subscriber', 'student', 'facilitator', 'group_leader'], $roles);
    $allowed_categories = array_merge(array_keys(tfp_dashboard_ticket_categories()), ['bug', 'onboarding', 'facilitator']);
    if (!$eligible || !$subject || !$message || !in_array($category, $allowed_categories, true)) wp_send_json(['success' => false, 'message' => __('Choose a student or facilitator and complete all message fields.', 'tfp-dashboard')], 400);
    $ticket_id = wp_insert_post(['post_type' => 'tfp_ticket', 'post_title' => $subject, 'post_status' => 'publish'], true);
    if (is_wp_error($ticket_id)) wp_send_json(['success' => false, 'message' => __('Could not create the conversation.', 'tfp-dashboard')], 500);
    update_post_meta($ticket_id, '_tfp_student_id', $recipient_id);
    update_post_meta($ticket_id, '_tfp_category', $category);
    update_post_meta($ticket_id, '_tfp_status', 'pending');
    update_post_meta($ticket_id, '_tfp_assigned_admin', get_current_user_id());
    tfp_chat_insert_message($ticket_id, get_current_user_id(), $message);
    wp_update_post(['ID' => $ticket_id]);
    wp_send_json(['success' => true, 'ticket_id' => (int) $ticket_id, 'message' => __('Message sent.', 'tfp-dashboard')]);
});

/** Admin-only dynamic inbox refresh; uses the same ticket posts and message table as user dashboards. */
add_action('wp_ajax_tfp_admin_chat_get_inbox', function () {
    tfp_chat_check_request();
    if (!current_user_can('manage_options')) wp_send_json(['success' => false, 'message' => __('Not allowed.', 'tfp-dashboard')], 403);
    $tickets = tfp_dashboard_get_visible_tickets(get_current_user_id());
    $categories = tfp_dashboard_ticket_categories();
    $statuses = ['open' => 0, 'pending' => 0, 'resolved' => 0];
    $data = [];
    foreach ($tickets as $ticket) {
        $owner_id = (int) get_post_meta($ticket->ID, '_tfp_student_id', true);
        $owner = get_userdata($owner_id);
        $roles = $owner ? (array) $owner->roles : [];
        $role = array_intersect(['facilitator', 'group_leader'], $roles) ? __('Facilitator', 'tfp-dashboard') : __('Disciple', 'tfp-dashboard');
        $category = get_post_meta($ticket->ID, '_tfp_category', true) ?: 'access';
        $status = get_post_meta($ticket->ID, '_tfp_status', true) ?: 'open';
        if ($status === 'in_progress') $statuses['open']++;
        elseif (isset($statuses[$status])) $statuses[$status]++;
        $last = tfp_chat_get_last_message($ticket->ID);
        $cohort = get_user_meta($owner_id, 'tfp_cohort_choice', true);
        $assignee_id = absint(get_post_meta($ticket->ID, '_tfp_assigned_admin', true));
        $assignee = $assignee_id ? get_userdata($assignee_id) : null;
        $data[] = [
            'id' => (int) $ticket->ID,
            'title' => $ticket->post_title,
            'name' => $owner ? $owner->display_name : $ticket->post_title,
            'avatar' => get_avatar_url($owner_id, ['size' => 84]),
            'role' => $role,
            'cohort' => $cohort ? get_the_title(absint($cohort)) : '',
            'category' => $category,
            'category_label' => $categories[$category] ?? ucfirst($category),
            'status' => $status,
            'assignee_id' => $assignee_id,
            'assignee' => $assignee ? $assignee->display_name : __('Unassigned', 'tfp-dashboard'),
            'preview' => $last ? wp_trim_words(wp_strip_all_tags($last->message), 9) : $ticket->post_title,
            'time' => $last ? sprintf(__('%s ago', 'tfp-dashboard'), human_time_diff(strtotime($last->created_at), current_time('timestamp'))) : sprintf(__('%s ago', 'tfp-dashboard'), human_time_diff(get_post_timestamp($ticket), current_time('timestamp'))),
            'search' => strtolower(($owner ? $owner->display_name : $ticket->post_title) . ' ' . ($cohort ? get_the_title(absint($cohort)) : '') . ' ' . $ticket->post_title . ' ' . ($last ? wp_strip_all_tags($last->message) : '')),
        ];
    }
    wp_send_json(['success' => true, 'tickets' => $data, 'counts' => $statuses]);
});

/** Admin-only assignment, categorization and status updates for the shared inbox. */
add_action('wp_ajax_tfp_admin_chat_update_ticket', function () {
    tfp_chat_check_request();
    if (!current_user_can('manage_options')) wp_send_json(['success' => false, 'message' => __('Not allowed.', 'tfp-dashboard')], 403);
    $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
    if (!$ticket_id || get_post_type($ticket_id) !== 'tfp_ticket') wp_send_json(['success' => false, 'message' => __('Ticket not found.', 'tfp-dashboard')], 404);
    $categories = array_merge(array_keys(tfp_dashboard_ticket_categories()), ['bug', 'onboarding', 'facilitator']);
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash($_POST['category'])) : '';
    $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
    $assigned = isset($_POST['assigned_admin']) ? absint($_POST['assigned_admin']) : 0;
    if (!in_array($category, $categories, true) || !array_key_exists($status, tfp_dashboard_ticket_statuses())) wp_send_json(['success' => false, 'message' => __('Invalid category or status.', 'tfp-dashboard')], 400);
    if ($assigned && !user_can($assigned, 'manage_options')) wp_send_json(['success' => false, 'message' => __('Choose an administrator for assignment.', 'tfp-dashboard')], 400);
    update_post_meta($ticket_id, '_tfp_category', $category);
    update_post_meta($ticket_id, '_tfp_status', $status);
    update_post_meta($ticket_id, '_tfp_assigned_admin', $assigned);
    wp_update_post(['ID' => $ticket_id]);
    wp_send_json(['success' => true]);
});

/** Mark a ticket resolved (the owner or an administrator may close it). */
add_action('wp_ajax_tfp_chat_mark_resolved', function () {
    tfp_chat_check_request();
    $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
    $user_id = get_current_user_id();
    if (!$ticket_id || get_post_type($ticket_id) !== 'tfp_ticket') wp_send_json(['success' => false, 'message' => __('Ticket not found.', 'tfp-dashboard')], 404);
    if (!tfp_dashboard_user_is_staff($user_id)) wp_send_json(['success' => false, 'message' => __('Only support staff can resolve tickets.', 'tfp-dashboard')], 403);
    if (!tfp_chat_user_can_access_ticket($ticket_id, $user_id)) wp_send_json(['success' => false, 'message' => __('You cannot access this ticket.', 'tfp-dashboard')], 403);
    update_post_meta($ticket_id, '_tfp_status', 'resolved');
    wp_update_post(['ID' => $ticket_id]);
    wp_send_json(['success' => true]);
});


/** Allow a ticket owner to close their own support request without resolving it. */
add_action('wp_ajax_tfp_chat_close_ticket', function () {
    tfp_chat_check_request();
    $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
    $user_id = get_current_user_id();
    if (!$ticket_id || get_post_type($ticket_id) !== 'tfp_ticket') wp_send_json(['success'=>false,'message'=>__('Ticket not found.', 'tfp-dashboard')],404);
    if (!tfp_chat_user_can_access_ticket($ticket_id,$user_id)) wp_send_json(['success'=>false,'message'=>__('You cannot access this ticket.', 'tfp-dashboard')],403);
    if (tfp_dashboard_user_is_staff($user_id)) wp_send_json(['success'=>false,'message'=>__('Staff should use the resolve action.', 'tfp-dashboard')],403);
    update_post_meta($ticket_id,'_tfp_status','closed');
    wp_update_post(['ID'=>$ticket_id]);
    wp_send_json(['success'=>true,'status'=>'closed']);
});
