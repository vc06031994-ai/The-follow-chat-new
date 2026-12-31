<?php
/**
 * LMS-driven Discord role synchronization.
 *
 * Only explicitly configured TFP lifecycle and mapped course roles are managed.
 * MEE6, language, country, badge and other unrelated server roles are untouched.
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

    /**
     * Return LearnDash course IDs for which the student currently has access.
     * Role sync uses the access API as the source of truth, not checkout metadata.
     */
    public static function active_course_ids($user_id) {
        $user_id = absint($user_id);
        if (!$user_id) return array();

        $course_ids = array();
        if (function_exists('learndash_user_get_enrolled_courses')) {
            $course_ids = learndash_user_get_enrolled_courses($user_id);
        } elseif (function_exists('ld_get_mycourses')) {
            $course_ids = ld_get_mycourses($user_id);
        }

        if (!is_array($course_ids)) return array();

        $active = array();
        $completed_ids = self::completed_course_ids($user_id);
        foreach (array_unique(array_filter(array_map('absint', $course_ids))) as $course_id) {
            // LearnDash may continue reporting access after completion. A
            // completed course is not an active enrollment for Disciple eligibility.
            if (in_array($course_id, $completed_ids, true)) continue;

            $course = get_post($course_id);
            if (!$course || $course->post_type !== 'sfwd-courses') continue;
            if (function_exists('sfwd_lms_has_access') && sfwd_lms_has_access($course_id, $user_id)) {
                $active[] = $course_id;
            }
        }
        return array_values(array_unique($active));
    }

    /**
     * Completed LearnDash courses recorded by the Discord integration.
     * The legacy 58-week marker remains supported for existing accounts.
     */
    public static function completed_course_ids($user_id) {
        $user_id = absint($user_id);
        if (!$user_id) return array();

        $stored = get_user_meta($user_id, 'tfp_di_completed_course_ids', true);
        if (!is_array($stored)) $stored = array();

        $completed = array_values(array_unique(array_filter(array_map('absint', $stored))));
        if (get_user_meta($user_id, 'tfp_di_58_week_completed', true) === '1') {
            $completed[] = self::DISCIPLE_COURSE_ID;
        }

        return array_values(array_unique(array_filter($completed)));
    }

    /**
     * Resolve mapped Discord course roles for a list of active LearnDash IDs.
     * Public to keep the role-selection logic independently testable.
     */
    public static function course_role_ids_for_courses($course_ids) {
        $map = self::course_role_map();
        $role_ids = array();
        foreach (array_unique(array_filter(array_map('absint', (array) $course_ids))) as $course_id) {
            if (!empty($map[$course_id])) $role_ids[] = (string) $map[$course_id];
        }
        return array_values(array_unique($role_ids));
    }

    /**
     * Static roles may coexist: Disciple represents any active enrollment,
     * while Alumni records a completed programme. Facilitator remains distinct.
     */
    private static function target_roles($user_id, $active_course_ids) {
        $user = get_userdata($user_id);
        if (!$user) return array();

        $roles = self::role_ids();
        if (in_array('group_leader', (array) $user->roles, true)) {
            return array('facilitator' => $roles['facilitator']);
        }

        $target = array();
        if (!empty($active_course_ids)) $target['disciple'] = $roles['disciple'];
        if (!empty(self::completed_course_ids($user_id))) {
            $target['alumni'] = $roles['alumni'];
        }
        return array_filter($target);
    }

    public static function course_completed($data) {
        $user_id = 0;
        $course_id = 0;

        if (is_array($data)) {
            $user = $data['user'] ?? null;
            if (is_object($user) && !empty($user->ID)) {
                $user_id = absint($user->ID);
            } elseif (is_numeric($user)) {
                $user_id = absint($user);
            } elseif (!empty($data['user_id'])) {
                $user_id = absint($data['user_id']);
            }

            $course = $data['course'] ?? null;
            if (is_object($course) && !empty($course->ID)) {
                $course_id = absint($course->ID);
            } elseif (is_numeric($course)) {
                $course_id = absint($course);
            } elseif (!empty($data['course_id'])) {
                $course_id = absint($data['course_id']);
            }
        } elseif (is_object($data)) {
            $user = $data->user ?? null;
            if (is_object($user) && !empty($user->ID)) {
                $user_id = absint($user->ID);
            } elseif (!empty($data->user_id)) {
                $user_id = absint($data->user_id);
            }

            $course = $data->course ?? null;
            if (is_object($course) && !empty($course->ID)) {
                $course_id = absint($course->ID);
            } elseif (!empty($data->course_id)) {
                $course_id = absint($data->course_id);
            }
        }

        if (!$user_id || !$course_id) return;

        $course_post = get_post($course_id);
        if (!$course_post || $course_post->post_type !== 'sfwd-courses') return;

        // Track every completed programme so Alumni can be granted for any
        // course, while its course-specific Discord role remains retained.
        $completed_ids = self::completed_course_ids($user_id);
        if (!in_array($course_id, $completed_ids, true)) {
            $completed_ids[] = $course_id;
            update_user_meta($user_id, 'tfp_di_completed_course_ids', array_values(array_unique($completed_ids)));
        }

        // Keep the legacy marker for existing integrations that check 58-week completion.
        if ($course_id === self::DISCIPLE_COURSE_ID) {
            update_user_meta($user_id, 'tfp_di_58_week_completed', '1');
        }

        // Disciple is recalculated from any other active enrollment; Alumni is
        // retained as soon as at least one programme completion is recorded.
        self::sync_user($user_id, 'course_completed');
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
        $static_roles = self::role_ids();

        if ($guild_id === '' || $bot_token === '') {
            return new WP_Error('tfp_di_not_configured', 'Discord bot credentials or server ID are missing.');
        }
        if (empty($static_roles['disciple']) || empty($static_roles['facilitator']) || empty($static_roles['alumni'])) {
            return new WP_Error('tfp_di_role_mapping_missing', 'Save the Disciple, Facilitator and Alumni role IDs in WordPress → Discord Integration before syncing roles.');
        }

        $active_course_ids = self::active_course_ids($user_id);
        $target_static_roles = self::target_roles($user_id, $active_course_ids);
        $target_static_ids = array_values(array_unique(array_filter(array_map('strval', $target_static_roles))));
        // Assign mapped roles for active and completed courses. Course roles are
        // intentionally additive so a completed course's secondary role remains.
        $retained_course_ids = array_values(array_unique(array_merge(
            $active_course_ids,
            self::completed_course_ids($user_id)
        )));
        $target_course_ids = self::course_role_ids_for_courses($retained_course_ids);
        $course_role_ids = array_values(array_unique(array_map('strval', array_values(self::course_role_map()))));

        $base = 'https://discord.com/api/v10/guilds/' . rawurlencode($guild_id) . '/members/' . rawurlencode($discord_id);
        $headers = array('Authorization' => 'Bot ' . $bot_token);
        $results = array('removed' => array(), 'assigned' => array(), 'course_roles' => array());

        // Remove only TFP's static lifecycle roles that are no longer applicable.
        // If a role ID is also mapped as a course role, never remove it here.
        foreach ($static_roles as $key => $role_id) {
            $role_id = (string) $role_id;
            if ($role_id === '' || in_array($role_id, $target_static_ids, true) || in_array($role_id, $course_role_ids, true)) {
                continue;
            }

            $response = wp_remote_request($base . '/roles/' . rawurlencode($role_id), array(
                'method' => 'DELETE',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_role_remove_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if (!in_array($code, array(204, 404), true)) {
                return new WP_Error('tfp_di_role_remove_failed', 'Discord returned HTTP ' . $code . ' while removing the ' . $key . ' role.');
            }
            $results['removed'][] = $key;
        }

        // Assign the required static roles. Disciple and Alumni can coexist when
        // the student has an active course and has also completed a programme.
        foreach ($target_static_ids as $role_id) {
            $response = wp_remote_request($base . '/roles/' . rawurlencode($role_id), array(
                'method' => 'PUT',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_role_assign_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code !== 204) {
                return new WP_Error('tfp_di_role_assign_failed', 'Discord returned HTTP ' . $code . ' while assigning a TFP role.');
            }
            $results['assigned'][] = $role_id;
        }

        // Course-specific roles are additive in this phase. Do not remove any
        // previously assigned course role here: completed-course retention is
        // part of the agreed client behaviour and is handled by completion rules.
        foreach ($target_course_ids as $role_id) {
            if (in_array($role_id, $target_static_ids, true)) continue;
            $response = wp_remote_request($base . '/roles/' . rawurlencode($role_id), array(
                'method' => 'PUT',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_course_role_assign_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code !== 204) {
                return new WP_Error('tfp_di_course_role_assign_failed', 'Discord returned HTTP ' . $code . ' while assigning a course-specific role.');
            }
            $results['course_roles'][] = $role_id;
        }

        update_user_meta($user_id, 'tfp_di_last_role_sync', current_time('mysql', true));
        update_user_meta($user_id, 'tfp_di_last_role_sync_status', !empty($target_static_ids) || !empty($target_course_ids) ? 'synced' : 'no_eligible_role');
        update_user_meta($user_id, 'tfp_di_last_role_sync_reason', sanitize_key($reason));

        return array(
            'status' => 'synced',
            'active_course_ids' => $active_course_ids,
            'static_roles' => array_keys($target_static_roles),
            'course_role_ids' => $target_course_ids,
            'results' => $results,
            'reason' => sanitize_key($reason),
        );
    }
}
