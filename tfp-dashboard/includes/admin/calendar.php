<?php
/**
 * TFP Admin Dashboard — Calendar page.
 * Global off days, cohort meetings, and scheduling rules.
 *
 * Route: /admin-calendar/  (Month View · Off Days · Schedule Overview)
 */
if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Routing
 * ------------------------------------------------------------------------- */

/** Canonical URL for the admin Calendar page. */
function tfp_admin_calendar_url($args = []) {
    $url = home_url('/admin-calendar/');
    return $args ? add_query_arg($args, $url) : $url;
}

add_filter('pre_handle_404', function ($preempt, $query) {
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (basename($path) === 'admin-calendar') {
        if ($query) {
            $query->is_404 = false;
            $query->is_page = true;
        }
        status_header(200);
        return true;
    }
    return $preempt;
}, 12, 2);

add_action('template_redirect', function () {
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (basename($path) !== 'admin-calendar') {
        return;
    }
    status_header(200);
    nocache_headers();
    $template = TFP_DASH_PATH . 'templates/template-admin-calendar.php';
    if (is_readable($template)) {
        include $template;
        exit;
    }
}, 1);

/* -------------------------------------------------------------------------
 * One-off meeting storage (admin-added meetings on top of cohort recurrence)
 * ------------------------------------------------------------------------- */

