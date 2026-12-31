<?php
/**
 * LMS-driven Discord role synchronization.
 *
 * Only the three explicitly configured TFP roles are managed here. MEE6,
 * language, country, badge and other server roles are never modified.
 */
if (!defined('ABSPATH')) exit;

final class TFP_DI_Roles {
    const DISCIPLE_COURSE_ID = 1659;

    public static function boot() {
        add_action('learndash_course_completed', array(__CLASS__, 'course_completed'), 20, 1);
        add_action('learndash_update_course_access', array(__CLASS__, 'course_access_updated'), 20, 4);
        add_action('woocommerce_order_status_processing', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_completed', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_refunded', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_cancelled', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_failed', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('set_user_role', array(__CLASS__, 'user_role_changed'), 20, 3);
        add_action('add_user_role', array(__CLASS__, 'user_role_added'), 20, 2);
        add_action('remove_user_role', array(__CLASS__, 'user_role_removed'), 20, 2);
    }

    private static function settings() {
        $settings = get_option('tfp_di_settings', array());
        return is_array($settings) ? $settings : array();
    }

    private static function role_ids() {
        $settings = self::settings();
        return array(
            'disciple' => preg_replace('/[^0-9]/', '', (string) ($settings['disciple_role_id'] ?? '')),
            'facilitator' => preg_replace('/[^0-9]/', '', (string) ($settings['facilitator_role_id'] ?? '')),
            'alumni' => preg_replace('/[^0-9]/', '', (string) ($settings['alumni_role_id'] ?? '')),
        );
    }

    /**
     * Parse administrator-managed entity ID => Discord role ID mappings.
     * Lines accept "123 = 456" or "123:456". Invalid/blank lines are ignored.
     */
    private static function parse_role_map($raw) {
        $map = array();
        $lines = preg_split('/\\r\\n|\\r|\\n/', (string) $raw);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) continue;
            if (!preg_match('/^(\\d+)\\s*(?:=|:)\\s*(\\d+)$/', $line, $match)) continue;
            $entity_id = absint($match[1]);
            $role_id = preg_replace('/[^0-9]/', '', $match[2]);
            if ($entity_id && $role_id !== '') $map[$entity_id] = $role_id;
        }
        return $map;
    }

    /** Return LearnDash course ID => Discord role ID mappings. */
    public static function course_role_map() {
        $settings = self::settings();
        return self::parse_role_map($settings['course_role_ids'] ?? '');
    }

    /** Return TFP cohort post ID => Discord role ID mappings. */
    public static function cohort_role_map() {
        $settings = self::settings();
        return self::parse_role_map($settings['cohort_role_ids'] ?? '');
    }

    /** Return all explicitly configured TFP role IDs, including dynamic mappings. */
    public static function managed_role_ids() {
        $ids = self::role_ids();
        $ids = array_filter($ids);
        $ids = array_merge($ids, array_values(self::course_role_map()), array_values(self::cohort_role_map()));
        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    public static function course_completed($data) {
        $user_id = 0;
        $course_id = 0;
        if (is_array($data)) {
            if (!empty($data['user']) && is_object($data['user']) && !empty($data['user']->ID)) {
                $user_id = (int) $data['user']->ID;
            } elseif (!empty($data['user_id'])) {
                $user_id = absint($data['user_id']);
            }
            $course = $data['course'] ?? null;
            if (is_object($course) && !empty($course->ID)) {
                $course_id = (int) $course->ID;
            } elseif (!empty($data['course_id'])) {
                $course_id = absint($data['course_id']);
            }
        }
        if ($user_id) {
            // Only the designated 58-week programme completion promotes a user to Alumni.
            if ($course_id === self::DISCIPLE_COURSE_ID) {
                update_user_meta($user_id, 'tfp_di_58_week_completed', '1');
            }
            // Completing any course may change whether another active enrolment remains.
            self::sync_user($user_id, 'course_completed');
        }
    }

    public static function course_access_updated($user_id, $course_id, $access_list = array(), $remove = false) {
        $user_id = absint($user_id);
        $course_id = absint($course_id);
        if ($user_id && $course_id) {
            // Re-evaluate all courses whenever LearnDash grants or removes course access.
            self::sync_user($user_id, 'course_access_updated');
        }
    }

    public static function user_role_changed($user_id, $role, $old_roles) { self::sync_user($user_id, 'wordpress_role_changed'); }
    public static function user_role_added($user_id, $role) { self::sync_user($user_id, 'wordpress_role_added'); }
    public static function user_role_removed($user_id, $role) { self::sync_user($user_id, 'wordpress_role_removed'); }

    public static function order_status_changed($order_id) {
        if (!function_exists('wc_get_order')) return;
        $order = wc_get_order($order_id);
        if (!$order) return;
        $user_id = (int) $order->get_customer_id();
        if ($user_id) {
            wp_cache_delete('tfp_has_paid_' . $user_id, 'tfp_dashboard');
            self::sync_user($user_id, 'order_status_changed');
        }
    }

    /**
     * Return true when LearnDash reports at least one currently accessible course.
     * This intentionally has no fixed course-ID allowlist, so future courses work too.
     */
    private static function has_active_course_enrolment($user_id) {
        $course_ids = array();

        if (function_exists('learndash_user_get_enrolled_courses')) {
            $course_ids = learndash_user_get_enrolled_courses($user_id);
        } elseif (function_exists('ld_get_mycourses')) {
            $course_ids = ld_get_mycourses($user_id);
        }

        if (!is_array($course_ids)) {
            $course_ids = array();
        }

        $course_ids = array_values(array_unique(array_filter(array_map('absint', $course_ids))));
        foreach ($course_ids as $course_id) {
            if (function_exists('sfwd_lms_has_access')) {
                if (sfwd_lms_has_access($course_id, $user_id)) {
                    return true;
                }
            } else {
                // Without LearnDash's access API, do not grant a role on an unverified enrolment.
                return false;
            }
        }

        return false;
    }

    private static function target_role($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return '';

        // Facilitators are identified by the existing TFP WordPress role.
        if (in_array('group_leader', (array) $user->roles, true)) {
            return 'facilitator';
        }

        // Alumni is reserved for completion of the existing 58-week programme.
        $completed = get_user_meta($user_id, 'tfp_di_58_week_completed', true) === '1';
        if ($completed) {
            return 'alumni';
        }

        // Any active LearnDash course enrolment qualifies a learner for TFP STUDENT.
        return self::has_active_course_enrolment($user_id) ? 'disciple' : '';
    }

    public static function sync_user($user_id, $reason = 'manual') {
        $user_id = absint($user_id);
        if (!$user_id || !get_userdata($user_id)) {
            return new WP_Error('tfp_di_invalid_user', 'Invalid WordPress user.');
        }

        $discord_id = (string) get_user_meta($user_id, 'tfp_discord_user_id', true);
        if ($discord_id === '') {
            return array('status' => 'not_linked');
        }

        $settings = self::settings();
        $guild_id = preg_replace('/[^0-9]/', '', (string) ($settings['guild_id'] ?? ''));
        $bot_token = TFP_DI_Crypto::decrypt($settings['bot_token'] ?? '');
        $roles = self::role_ids();

        if ($guild_id === '' || $bot_token === '') {
            return new WP_Error('tfp_di_not_configured', 'Discord bot credentials or server ID are missing.');
        }
        if (empty($roles['disciple']) || empty($roles['facilitator']) || empty($roles['alumni'])) {
            return new WP_Error('tfp_di_role_mapping_missing', 'Save all three Discord role IDs in WordPress → Discord Integration before syncing roles.');
        }

        $target = self::target_role($user_id);
        $base = 'https://discord.com/api/v10/guilds/' . rawurlencode($guild_id) . '/members/' . rawurlencode($discord_id);
        $results = array();

        // Remove only the three TFP-managed role IDs; all unrelated roles are preserved.
        foreach ($roles as $key => $role_id) {
            if ($key === $target) continue;
            $response = wp_remote_request($base . '/roles/' . rawurlencode($role_id), array(
                'method' => 'DELETE',
                'timeout' => 20,
                'headers' => array('Authorization' => 'Bot ' . $bot_token),
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_role_remove_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if (!in_array($code, array(204, 404), true)) {
                return new WP_Error('tfp_di_role_remove_failed', 'Discord returned HTTP ' . $code . ' while removing a managed role.');
            }
            $results[$key] = 'removed_or_absent';
        }

        if ($target !== '') {
            $response = wp_remote_request($base . '/roles/' . rawurlencode($roles[$target]), array(
                'method' => 'PUT',
                'timeout' => 20,
                'headers' => array('Authorization' => 'Bot ' . $bot_token),
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_role_assign_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code !== 204) {
                return new WP_Error('tfp_di_role_assign_failed', 'Discord returned HTTP ' . $code . ' while assigning the ' . $target . ' role.');
            }
            $results[$target] = 'assigned';
        }

        update_user_meta($user_id, 'tfp_di_last_role_sync', current_time('mysql', true));
        update_user_meta($user_id, 'tfp_di_last_role_sync_status', $target !== '' ? $target : 'no_eligible_role');
        return array('status' => 'synced', 'role' => $target, 'results' => $results, 'reason' => sanitize_key($reason));
    }
}
