<?php
/**
 * Cohort admin meta box — schedule, seats, facilitator, course/product link
 * and an optional price override. Pattern mirrors financial-aid/admin.php.
 */

if (!defined('ABSPATH')) exit;

add_action('add_meta_boxes', function () {
    add_meta_box(
        'tfp_cohort_details',
        __('Cohort Details', 'tfp-dashboard'),
        'tfp_cohort_meta_box_html',
        'tfp_cohort',
        'normal',
        'high'
    );
});

function tfp_cohort_meta_box_html($post)
{
    wp_nonce_field('tfp_cohort_save_meta', 'tfp_cohort_meta_nonce');

    $course      = (int) get_post_meta($post->ID, '_related_course', true);
    $product     = (int) get_post_meta($post->ID, '_related_product', true);
    $start_date  = get_post_meta($post->ID, '_start_date', true);
    $schedule    = get_post_meta($post->ID, '_schedule_text', true);
    $facilitator = get_post_meta($post->ID, '_facilitator', true);
    $facilitator_user_ids = get_post_meta($post->ID, '_tfp_facilitator_user_ids', true);
    if (!is_array($facilitator_user_ids)) $facilitator_user_ids = [];
    $legacy_facilitator_id = (int) get_post_meta($post->ID, '_facilitator_user_id', true);
    if ($legacy_facilitator_id) $facilitator_user_ids[] = $legacy_facilitator_id;
    $facilitator_user_ids = array_values(array_unique(array_filter(array_map('absint', $facilitator_user_ids))));
    $seats_total = get_post_meta($post->ID, '_seats_total', true);
    $meeting_url = get_post_meta($post->ID, '_meeting_url', true);
    $price       = get_post_meta($post->ID, '_price', true);

    $courses = get_posts([
        'post_type'      => 'sfwd-courses',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    echo '<table class="form-table" role="presentation"><tbody>';

    // Related LearnDash course.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_course">' . esc_html__('Program (Course)', 'tfp-dashboard') . '</label></th>';
    echo '<td><select name="tfp_cohort_course" id="tfp_cohort_course">';
    echo '<option value="0">' . esc_html__('— Select a course —', 'tfp-dashboard') . '</option>';
    foreach ($courses as $c) {
        echo '<option value="' . esc_attr($c->ID) . '" ' . selected($course, $c->ID, false) . '>' . esc_html($c->post_title) . '</option>';
    }
    echo '</select>';
    echo '<p class="description">' . esc_html__('The LearnDash course this cohort runs. Course access is granted automatically on purchase via the linked WooCommerce product.', 'tfp-dashboard') . '</p>';
    echo '</td></tr>';

    // Optional product override.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_product">' . esc_html__('Product override (optional)', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="number" name="tfp_cohort_product" id="tfp_cohort_product" value="' . esc_attr($product) . '" class="small-text" min="0" step="1"> ';
    echo '<span class="description">' . esc_html__('WooCommerce product ID. Leave blank to use the product linked to the course.', 'tfp-dashboard') . '</span>';
    echo '</td></tr>';

    // Start date.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_start_date">' . esc_html__('Start date', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="date" name="tfp_cohort_start_date" id="tfp_cohort_start_date" value="' . esc_attr($start_date) . '"></td>';
    echo '</tr>';

    // Schedule text.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_schedule">' . esc_html__('Meeting schedule', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="text" name="tfp_cohort_schedule" id="tfp_cohort_schedule" class="regular-text" value="' . esc_attr($schedule) . '" placeholder="' . esc_attr__('Thursdays 6:00 PM PT', 'tfp-dashboard') . '"></td>';
    echo '</tr>';

    // Meeting URL.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_meeting_url">' . esc_html__('Meeting URL', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="url" name="tfp_cohort_meeting_url" id="tfp_cohort_meeting_url" class="regular-text" value="' . esc_attr($meeting_url) . '" placeholder="https://zoom.us/..."></td>';
    echo '</tr>';

    // Facilitator.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_facilitator">' . esc_html__('Facilitator', 'tfp-dashboard') . '</label></th>';
    echo '<td><select name="tfp_cohort_facilitator_user_ids[]" id="tfp_cohort_facilitator" class="regular-text" multiple size="3">';
    $facilitator_users = get_users([
        'role__in' => ['facilitator', 'group_leader'],
        'orderby' => 'display_name',
        'order' => 'ASC',
        'fields' => ['ID', 'display_name', 'user_email'],
    ]);
    foreach ($facilitator_users as $u) {
        echo '<option value="' . esc_attr($u->ID) . '" ' . selected(in_array((int) $u->ID, $facilitator_user_ids, true), true, false) . '>' . esc_html($u->display_name . ' (' . $u->user_email . ')') . '</option>';
    }
    echo '</select>';
    echo '<div class="tfp-cohort-facilitator-selected" data-tfp-facilitator-selected aria-live="polite"></div>';
    echo '<p class="description">' . esc_html__('Select one or more facilitators. Remove an assigned facilitator using the × button below. Every assigned facilitator receives access to this cohort’s Discord category and all three channels.', 'tfp-dashboard') . '</p>';
    echo '<style>.tfp-cohort-facilitator-selected{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;max-width:520px}.tfp-cohort-facilitator-chip{display:inline-flex;align-items:center;gap:8px;padding:6px 10px;border:1px solid #d0d5dd;border-radius:7px;background:#f8fafc;font-size:13px}.tfp-cohort-facilitator-chip button{border:0;background:transparent;color:#b42318;font-size:18px;line-height:1;cursor:pointer;padding:0 2px}.tfp-cohort-facilitator-chip button:focus{outline:2px solid #2271b1;outline-offset:2px}</style>';
    echo '</td></tr>';

    // Seats total.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_seats_total">' . esc_html__('Total seats', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="number" name="tfp_cohort_seats_total" id="tfp_cohort_seats_total" value="' . esc_attr($seats_total) . '" class="small-text" min="0" step="1"> ';
    echo '<span class="description">' . esc_html__('Capacity for this cohort. 0 = unlimited. Seats taken are counted automatically from paid enrollments.', 'tfp-dashboard') . '</span>';
    echo '</td></tr>';

    // Price override.
    echo '<tr>';
    echo '<th scope="row"><label for="tfp_cohort_price">' . esc_html__('Price override (optional)', 'tfp-dashboard') . '</label></th>';
    echo '<td><input type="number" name="tfp_cohort_price" id="tfp_cohort_price" value="' . esc_attr($price) . '" class="small-text" min="0" step="0.01"> ';
    echo '<span class="description">' . esc_html__('Leave blank to use the product price.', 'tfp-dashboard') . '</span>';
    echo '</td></tr>';

    echo '</tbody></table>';
    echo '<script>(function(){var s=document.getElementById("tfp_cohort_facilitator"),box=document.querySelector("[data-tfp-facilitator-selected]");if(!s||!box||s.dataset.tfpChipsReady==="1")return;s.dataset.tfpChipsReady="1";function draw(){box.innerHTML="";Array.prototype.forEach.call(s.selectedOptions,function(o){var chip=document.createElement("span");chip.className="tfp-cohort-facilitator-chip";var label=document.createElement("span");label.textContent=o.textContent;var b=document.createElement("button");b.type="button";b.textContent="×";b.setAttribute("aria-label","Remove "+o.textContent);b.addEventListener("click",function(){o.selected=false;draw();});chip.appendChild(label);chip.appendChild(b);box.appendChild(chip);});}s.addEventListener("change",draw);draw();})();</script>';

    // A quick read-out of the live seat count for admins.
    if (function_exists('tfp_cohort_seats_taken')) {
        $taken = tfp_cohort_seats_taken($post->ID);
        $total = (int) $seats_total;
        echo '<p><strong>' . esc_html__('Seats taken (live):', 'tfp-dashboard') . '</strong> ' . esc_html($taken) . ($total > 0 ? ' / ' . esc_html($total) : '') . '</p>';
    }
}

add_action('save_post_tfp_cohort', function ($post_id) {
    if (!isset($_POST['tfp_cohort_meta_nonce']) || !wp_verify_nonce($_POST['tfp_cohort_meta_nonce'], 'tfp_cohort_save_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $course_id = absint($_POST['tfp_cohort_course'] ?? 0);
    update_post_meta($post_id, '_related_course', $course_id);

    $product = absint($_POST['tfp_cohort_product'] ?? 0);
    if ($product) {
        update_post_meta($post_id, '_related_product', $product);
    } else {
        delete_post_meta($post_id, '_related_product');
    }

    $start_date = sanitize_text_field($_POST['tfp_cohort_start_date'] ?? '');
    $schedule = sanitize_text_field($_POST['tfp_cohort_schedule'] ?? '');
    update_post_meta($post_id, '_start_date', $start_date);
    update_post_meta($post_id, '_schedule_text', $schedule);
    if ($course_id && $start_date && function_exists('tfp_cohort_name_parts_from_schedule')) {
        list($meeting_day, $meeting_time) = tfp_cohort_name_parts_from_schedule($schedule);
        $generated_name = tfp_cohort_generate_name($course_id, $start_date, $meeting_day, $meeting_time);
        if ($generated_name && get_the_title($post_id) !== $generated_name) {
            remove_action('save_post_tfp_cohort', __FUNCTION__);
            wp_update_post(['ID' => $post_id, 'post_title' => $generated_name]);
        }
    }
    update_post_meta($post_id, '_meeting_url', esc_url_raw($_POST['tfp_cohort_meeting_url'] ?? ''));

    $facilitator_user_ids = array_values(array_unique(array_filter(array_map('absint', (array) wp_unslash($_POST['tfp_cohort_facilitator_user_ids'] ?? array())))));
    $facilitator_user_ids = array_values(array_filter($facilitator_user_ids, static function ($user_id) {
        $user = get_userdata($user_id);
        return $user && (in_array('facilitator', (array) $user->roles, true) || in_array('group_leader', (array) $user->roles, true));
    }));
    update_post_meta($post_id, '_tfp_facilitator_user_ids', $facilitator_user_ids);
    if ($facilitator_user_ids) {
        $primary_facilitator_id = (int) reset($facilitator_user_ids);
        update_post_meta($post_id, '_facilitator_user_id', $primary_facilitator_id);
        $primary_facilitator = get_userdata($primary_facilitator_id);
        update_post_meta($post_id, '_facilitator', $primary_facilitator ? $primary_facilitator->display_name : '');
    } else {
        delete_post_meta($post_id, '_facilitator_user_id');
        update_post_meta($post_id, '_facilitator', '');
    }

    update_post_meta($post_id, '_seats_total', absint($_POST['tfp_cohort_seats_total'] ?? 0));

    $price = $_POST['tfp_cohort_price'] ?? '';
    if ($price !== '' && is_numeric($price)) {
        update_post_meta($post_id, '_price', (float) $price);
    } else {
        delete_post_meta($post_id, '_price');
    }

    if (function_exists('tfp_cohort_flush_seats_cache')) {
        tfp_cohort_flush_seats_cache($post_id);
    }
});