add_action('init', function () {
    register_post_type('tfp_calendar_meeting', [
        'labels' => [
            'name' => __('Calendar Meetings', 'tfp-dashboard'),
            'singular_name' => __('Calendar Meeting', 'tfp-dashboard'),
            'add_new_item' => __('Add Meeting', 'tfp-dashboard'),
            'edit_item' => __('Edit Meeting', 'tfp-dashboard'),
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => false,
        'supports' => ['title'],
        'capability_type' => 'post',
        'map_meta_cap' => true,
    ]);
});

/* -------------------------------------------------------------------------
 * Data helpers
 * ------------------------------------------------------------------------- */

/** Parse "Tuesdays at 6:00 PM" style schedule text (shared with student calendar). */
function tfp_admin_calendar_parse_schedule($schedule) {
    if (function_exists('tfp_calendar_parse_schedule')) {
        return tfp_calendar_parse_schedule($schedule);
    }
    $schedule = trim((string) $schedule);
    $weekdays = [
        'sunday' => 0, 'sun' => 0,
        'monday' => 1, 'mon' => 1,
        'tuesday' => 2, 'tue' => 2, 'tues' => 2,
        'wednesday' => 3, 'wed' => 3,
        'thursday' => 4, 'thu' => 4, 'thur' => 4, 'thurs' => 4,
        'friday' => 5, 'fri' => 5,
        'saturday' => 6, 'sat' => 6,
    ];
    $weekday = null;
    foreach ($weekdays as $name => $num) {
        if (preg_match('/\b' . preg_quote($name, '/') . '\b/i', $schedule)) {
            $weekday = $num;
            break;
        }
    }
    $time = '00:00';
    if (preg_match('/(\d{1,2})(?::(\d{2}))?\s*(am|pm)/i', $schedule, $m)) {
        $hour = (int) $m[1];
        $minute = isset($m[2]) ? (int) $m[2] : 0;
        $ampm = strtolower($m[3]);
        if ($ampm === 'pm' && $hour < 12) {
            $hour += 12;
        }
        if ($ampm === 'am' && $hour === 12) {
            $hour = 0;
        }
        $time = sprintf('%02d:%02d', $hour, $minute);
    }
    return ['weekday' => $weekday, 'time' => $time];
}

/** All active cohorts with the fields the calendar needs. */
function tfp_admin_calendar_cohorts() {
    $cohorts = [];
    foreach (get_posts(['post_type' => 'tfp_cohort', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $post) {
        $start_raw = (string) get_post_meta($post->ID, '_start_date', true);
        $start_ts = $start_raw ? strtotime($start_raw) : 0;
        $course_id = (int) get_post_meta($post->ID, '_related_course', true);
        $fac_user = function_exists('tfp_cohort_get_facilitator_user_id') ? (int) tfp_cohort_get_facilitator_user_id($post->ID) : 0;
        $tag = '';
        if ($course_id && taxonomy_exists('ld_course_category')) {
            $terms = wp_get_post_terms($course_id, 'ld_course_category', ['number' => 1]);
            if (!is_wp_error($terms) && !empty($terms)) {
                $tag = $terms[0]->name;
            }
        }
        $cohorts[] = [
            'id' => $post->ID,
            'name' => html_entity_decode(get_the_title($post->ID), ENT_QUOTES, 'UTF-8'),
            'start_date' => $start_raw,
            'start_label' => $start_ts ? date_i18n(get_option('date_format'), $start_ts) : '',
            'schedule' => (string) get_post_meta($post->ID, '_schedule_text', true),
            'facilitator' => (string) get_post_meta($post->ID, '_facilitator', true),
            'facilitator_user_id' => $fac_user,
            'facilitator_avatar' => $fac_user ? (string) get_avatar_url($fac_user, ['size' => 64]) : '',
            'tag' => $tag,
            'cohort_url' => function_exists('tfp_admin_cohort_detail_url') ? (string) tfp_admin_cohort_detail_url($post->ID) : '',
            'meeting_url' => (string) get_post_meta($post->ID, '_meeting_url', true),
        ];
    }
    return $cohorts;
}

/** Global off days keyed by Y-m-d (reuses the student calendar helper when loaded). */
function tfp_admin_calendar_off_days($from, $to) {
    if (function_exists('tfp_calendar_off_days')) {
        return tfp_calendar_off_days($from, $to);
    }
    $posts = get_posts([
        'post_type' => 'tfp_off_day',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'meta_query' => [
            'relation' => 'AND',
            [
                'key' => '_date',
                'value' => [$from, $to],
                'compare' => 'BETWEEN',
                'type' => 'DATE',
            ],
            [
                'relation' => 'OR',
                ['key' => '_cohort_id', 'compare' => 'NOT EXISTS'],
                ['key' => '_cohort_id', 'value' => '0'],
            ],
        ],
        'orderby' => 'meta_value',
        'order' => 'ASC',
        'meta_key' => '_date',
    ]);
    $out = [];
    foreach ($posts as $p) {
        $date = get_post_meta($p->ID, '_date', true);
        if ($date) {
            $out[$date] = ['id' => $p->ID, 'name' => get_the_title($p->ID), 'date' => $date];
        }
    }
    return $out;
}

/** Upcoming global off days for the sidebar. */
function tfp_admin_calendar_upcoming_off_days($limit = 3) {
    $posts = get_posts([
        'post_type' => 'tfp_off_day',
        'post_status' => 'publish',
        'posts_per_page' => $limit,
        'meta_key' => '_date',
        'orderby' => 'meta_value',
        'order' => 'ASC',
        'meta_query' => [
            'relation' => 'AND',
            ['key' => '_date', 'value' => current_time('Y-m-d'), 'compare' => '>=', 'type' => 'DATE'],
            [
                'relation' => 'OR',
                ['key' => '_cohort_id', 'compare' => 'NOT EXISTS'],
                ['key' => '_cohort_id', 'value' => '0'],
            ],
        ],
    ]);
    $out = [];
    foreach ($posts as $p) {
        $date = (string) get_post_meta($p->ID, '_date', true);
        if ($date) {
            $out[] = ['id' => $p->ID, 'name' => get_the_title($p->ID), 'date' => $date];
        }
    }
    return $out;
}

/** Full global off-day list (Off Days tab). */
function tfp_admin_calendar_all_off_days() {
    $posts = get_posts([
        'post_type' => 'tfp_off_day',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'meta_key' => '_date',
        'orderby' => 'meta_value',
        'order' => 'ASC',
        'meta_query' => [
            'relation' => 'OR',
            ['key' => '_cohort_id', 'compare' => 'NOT EXISTS'],
            ['key' => '_cohort_id', 'value' => '0'],
        ],
    ]);
    $out = [];
    foreach ($posts as $p) {
        $date = (string) get_post_meta($p->ID, '_date', true);
        if ($date) {
            $out[] = ['id' => $p->ID, 'name' => get_the_title($p->ID), 'date' => $date];
        }
    }
    return $out;
}

/** Normalize one meeting row (shared shape for recurring + one-off entries). */
function tfp_admin_calendar_meeting_row($args) {
    $time = isset($args['time']) ? (string) $args['time'] : '00:00';
    $date = isset($args['date']) ? (string) $args['date'] : '';
    $tz_label = strtoupper(trim((string) ($args['tz_label'] ?? '')));
    if ($tz_label === '' && $date) {
        $tz_label = date_i18n('T', strtotime($date . ' ' . $time));
        // Clean up verbose offsets like "GMT+0000" into a short label.
        if (preg_match('/^GMT([+-])(\d{2})(\d{2})$/', $tz_label, $m)) {
            $tz_label = ($m[1] . $m[2] . $m[3]) === '+0000' ? 'UTC' : 'GMT' . $m[1] . (int) $m[2] . ':' . $m[3];
        }
    }
    return [
        'id' => (string) ($args['id'] ?? ''),
        'type' => (string) ($args['type'] ?? 'recurring'),
        'cohort_id' => (int) ($args['cohort_id'] ?? 0),
        'cohort' => (string) ($args['cohort'] ?? ''),
        'title' => (string) ($args['title'] ?? ($args['cohort'] ?? '')),
        'date' => $date,
        'time' => $time,
        'start_label' => $date ? date_i18n(get_option('time_format'), strtotime($date . ' ' . $time)) : $time,
        'tz_label' => $tz_label,
        'schedule' => (string) ($args['schedule'] ?? ''),
        'facilitator' => (string) ($args['facilitator'] ?? ''),
        'facilitator_avatar' => (string) ($args['facilitator_avatar'] ?? ''),
        'tag' => (string) ($args['tag'] ?? ''),
        'cohort_url' => (string) ($args['cohort_url'] ?? ''),
        'meeting_url' => (string) ($args['meeting_url'] ?? ''),
    ];
}

/** Weekly cohort meetings inside [$first, $last] (Y-m-d strings). */
function tfp_admin_calendar_recurring_for_cohort($cohort, $first, $last) {
    $schedule = tfp_admin_calendar_parse_schedule($cohort['schedule']);
    if ($schedule['weekday'] === null || empty($cohort['start_date'])) {
        return [];
    }
    $first_dt = DateTimeImmutable::createFromFormat('!Y-m-d', $first, wp_timezone());
    $last_dt = DateTimeImmutable::createFromFormat('!Y-m-d', $last, wp_timezone());
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $cohort['start_date'], wp_timezone());
    if (!$first_dt || !$last_dt || !$start) {
        return [];
    }
    $cursor = $start;
    $guard = 0;
    while ((int) $cursor->format('w') !== (int) $schedule['weekday'] && $guard < 7) {
        $cursor = $cursor->modify('+1 day');
        $guard++;
    }
    if ($cursor < $first_dt) {
        $diff = (int) floor(($first_dt->getTimestamp() - $cursor->getTimestamp()) / WEEK_IN_SECONDS);
        if ($diff > 0) {
            $cursor = $cursor->modify('+' . $diff . ' weeks');
        }
        while ($cursor < $first_dt) {
            $cursor = $cursor->modify('+1 week');
        }
    }
    $rows = [];
    while ($cursor <= $last_dt) {
        $date = $cursor->format('Y-m-d');
        $rows[] = tfp_admin_calendar_meeting_row([
            'id' => 'r-' . $cohort['id'] . '-' . $date,
            'type' => 'recurring',
            'cohort_id' => $cohort['id'],
            'cohort' => $cohort['name'],
            'title' => $cohort['name'],
            'date' => $date,
            'time' => $schedule['time'],
            'schedule' => $cohort['schedule'],
            'facilitator' => $cohort['facilitator'],
            'facilitator_avatar' => $cohort['facilitator_avatar'] ?? '',
            'tag' => $cohort['tag'] ?? '',
            'cohort_url' => $cohort['cohort_url'] ?? '',
            'meeting_url' => $cohort['meeting_url'],
        ]);
        $cursor = $cursor->modify('+1 week');
    }
    return $rows;
}

/** One-off meetings added by the admin, keyed by Y-m-d for a range. */
function tfp_admin_calendar_one_off_meetings($from, $to) {
    $posts = get_posts([
        'post_type' => 'tfp_calendar_meeting',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'meta_query' => [
            'key' => '_date',
            'value' => [$from, $to],
            'compare' => 'BETWEEN',
            'type' => 'DATE',
        ],
        'orderby' => 'meta_value',
        'order' => 'ASC',
        'meta_key' => '_date',
    ]);
    $rows = [];
    $cohort_map = [];
    foreach (tfp_admin_calendar_cohorts() as $c) {
        $cohort_map[$c['id']] = $c;
    }
    foreach ($posts as $p) {
        $date = (string) get_post_meta($p->ID, '_date', true);
        if (!$date) {
            continue;
        }
        $cohort_id = (int) get_post_meta($p->ID, '_cohort_id', true);
        $extra = $cohort_map[$cohort_id] ?? null;
        $rows[] = tfp_admin_calendar_meeting_row([
            'id' => 'm-' . $p->ID,
            'type' => 'one_off',
            'post_id' => $p->ID,
            'cohort_id' => $cohort_id,
            'cohort' => $extra['name'] ?? '',
            'title' => html_entity_decode(get_the_title($p->ID), ENT_QUOTES, 'UTF-8'),
            'date' => $date,
            'time' => (string) (get_post_meta($p->ID, '_time', true) ?: '18:00'),
            'tz_label' => strtoupper((string) get_post_meta($p->ID, '_timezone', true)),
            'facilitator' => (string) (get_post_meta($p->ID, '_facilitator', true) ?: ($extra['facilitator'] ?? '')),
            'facilitator_avatar' => $extra['facilitator_avatar'] ?? '',
            'tag' => $extra['tag'] ?? '',
            'cohort_url' => $extra['cohort_url'] ?? '',
            'meeting_url' => (string) get_post_meta($p->ID, '_meeting_url', true),
        ]);
    }
    return $rows;
}

/** All meetings (recurring + one-off) for a month, keyed by Y-m-d. */
function tfp_admin_calendar_month_meetings($ym) {
    $first_dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ym . '-01', wp_timezone());
    if (!$first_dt) {
        return [];
    }
    $last_dt = $first_dt->modify('last day of this month');
    $first = $first_dt->format('Y-m-d');
    $last = $last_dt->format('Y-m-d');

    $map = [];
    foreach (tfp_admin_calendar_cohorts() as $cohort) {
        foreach (tfp_admin_calendar_recurring_for_cohort($cohort, $first, $last) as $row) {
            $map[$row['date']][] = $row;
        }
    }
    foreach (tfp_admin_calendar_one_off_meetings($first, $last) as $row) {
        $map[$row['date']][] = $row;
    }
    foreach ($map as &$rows) {
        usort($rows, function ($a, $b) {
            return [$a['time'], $a['title']] <=> [$b['time'], $b['title']];
        });
    }
    unset($rows);
    ksort($map);
    return $map;
}

/** Next upcoming meetings across every cohort (sidebar). */
function tfp_admin_calendar_next_meetings($limit = 3) {
    $today = new DateTimeImmutable('today', wp_timezone());
    $out = [];
    for ($i = 0; $i < 4 && count($out) < $limit; $i++) {
        $ym = $today->modify('+' . $i . ' month')->format('Y-m');
        foreach (tfp_admin_calendar_month_meetings($ym) as $date => $rows) {
            foreach ($rows as $row) {
                if ($date >= $today->format('Y-m-d')) {
                    $out[] = $row;
                    if (count($out) >= $limit * 2) {
                        break 2;
                    }
                }
            }
        }
    }
    usort($out, function ($a, $b) {
        return [$a['date'], $a['time']] <=> [$b['date'], $b['time']];
    });
    return array_slice($out, 0, $limit);
}

/** Day detail payload shared by PHP render and AJAX. */
function tfp_admin_calendar_day_payload($date) {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
    if (!$dt) {
        return null;
    }
    $ym = $dt->format('Y-m');
    $meetings = tfp_admin_calendar_month_meetings($ym)[$date] ?? [];
    $off = tfp_admin_calendar_off_days($date, $date)[$date] ?? null;
    return [
        'date' => $date,
        'date_label' => date_i18n('l, F j, Y', $dt->getTimestamp()),
        'off_day' => $off,
        'meetings' => $meetings,
    ];
}

/** Scheduling rules per cohort for the Schedule Overview tab. */
function tfp_admin_calendar_overview_rows() {
    $ym = current_time('Y-m');
    $first = $ym . '-01';
    $last = date('Y-m-t', strtotime($first));
    $today = current_time('Y-m-d');
    $month_map = tfp_admin_calendar_month_meetings($ym);
    $rows = [];
    foreach (tfp_admin_calendar_cohorts() as $cohort) {
        $occurrences = tfp_admin_calendar_recurring_for_cohort($cohort, $first, $last);
        $next = '';
        foreach ($occurrences as $row) {
            if ($row['date'] >= $today && ($next === '' || $row['date'] < $next)) {
                $next = $row['date'];
            }
        }
        if ($next === '') {
            foreach ($month_map as $date => $day_rows) {
                foreach ($day_rows as $row) {
                    if ($row['type'] === 'one_off' && (int) $row['cohort_id'] === (int) $cohort['id'] && $date >= $today && ($next === '' || $date < $next)) {
                        $next = $date;
                    }
                }
            }
        }
        $rows[] = [
            'cohort' => $cohort,
            'occurrences' => count($occurrences),
            'next' => $next,
        ];
    }
    return $rows;
}

/* -------------------------------------------------------------------------
 * AJAX
 * ------------------------------------------------------------------------- */

function tfp_admin_calendar_ajax_guard() {
    if (!check_ajax_referer('tfp_admin_calendar_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => __('Your session has expired. Please refresh the page.', 'tfp-dashboard')], 403);
    }
    if (!is_user_logged_in() || !current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to manage the calendar.', 'tfp-dashboard')], 403);
    }
}

function tfp_admin_calendar_valid_date($date) {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date, wp_timezone());
    return $dt && $dt->format('Y-m-d') === (string) $date;
}

add_action('wp_ajax_tfp_admin_calendar_day', function () {
    tfp_admin_calendar_ajax_guard();
    $date = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    if (!tfp_admin_calendar_valid_date($date)) {
        wp_send_json_error(['message' => __('Invalid date.', 'tfp-dashboard')], 400);
    }
    wp_send_json_success(tfp_admin_calendar_day_payload($date));
});

add_action('wp_ajax_tfp_admin_calendar_add_off_day', function () {
    tfp_admin_calendar_ajax_guard();
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $date = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    if ($name === '' || !tfp_admin_calendar_valid_date($date)) {
        wp_send_json_error(['message' => __('Please provide an off day name and a valid date.', 'tfp-dashboard')], 400);
    }
    $post_id = wp_insert_post([
        'post_type' => 'tfp_off_day',
        'post_status' => 'publish',
        'post_title' => $name,
    ], true);
    if (is_wp_error($post_id)) {
        wp_send_json_error(['message' => __('The off day could not be saved. Please try again.', 'tfp-dashboard')], 500);
    }
    update_post_meta($post_id, '_date', $date);
    wp_send_json_success(['id' => $post_id, 'name' => $name, 'date' => $date]);
});

add_action('wp_ajax_tfp_admin_calendar_delete_off_day', function () {
    tfp_admin_calendar_ajax_guard();
    $id = absint($_POST['off_day_id'] ?? 0);
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_type !== 'tfp_off_day') {
        wp_send_json_error(['message' => __('Off day not found.', 'tfp-dashboard')], 404);
    }
    $cohort_id = (int) get_post_meta($id, '_cohort_id', true);
    if ($cohort_id > 0) {
        wp_send_json_error(['message' => __('Cohort-specific holidays must be managed from the cohort schedule.', 'tfp-dashboard')], 400);
    }
    wp_delete_post($id, true);
    wp_send_json_success(['id' => $id]);
});

add_action('wp_ajax_tfp_admin_calendar_add_meeting', function () {
    tfp_admin_calendar_ajax_guard();
    $cohort_id = absint($_POST['cohort_id'] ?? 0);
    $date = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    $raw_time = sanitize_text_field(wp_unslash($_POST['time'] ?? ''));
    $ampm = strtoupper(sanitize_text_field(wp_unslash($_POST['ampm'] ?? 'PM')));
    $zone = strtoupper(sanitize_text_field(wp_unslash($_POST['zone'] ?? '')));
    $meeting_url = sanitize_text_field(wp_unslash($_POST['meeting_url'] ?? ''));

    $cohort = function_exists('tfp_cohort_get') ? tfp_cohort_get($cohort_id) : null;
    if (!$cohort) {
        wp_send_json_error(['message' => __('Please select a valid cohort.', 'tfp-dashboard')], 400);
    }
    if (!tfp_admin_calendar_valid_date($date)) {
        wp_send_json_error(['message' => __('Please provide a valid meeting date.', 'tfp-dashboard')], 400);
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $raw_time, $m)) {
        wp_send_json_error(['message' => __('Please provide a valid meeting time (e.g. 7:00).', 'tfp-dashboard')], 400);
    }
    $hour = (int) $m[1];
    $minute = (int) $m[2];
    if ($hour < 1 || $hour > 12 || $minute > 59 || !in_array($ampm, ['AM', 'PM'], true)) {
        wp_send_json_error(['message' => __('Please provide a valid meeting time and AM/PM.', 'tfp-dashboard')], 400);
    }
    if ($ampm === 'PM' && $hour < 12) {
        $hour += 12;
    }
    if ($ampm === 'AM' && $hour === 12) {
        $hour = 0;
    }
    $time = sprintf('%02d:%02d', $hour, $minute);
    if ($zone !== '' && !preg_match('/^[A-Z]{2,5}$/', $zone)) {
        wp_send_json_error(['message' => __('Please provide a valid time zone.', 'tfp-dashboard')], 400);
    }

    $post_id = wp_insert_post([
        'post_type' => 'tfp_calendar_meeting',
        'post_status' => 'publish',
        'post_title' => $cohort['name'],
    ], true);
    if (is_wp_error($post_id)) {
        wp_send_json_error(['message' => __('The meeting could not be saved. Please try again.', 'tfp-dashboard')], 500);
    }
    update_post_meta($post_id, '_date', $date);
    update_post_meta($post_id, '_time', $time);
    update_post_meta($post_id, '_timezone', $zone);
    update_post_meta($post_id, '_cohort_id', $cohort_id);
    update_post_meta($post_id, '_facilitator', $cohort['facilitator']);
    if ($meeting_url !== '') {
        update_post_meta($post_id, '_meeting_url', $meeting_url);
    }
    wp_send_json_success(['id' => $post_id, 'title' => $cohort['name'], 'date' => $date, 'time' => $time]);
});

add_action('wp_ajax_tfp_admin_calendar_delete_meeting', function () {
    tfp_admin_calendar_ajax_guard();
    $id = absint($_POST['meeting_id'] ?? 0);
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_type !== 'tfp_calendar_meeting') {
        wp_send_json_error(['message' => __('Meeting not found.', 'tfp-dashboard')], 404);
    }
    wp_delete_post($id, true);
    wp_send_json_success(['id' => $id]);
});

/* -------------------------------------------------------------------------
 * Render
 * ------------------------------------------------------------------------- */

/** Sidebar "Select a day" panel content (empty state or day detail popup). */
function tfp_admin_calendar_render_day_panel($payload) {
    if (!$payload) {
        ?>
        <div class="tfp-caladmin-side-head">
            <h3><?php esc_html_e('Select a day', 'tfp-dashboard'); ?></h3>
            <button type="button" class="tfp-caladmin-day-card__close" data-close-sidebar aria-label="<?php esc_attr_e('Close panel', 'tfp-dashboard'); ?>">×</button>
        </div>
        <p class="tfp-caladmin-side-desc"><?php esc_html_e('Click any date to see details', 'tfp-dashboard'); ?></p>
        <div class="tfp-caladmin-day-empty">
            <div class="tfp-caladmin-day-empty__icon" aria-hidden="true">
                <img src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Group-297777-5.png'); ?>" alt="">
            </div>
            <p><?php esc_html_e('Click a date on the calendar to see meetings and details.', 'tfp-dashboard'); ?></p>
        </div>
        <?php
        return;
    }
    $meeting_count = count($payload['meetings']);
    ?>
    <div class="tfp-caladmin-day-card">
        <div class="tfp-caladmin-day-card__head">
            <h4 class="tfp-caladmin-day-card__date"><?php echo esc_html($payload['date_label']); ?></h4>
            <button type="button" class="tfp-caladmin-day-card__close" data-close-day aria-label="<?php esc_attr_e('Close day details', 'tfp-dashboard'); ?>">×</button>
        </div>
        <p class="tfp-caladmin-day-card__count"><?php echo $meeting_count > 0 ? esc_html(sprintf(_n('%d meeting', '%d meetings', $meeting_count, 'tfp-dashboard'), $meeting_count)) : esc_html__('No events', 'tfp-dashboard'); ?></p>
        <?php if (!empty($payload['off_day'])) : ?>
            <div class="tfp-caladmin-day-card__offday">
                <span class="tfp-caladmin-pill tfp-caladmin-pill--off"><?php echo esc_html($payload['off_day']['name']); ?></span>
                <small><?php esc_html_e('Global off day', 'tfp-dashboard'); ?></small>
            </div>
        <?php endif; ?>
        <?php if (!empty($payload['meetings'])) : ?>
            <div class="tfp-caladmin-meeting-list">
                <?php foreach ($payload['meetings'] as $meeting) : ?>
                    <article class="tfp-caladmin-meeting-card">
                        <h5 class="tfp-caladmin-meeting-card__title"><?php echo esc_html($meeting['title']); ?></h5>
                        <div class="tfp-caladmin-meeting-card__meta">
                            <?php if (!empty($meeting['facilitator_avatar'])) : ?>
                                <img class="tfp-caladmin-meeting-card__avatar" src="<?php echo esc_url($meeting['facilitator_avatar']); ?>" alt="">
                            <?php else : ?>
                                <span class="tfp-caladmin-meeting-card__avatar tfp-caladmin-meeting-card__avatar--initials" aria-hidden="true"><?php echo esc_html(function_exists('mb_substr') ? mb_substr((string) ($meeting['facilitator'] ?: ($meeting['title'] ?? '')), 0, 1) : substr((string) ($meeting['facilitator'] ?: ($meeting['title'] ?? '')), 0, 1)); ?></span>
                            <?php endif; ?>
                            <span class="tfp-caladmin-meeting-card__facil"><?php echo esc_html($meeting['facilitator'] ?: __('Facilitator TBA', 'tfp-dashboard')); ?></span>
                            <span class="tfp-caladmin-meeting-card__time"><?php echo esc_html(trim($meeting['start_label'] . ' ' . ($meeting['tz_label'] ?? ''))); ?></span>
                        </div>
                        <?php if (!empty($meeting['tag'])) : ?>
                            <span class="tfp-caladmin-meeting-card__tag"><?php echo esc_html($meeting['tag']); ?></span>
                        <?php endif; ?>
                        <div class="tfp-caladmin-meeting-card__actions">
                            <?php if (!empty($meeting['cohort_url'])) : ?>
                                <a class="tfp-caladmin-meeting-card__cta" href="<?php echo esc_url($meeting['cohort_url']); ?>">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <?php esc_html_e('View Cohort', 'tfp-dashboard'); ?>
                                </a>
                            <?php endif; ?>
                            <?php if (!empty($meeting['meeting_url'])) : ?>
                                <a class="tfp-caladmin-link-btn" href="<?php echo esc_url($meeting['meeting_url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Join meeting', 'tfp-dashboard'); ?></a>
                            <?php endif; ?>
                            <?php if (($meeting['type'] ?? '') === 'one_off') : ?>
                                <button type="button" class="tfp-caladmin-link-btn is-danger" data-delete-meeting="<?php echo esc_attr(preg_replace('/^m-/', '', $meeting['id'])); ?>"><?php esc_html_e('Delete', 'tfp-dashboard'); ?></button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <div class="tfp-caladmin-none-card">
                <p class="tfp-caladmin-none-card__text"><?php esc_html_e('No meetings scheduled.', 'tfp-dashboard'); ?></p>
                <button type="button" class="tfp-caladmin-btn tfp-caladmin-btn--primary" data-open-meeting-modal data-prefill-date="<?php echo esc_attr($payload['date']); ?>">
                    <img class="tfp-caladmin-btn__icon" src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/white-plus.png'); ?>" alt="" aria-hidden="true"> <?php esc_html_e('Schedule a Meeting', 'tfp-dashboard'); ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/** Full admin Calendar page body (inside the shared admin shell). */
function tfp_admin_calendar_render() {
    if (!is_user_logged_in()) {
        auth_redirect();
    }
    if (!current_user_can('manage_options') && !current_user_can('administrator')) {
        wp_die(
            esc_html__('You do not have permission to access this page.', 'tfp-dashboard'),
            esc_html__('Access denied', 'tfp-dashboard'),
            ['response' => 403]
        );
    }

    $tab = sanitize_key(wp_unslash($_GET['tab'] ?? ''));
    if (!in_array($tab, ['', 'month', 'off-days', 'overview'], true)) {
        $tab = '';
    }
    $ym = sanitize_text_field(wp_unslash($_GET['ym'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
        $ym = current_time('Y-m');
    }
    $selected = sanitize_text_field(wp_unslash($_GET['day'] ?? ''));

    $timestamp = strtotime($ym . '-01');
    $prev_ym = date('Y-m', strtotime('-1 month', $timestamp));
    $next_ym = date('Y-m', strtotime('+1 month', $timestamp));
    $first = date('Y-m-01', $timestamp);
    $last = date('Y-m-t', $timestamp);
    $month_title = date_i18n('F Y', $timestamp);
    $days_in_month = (int) date('t', $timestamp);
    $start_col = (int) date('w', $timestamp);

    $meetings = tfp_admin_calendar_month_meetings($ym);
    $off_days = tfp_admin_calendar_off_days($first, $last);
    $upcoming_off = tfp_admin_calendar_upcoming_off_days(3);
    $next_meetings = tfp_admin_calendar_next_meetings(3);
    $all_off_days = $tab === 'off-days' ? tfp_admin_calendar_all_off_days() : [];
    $overview_rows = $tab === 'overview' ? tfp_admin_calendar_overview_rows() : [];
    $one_off_all = $tab === 'overview' ? tfp_admin_calendar_one_off_meetings('1970-01-01', '2099-12-31') : [];
    $cohorts = tfp_admin_calendar_cohorts();
    $day_payload = (tfp_admin_calendar_valid_date($selected) && ($tab === '' || $tab === 'month')) ? tfp_admin_calendar_day_payload($selected) : null;

    $user = wp_get_current_user();
    $name = $user->display_name ?: __('Administrator', 'tfp-dashboard');
    $avatar = get_avatar_url($user->ID, ['size' => 96]);
    $nav = function_exists('tfp_admin_dashboard_nav_items') ? tfp_admin_dashboard_nav_items() : [];
    foreach ($nav as &$item) {
        $item['active'] = ($item['slug'] ?? '') === 'calendar';
        if (($item['slug'] ?? '') === 'calendar') {
            $item['url'] = tfp_admin_calendar_url();
        }
    }
    unset($item);

    $tab_url = function ($key) use ($ym) {
        $args = array_filter(['tab' => $key === 'month' ? '' : $key, 'ym' => $ym]);
        return tfp_admin_calendar_url($args);
    };
    ?>
    <div class="tfp-admin-app tfp-admin-calendar-app">
        <aside class="tfp-admin-sidebar" id="tfp-admin-sidebar">
            <div class="tfp-admin-sidebar-top"><button class="tfp-admin-sidebar-toggle" type="button" aria-label="<?php esc_attr_e('Toggle navigation', 'tfp-dashboard'); ?>" data-tfp-admin-toggle><svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="14" height="14" rx="2"/><path d="M6 2v14"/></svg></button></div>
            <div class="tfp-admin-brand-row"><a class="tfp-admin-brand" href="<?php echo esc_url(function_exists('tfp_admin_dashboard_page_url') ? tfp_admin_dashboard_page_url() : home_url('/admin-dashboard/')); ?>"><img class="tfp-admin-logo-expanded" src="<?php echo esc_url(TFP_DASH_URL . 'assets/images/logo-expanded.svg'); ?>" alt="<?php echo esc_attr(get_bloginfo('name')); ?>"><img class="tfp-admin-logo-collapsed" src="<?php echo esc_url(TFP_DASH_URL . 'assets/images/logo-collapsed.svg'); ?>" alt=""></a></div>
            <nav class="tfp-admin-nav" aria-label="<?php esc_attr_e('Admin navigation', 'tfp-dashboard'); ?>">
                <?php foreach ($nav as $item) : ?><a class="tfp-admin-nav-link<?php echo !empty($item['active']) ? ' is-active' : ''; ?>" href="<?php echo esc_url($item['url']); ?>"><span class="tfp-admin-nav-icon" aria-hidden="true"><?php echo function_exists('tfp_admin_dashboard_nav_icon') ? tfp_admin_dashboard_nav_icon($item['slug']) : ''; ?></span><span class="tfp-admin-nav-label"><?php echo esc_html($item['label']); ?></span></a><?php endforeach; ?>
            </nav>
            <div class="tfp-admin-sidebar-bottom"><div class="tfp-admin-profile"><img src="<?php echo esc_url($avatar); ?>" alt=""><span><strong><?php echo esc_html($name); ?></strong><small><?php esc_html_e('Administrator', 'tfp-dashboard'); ?></small></span></div><a class="tfp-admin-logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><span class="tfp-admin-logout-icon" aria-hidden="true">×</span><span class="tfp-admin-logout-label"><?php esc_html_e('Logout', 'tfp-dashboard'); ?></span></a></div>
        </aside>

        <div class="tfp-admin-main">
            <div class="tfp-admin-mobilebar"><button type="button" class="tfp-admin-mobilebar-toggle" data-tfp-admin-toggle aria-controls="tfp-admin-sidebar" aria-expanded="false" aria-label="<?php esc_attr_e('Open admin menu', 'tfp-dashboard'); ?>"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true"><rect x="2.25" y="2.25" width="13.5" height="13.5" rx="1.4" stroke="currentColor" stroke-width="1.8"/><path d="M7 2.8V15.2" stroke="currentColor" stroke-width="1.8"/></svg></button><span><?php esc_html_e('Admin Console', 'tfp-dashboard'); ?></span></div>

            <div class="tfp-admin-breadcrumb"><span><?php esc_html_e('Admin', 'tfp-dashboard'); ?></span><b>/</b><strong><?php esc_html_e('Calendar', 'tfp-dashboard'); ?></strong><?php if ($tab === 'off-days') : ?><b>/</b><strong><?php esc_html_e('Off Days', 'tfp-dashboard'); ?></strong><?php elseif ($tab === 'overview') : ?><b>/</b><strong><?php esc_html_e('Schedule Overview', 'tfp-dashboard'); ?></strong><?php endif; ?></div>

            <header class="tfp-admin-page-header tfp-caladmin-header">
                <div>
                    <h1><?php esc_html_e('Calendar', 'tfp-dashboard'); ?></h1>
                    <p><?php esc_html_e('Manage global off days, cohort meetings, and scheduling rules', 'tfp-dashboard'); ?></p>
                </div>
                <div class="tfp-caladmin-header-actions">
                    <button type="button" class="tfp-caladmin-btn" data-open-offday-modal>
                        <img class="tfp-caladmin-btn__icon" src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Black-plus.png'); ?>" alt="" aria-hidden="true"> <?php esc_html_e('Off Day', 'tfp-dashboard'); ?>
                    </button>
                    <button type="button" class="tfp-caladmin-btn tfp-caladmin-btn--primary" data-open-meeting-modal>
                        <img class="tfp-caladmin-btn__icon" src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/white-plus.png'); ?>" alt="" aria-hidden="true"> <?php esc_html_e('Add Meeting', 'tfp-dashboard'); ?>
                    </button>
                </div>
            </header>

            <main class="tfp-caladmin-content">
                <nav class="tfp-caladmin-tabs" aria-label="<?php esc_attr_e('Calendar sections', 'tfp-dashboard'); ?>">
                    <a class="<?php echo ($tab === '' || $tab === 'month') ? 'is-active' : ''; ?>" href="<?php echo esc_url($tab_url('month')); ?>"><?php esc_html_e('Month View', 'tfp-dashboard'); ?></a>
                    <a class="<?php echo $tab === 'off-days' ? 'is-active' : ''; ?>" href="<?php echo esc_url($tab_url('off-days')); ?>"><?php esc_html_e('Off Days', 'tfp-dashboard'); ?></a>
                    <a class="<?php echo $tab === 'overview' ? 'is-active' : ''; ?>" href="<?php echo esc_url($tab_url('overview')); ?>"><?php esc_html_e('Schedule Overview', 'tfp-dashboard'); ?></a>
                </nav>

                <?php if ($tab === 'off-days') : ?>
                    <section class="tfp-caladmin-offlist">
                        <div class="tfp-caladmin-offlist__head">
                            <h2><?php esc_html_e('These dates are skipped globally across all cohort schedules.', 'tfp-dashboard'); ?></h2>
                            <button type="button" class="tfp-caladmin-btn" data-open-offday-modal>
                                <img class="tfp-caladmin-btn__icon" src="<?php echo esc_url('https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Black-plus.png'); ?>" alt="" aria-hidden="true"> <?php esc_html_e('Add Off Day', 'tfp-dashboard'); ?>
                            </button>
                        </div>
                        <?php if ($all_off_days) : ?>
                            <ul class="tfp-caladmin-offlist__rows">
                                <?php foreach ($all_off_days as $off) : ?>
                                    <li class="tfp-caladmin-offcard">
                                        <div class="tfp-caladmin-offcard__main">
                                            <strong><?php echo esc_html($off['name']); ?></strong>
                                            <span><?php esc_html_e('All Cohorts', 'tfp-dashboard'); ?></span>
                                        </div>
                                        <div class="tfp-caladmin-offcard__side">
                                            <span class="tfp-caladmin-offcard__date"><?php echo esc_html(date_i18n('F j, Y', strtotime($off['date']))); ?></span>
                                            <button type="button" class="tfp-caladmin-offcard__remove" data-delete-offday="<?php echo esc_attr($off['id']); ?>">
                                                <?php esc_html_e('Remove', 'tfp-dashboard'); ?>
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                            </button>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else : ?>
                            <div class="tfp-caladmin-offcard tfp-caladmin-offcard--empty"><?php esc_html_e('No global off days yet.', 'tfp-dashboard'); ?></div>
                        <?php endif; ?>
                    </section>

                <?php elseif ($tab === 'overview') : ?>
                    <section class="tfp-caladmin-table-card">
                        <div class="tfp-caladmin-table-card__head">
                            <h2><?php esc_html_e('Cohort Scheduling Rules', 'tfp-dashboard'); ?></h2>
                            <small><?php esc_html_e('Recurring weekly meetings derived from each cohort schedule', 'tfp-dashboard'); ?></small>
                        </div>
                        <div class="tfp-caladmin-table-wrap">
                            <table class="tfp-caladmin-table">
                                <thead><tr><th><?php esc_html_e('Cohort', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Facilitator', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Weekly Schedule', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Start Date', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Next Meeting', 'tfp-dashboard'); ?></th><th><?php esc_html_e('This Month', 'tfp-dashboard'); ?></th></tr></thead>
                                <tbody>
                                <?php if ($overview_rows) : ?>
                                    <?php foreach ($overview_rows as $row) : $cohort = $row['cohort']; ?>
                                        <tr>
                                            <td><strong><?php echo esc_html($cohort['name']); ?></strong></td>
                                            <td><?php echo esc_html($cohort['facilitator'] ?: '—'); ?></td>
                                            <td><?php echo esc_html($cohort['schedule'] ?: '—'); ?></td>
                                            <td><?php echo esc_html($cohort['start_label'] ?: ($cohort['start_date'] ?: '—')); ?></td>
                                            <td><?php echo esc_html($row['next'] ? date_i18n('M j, Y', strtotime($row['next'])) : '—'); ?></td>
                                            <td><?php echo esc_html(sprintf(_n('%d meeting', '%d meetings', $row['occurrences'], 'tfp-dashboard'), $row['occurrences'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <tr><td colspan="6" class="tfp-caladmin-table-empty"><?php esc_html_e('No active cohorts found.', 'tfp-dashboard'); ?></td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="tfp-caladmin-table-card">
                        <div class="tfp-caladmin-table-card__head">
                            <h2><?php esc_html_e('Added Meetings', 'tfp-dashboard'); ?></h2>
                            <small><?php esc_html_e('One-off meetings scheduled with the “Add Meeting” button', 'tfp-dashboard'); ?></small>
                        </div>
                        <div class="tfp-caladmin-table-wrap">
                            <table class="tfp-caladmin-table">
                                <thead><tr><th><?php esc_html_e('Title', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Cohort', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Date', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Time', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th></tr></thead>
                                <tbody>
                                <?php if ($one_off_all) : ?>
                                    <?php foreach ($one_off_all as $meeting) : ?>
                                        <tr>
                                            <td><strong><?php echo esc_html($meeting['title']); ?></strong></td>
                                            <td><?php echo esc_html($meeting['cohort'] ?: '—'); ?></td>
                                            <td><?php echo esc_html(date_i18n('M j, Y', strtotime($meeting['date']))); ?></td>
                                            <td><?php echo esc_html($meeting['start_label']); ?></td>
                                            <td><button type="button" class="tfp-caladmin-link-btn is-danger" data-delete-meeting="<?php echo esc_attr(preg_replace('/^m-/', '', $meeting['id'])); ?>"><?php esc_html_e('Delete', 'tfp-dashboard'); ?></button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <tr><td colspan="5" class="tfp-caladmin-table-empty"><?php esc_html_e('No one-off meetings added yet.', 'tfp-dashboard'); ?></td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                <?php else : ?>
                    <div class="tfp-caladmin-layout">
                        <div class="tfp-caladmin-grid-area">
                            <div class="tfp-caladmin-controls">
                                <a class="tfp-caladmin-nav-btn" href="<?php echo esc_url(tfp_admin_calendar_url(array_filter(['ym' => $prev_ym, 'tab' => $tab]))); ?>"><span aria-hidden="true">←</span> <?php esc_html_e('Previous', 'tfp-dashboard'); ?></a>
                                <h2 class="tfp-caladmin-month-title"><?php echo esc_html($month_title); ?></h2>
                                <a class="tfp-caladmin-nav-btn" href="<?php echo esc_url(tfp_admin_calendar_url(array_filter(['ym' => $next_ym, 'tab' => $tab]))); ?>"><?php esc_html_e('Next', 'tfp-dashboard'); ?> <span aria-hidden="true">→</span></a>
                            </div>
                            <div class="tfp-caladmin-weekdays">
                                <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd) : ?><div class="tfp-caladmin-weekday"><?php echo esc_html($wd); ?></div><?php endforeach; ?>
                            </div>
                            <div class="tfp-caladmin-grid" data-tfp-caladmin-grid>
                                <?php
                                $today = current_time('Y-m-d');
                                $cells = [];
                                $prev_month_ts = strtotime('-1 month', $timestamp);
                                $prev_days = (int) date('t', $prev_month_ts);
                                for ($i = 0; $i < $start_col; $i++) {
                                    $day_num = $prev_days - $start_col + 1 + $i;
                                    $cells[] = ['date' => date('Y-m-', $prev_month_ts) . sprintf('%02d', $day_num), 'day' => $day_num, 'in_month' => false];
                                }
                                for ($day = 1; $day <= $days_in_month; $day++) {
                                    $cells[] = ['date' => sprintf('%s-%02d', $ym, $day), 'day' => $day, 'in_month' => true];
                                }
                                $trailing = 42 - count($cells);
                                for ($i = 1; $i <= $trailing; $i++) {
                                    $cells[] = ['date' => date('Y-m-', strtotime('+1 month', $timestamp)) . sprintf('%02d', $i), 'day' => $i, 'in_month' => false];
                                }
                                foreach ($cells as $cell) :
                                    $day_meetings = $cell['in_month'] ? ($meetings[$cell['date']] ?? []) : [];
                                    $off = $cell['in_month'] ? ($off_days[$cell['date']] ?? null) : null;
                                    $classes = 'tfp-caladmin-day';
                                    if (!$cell['in_month']) {
                                        $classes .= ' is-inactive';
                                    }
                                    if ($cell['date'] === $today) {
                                        $classes .= ' is-today';
                                    }
                                    if ($off) {
                                        $classes .= ' is-offday';
                                    }
                                    if ($selected === $cell['date']) {
                                        $classes .= ' is-selected';
                                    }
                                    ?>
                                    <<?php echo $cell['in_month'] ? 'button type="button"' : 'div'; ?> class="<?php echo esc_attr($classes); ?>"<?php echo $cell['in_month'] ? ' data-caladmin-date="' . esc_attr($cell['date']) . '"' : ''; ?>>
                                        <span class="tfp-caladmin-day-num"><?php echo esc_html($cell['day']); ?></span><?php if ($cell['date'] === $today) : ?><span class="tfp-caladmin-today-dot" aria-hidden="true"></span><?php endif; ?>
                                        <?php if ($off) : ?><span class="tfp-caladmin-pill tfp-caladmin-pill--off" title="<?php echo esc_attr($off['name']); ?>"><?php echo esc_html($off['name']); ?></span><?php endif; ?>
                                        <?php foreach (array_slice($day_meetings, 0, 2) as $meeting) : ?>
                                            <span class="tfp-caladmin-pill tfp-caladmin-pill--meeting" title="<?php echo esc_attr($meeting['title'] . ' · ' . $meeting['start_label']); ?>"><?php echo esc_html($meeting['title']); ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($day_meetings) > 2) : ?><span class="tfp-caladmin-pill tfp-caladmin-pill--meeting">+<?php echo esc_html(count($day_meetings) - 2); ?> <?php esc_html_e('more', 'tfp-dashboard'); ?></span><?php endif; ?>
                                    </<?php echo $cell['in_month'] ? 'button' : 'div'; ?>>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <aside class="tfp-caladmin-sidebar">
                            <section class="tfp-caladmin-side-section" data-caladmin-day-panel>
                                <?php tfp_admin_calendar_render_day_panel($day_payload); ?>
                            </section>
                            <section class="tfp-caladmin-side-section">
                                <h3><?php esc_html_e('Upcoming Off Days', 'tfp-dashboard'); ?></h3>
                                <div class="tfp-caladmin-side-list">
                                    <?php if ($upcoming_off) : ?>
                                        <?php foreach ($upcoming_off as $off) : ?>
                                            <div class="tfp-caladmin-side-row"><span><?php echo esc_html($off['name']); ?></span><b><?php echo esc_html(date_i18n('M j, Y', strtotime($off['date']))); ?></b></div>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <div class="tfp-caladmin-side-row tfp-caladmin-side-row--empty"><?php esc_html_e('No upcoming off days.', 'tfp-dashboard'); ?></div>
                                    <?php endif; ?>
                                </div>
                            </section>
                            <section class="tfp-caladmin-side-section">
                                <h3><?php esc_html_e('Next Meetings', 'tfp-dashboard'); ?></h3>
                                <div class="tfp-caladmin-side-list">
                                    <?php if ($next_meetings) : ?>
                                        <?php foreach ($next_meetings as $meeting) : ?>
                                            <button type="button" class="tfp-caladmin-side-row tfp-caladmin-side-row--meeting" data-caladmin-date="<?php echo esc_attr($meeting['date']); ?>">
                                                <span><?php echo esc_html($meeting['cohort'] ?: $meeting['title']); ?></span>
                                                <b><?php echo esc_html($meeting['date'] . ' · ' . $meeting['start_label']); ?></b>
                                            </button>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <div class="tfp-caladmin-side-row tfp-caladmin-side-row--empty"><?php esc_html_e('No upcoming meetings.', 'tfp-dashboard'); ?></div>
                                    <?php endif; ?>
                                </div>
                            </section>
                        </aside>
                    </div>
                <?php endif; ?>
            </main>
        </div>

        <!-- Off Day modal -->
        <div class="tfp-caladmin-modal" data-offday-modal hidden>
            <div class="tfp-caladmin-modal__backdrop" data-close-modal></div>
            <div class="tfp-caladmin-modal__box" role="dialog" aria-modal="true" aria-labelledby="tfp-caladmin-offday-title">
                <div class="tfp-caladmin-modal__head">
                    <h3 id="tfp-caladmin-offday-title"><?php esc_html_e('Add Off Day', 'tfp-dashboard'); ?></h3>
                    <button type="button" class="tfp-caladmin-modal__close" data-close-modal aria-label="<?php esc_attr_e('Close', 'tfp-dashboard'); ?>">×</button>
                </div>
                <form data-offday-form>
                    <div class="tfp-caladmin-form-grid">
                        <label class="tfp-caladmin-field tfp-caladmin-field--full">
                            <span><?php esc_html_e('Off day name', 'tfp-dashboard'); ?></span>
                            <input type="text" name="name" required placeholder="<?php esc_attr_e('e.g. Juneteenth', 'tfp-dashboard'); ?>">
                        </label>
                        <label class="tfp-caladmin-field">
                            <span><?php esc_html_e('Date', 'tfp-dashboard'); ?></span>
                            <input type="date" name="date" required>
                        </label>
                    </div>
                    <div class="tfp-caladmin-modal__actions">
                        <button type="button" class="tfp-caladmin-btn" data-close-modal><?php esc_html_e('Cancel', 'tfp-dashboard'); ?></button>
                        <button type="submit" class="tfp-caladmin-btn tfp-caladmin-btn--primary"><?php esc_html_e('Save Off Day', 'tfp-dashboard'); ?></button>
                    </div>
                    <div class="tfp-caladmin-form-status" data-form-status aria-live="polite"></div>
                </form>
            </div>
        </div>

        <!-- Add Cohort Meeting modal -->
        <div class="tfp-caladmin-modal" data-meeting-modal hidden>
            <div class="tfp-caladmin-modal__backdrop" data-close-modal></div>
            <div class="tfp-caladmin-modal__box" role="dialog" aria-modal="true" aria-labelledby="tfp-caladmin-meeting-title">
                <div class="tfp-caladmin-modal__head">
                    <h3 id="tfp-caladmin-meeting-title"><?php esc_html_e('Add Cohort Meeting', 'tfp-dashboard'); ?></h3>
                    <button type="button" class="tfp-caladmin-modal__close" data-close-modal aria-label="<?php esc_attr_e('Close', 'tfp-dashboard'); ?>">×</button>
                </div>
                <form data-meeting-form>
                    <div class="tfp-caladmin-form-grid">
                        <label class="tfp-caladmin-field tfp-caladmin-field--full">
                            <span><?php esc_html_e('Cohort', 'tfp-dashboard'); ?></span>
                            <select name="cohort_id" required>
                                <option value=""><?php esc_html_e('[Course Title] — [Semester] — [Day]— [Group Identifier]-(Group Number)', 'tfp-dashboard'); ?></option>
                                <?php foreach ($cohorts as $cohort) : ?>
                                    <option value="<?php echo esc_attr($cohort['id']); ?>"><?php echo esc_html($cohort['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="tfp-caladmin-field tfp-caladmin-field--full">
                            <span><?php esc_html_e('Start Date', 'tfp-dashboard'); ?></span>
                            <input type="date" name="date" required>
                        </label>
                        <div class="tfp-caladmin-field tfp-caladmin-field--full tfp-caladmin-field-row">
                            <label class="tfp-caladmin-field">
                                <span><?php esc_html_e('Meetings Time', 'tfp-dashboard'); ?></span>
                                <span class="tfp-caladmin-input-wrap">
                                    <input type="text" name="time" inputmode="numeric" placeholder="7:00" pattern="^\d{1,2}:\d{2}$" required>
                                    <span class="tfp-caladmin-input-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                                </span>
                            </label>
                            <label class="tfp-caladmin-field tfp-caladmin-field--caret">
                                <span><?php esc_html_e('AM/PM', 'tfp-dashboard'); ?></span>
                                <select name="ampm">
                                    <option value="AM"><?php esc_html_e('AM', 'tfp-dashboard'); ?></option>
                                    <option value="PM"><?php esc_html_e('PM', 'tfp-dashboard'); ?></option>
                                </select>
                            </label>
                            <label class="tfp-caladmin-field tfp-caladmin-field--caret">
                                <span><?php esc_html_e('Zone', 'tfp-dashboard'); ?></span>
                                <select name="zone">
                                    <option value="PST">PST</option>
                                    <option value="MST">MST</option>
                                    <option value="CST">CST</option>
                                    <option value="EST">EST</option>
                                    <option value="GMT">GMT</option>
                                    <option value="UTC">UTC</option>
                                </select>
                            </label>
                        </div>
                        <label class="tfp-caladmin-field tfp-caladmin-field--full">
                            <span><?php esc_html_e('Discord Meeting Room', 'tfp-dashboard'); ?></span>
                            <input type="text" name="meeting_url" placeholder="<?php esc_attr_e('Create the room in Discord first, then paste the name or link here.', 'tfp-dashboard'); ?>">
                        </label>
                    </div>
                    <div class="tfp-caladmin-modal__actions">
                        <button type="button" class="tfp-caladmin-btn" data-close-modal>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/></svg>
                            <?php esc_html_e('Cancel', 'tfp-dashboard'); ?>
                        </button>
                        <button type="submit" class="tfp-caladmin-btn tfp-caladmin-btn--primary">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/></svg>
                            <?php esc_html_e('Save Meetings', 'tfp-dashboard'); ?>
                        </button>
                    </div>
                    <div class="tfp-caladmin-form-status" data-form-status aria-live="polite"></div>
                </form>
            </div>
        </div>
    </div>
    <?php
}
