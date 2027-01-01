<?php
/**
 * LMS-driven Discord role synchronization.
 *
 * Only explicitly configured TFP lifecycle, mapped course and cohort roles are managed.
 * MEE6, language, country, badge and other unrelated server roles are untouched.
 */
if (!defined('ABSPATH')) exit;

final class TFP_DI_Roles {
    const DISCIPLE_COURSE_ID = 1659;
    private static $suppress_cohort_meta_sync = false;
    private static $bot_user_id_cache = null;

    public static function boot() {
        add_action('learndash_course_completed', array(__CLASS__, 'course_completed'), 20, 1);
        add_action('learndash_mark_incomplete_process', array(__CLASS__, 'course_marked_incomplete'), 20, 3);
        add_action('learndash_update_course_access', array(__CLASS__, 'course_access_updated'), 20, 4);
        add_action('woocommerce_order_status_processing', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_completed', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_refunded', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_cancelled', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('woocommerce_order_status_failed', array(__CLASS__, 'order_status_changed'), 20, 1);
        add_action('set_user_role', array(__CLASS__, 'user_role_changed'), 20, 3);
        add_action('add_user_role', array(__CLASS__, 'user_role_added'), 20, 2);
        add_action('remove_user_role', array(__CLASS__, 'user_role_removed'), 20, 2);
        add_action('save_post_tfp_cohort', array(__CLASS__, 'cohort_saved'), 99, 3);
        add_action('edit_user_profile', array(__CLASS__, 'render_transfer_cohort_section'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_transfer_cohort_selectwoo'));
        add_action('edit_user_profile_update', array(__CLASS__, 'handle_transfer_cohort_profile_update'));
        add_action('added_user_meta', array(__CLASS__, 'user_meta_changed'), 20, 4);
        add_action('updated_user_meta', array(__CLASS__, 'user_meta_changed'), 20, 4);
        add_action('deleted_user_meta', array(__CLASS__, 'user_meta_deleted'), 20, 4);
        add_action('admin_post_tfp_di_end_cohort', array(__CLASS__, 'handle_end_cohort'));
        add_action('admin_post_tfp_di_provision_cohort', array(__CLASS__, 'handle_provision_cohort'));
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
        $map = self::parse_role_map($settings['cohort_role_ids'] ?? '');
        $cohorts = get_posts(array(
            'post_type' => 'tfp_cohort',
            'post_status' => array('publish', 'private', 'draft'),
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(array('key' => '_tfp_di_cohort_role_id', 'compare' => 'EXISTS')),
        ));
        foreach ($cohorts as $cohort_id) {
            $role_id = preg_replace('/[^0-9]/', '', (string) get_post_meta($cohort_id, '_tfp_di_cohort_role_id', true));
            if ($role_id !== '') $map[absint($cohort_id)] = $role_id;
        }
        return $map;
    }

    /** Discord administrator role configured for all cohort channels. */
    private static function admin_role_id() {
        $settings = self::settings();
        return preg_replace('/[^0-9]/', '', (string) ($settings['admin_role_id'] ?? ''));
    }

    /** Resolve the bot user ID once per request for private-channel overwrites. */
    private static function bot_user_id() {
        if (self::$bot_user_id_cache !== null) return self::$bot_user_id_cache;

        // Prefer the authenticated bot identity returned by Discord.
        $result = self::discord_request('GET', '/users/@me');
        $bot_user_id = is_wp_error($result)
            ? ''
            : preg_replace('/[^0-9]/', '', (string) ($result['body']['id'] ?? ''));

        // A Discord application's client ID is also its bot user ID. Use it as
        // a safe fallback so private-channel overwrites still include the bot
        // if the identity lookup is temporarily unavailable.
        if ($bot_user_id === '') {
            $settings = self::settings();
            $bot_user_id = preg_replace('/[^0-9]/', '', (string) ($settings['client_id'] ?? ''));
        }

        self::$bot_user_id_cache = $bot_user_id;
        return self::$bot_user_id_cache;
    }

    public static function cohort_role_id($cohort_id) {
        $cohort_id = absint($cohort_id);
        $mapped = self::cohort_role_map();
        return (string) ($mapped[$cohort_id] ?? '');
    }

    public static function cohort_is_ended($cohort_id) {
        return (bool) get_post_meta(absint($cohort_id), '_tfp_di_cohort_ended_at', true);
    }

    public static function cohort_facilitator_user_ids($cohort_id) {
        $ids = get_post_meta(absint($cohort_id), '_tfp_facilitator_user_ids', true);
        if (!is_array($ids)) $ids = array();
        $single = absint(get_post_meta(absint($cohort_id), '_facilitator_user_id', true));
        if ($single) $ids[] = $single;
        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    public static function active_cohort_id_for_user($user_id, $active_course_ids = null) {
        $user_id = absint($user_id);
        $cohort_id = absint(get_user_meta($user_id, 'tfp_cohort_choice', true));
        if (!$user_id || !$cohort_id || self::cohort_is_ended($cohort_id)) return 0;
        $cohort = get_post($cohort_id);
        if (!$cohort || $cohort->post_type !== 'tfp_cohort' || $cohort->post_status !== 'publish') return 0;
        $course_id = absint(get_post_meta($cohort_id, '_related_course', true));
        if (!$course_id) return 0;
        if (!is_array($active_course_ids)) $active_course_ids = self::active_course_ids($user_id);
        return in_array($course_id, $active_course_ids, true) ? $cohort_id : 0;
    }

    /**
     * Remove only TFP-managed roles from a Discord member during account disconnect.
     * Unrelated community, language, badge and MEE6 roles are deliberately preserved.
     */
    public static function remove_managed_roles_for_discord_member($discord_id) {
        $discord_id = preg_replace('/[^0-9]/', '', (string) $discord_id);
        if ($discord_id === '') return new WP_Error('tfp_di_invalid_discord_user', 'Invalid Discord account.');
        $settings = self::settings();
        $guild_id = preg_replace('/[^0-9]/', '', (string) ($settings['guild_id'] ?? ''));
        if ($guild_id === '') return new WP_Error('tfp_di_not_configured', 'Discord server ID is missing.');
        foreach (self::managed_role_ids() as $role_id) {
            $role_id = preg_replace('/[^0-9]/', '', (string) $role_id);
            if ($role_id === '') continue;
            $result = self::discord_request('DELETE', '/guilds/' . rawurlencode($guild_id) . '/members/' . rawurlencode($discord_id) . '/roles/' . rawurlencode($role_id));
            if (is_wp_error($result)) {
                $data = $result->get_error_data();
                if (is_array($data) && (int) ($data['status'] ?? 0) === 404) continue;
                return $result;
            }
        }
        return array('status' => 'managed_roles_removed');
    }

    /**
     * Rebuild private-channel permissions for cohorts where this user is assigned
     * as a facilitator, after their Discord identity has been unlinked.
     */
    public static function sync_user_cohort_permissions($user_id) {
        $user_id = absint($user_id);
        if (!$user_id) return;
        $cohorts = get_posts(array(
            'post_type' => 'tfp_cohort',
            'post_status' => array('publish', 'private'),
            'posts_per_page' => -1,
            'fields' => 'ids',
        ));
        foreach ($cohorts as $cohort_id) {
            if (!in_array($user_id, self::cohort_facilitator_user_ids($cohort_id), true)) continue;
            self::sync_cohort_channel_permissions($cohort_id, self::cohort_is_ended($cohort_id));
        }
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
        if (array_intersect(array('group_leader', 'facilitator'), (array) $user->roles)) {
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

    /** Reconcile Alumni/Disciple roles when LearnDash marks a course incomplete. */
    public static function course_marked_incomplete($user_id, $course_id, $step_id = 0) {
        $user_id = absint($user_id);
        $course_id = absint($course_id);
        if (!$user_id || !$course_id) return;

        $completed_ids = self::completed_course_ids($user_id);
        $completed_ids = array_values(array_diff($completed_ids, array($course_id)));
        update_user_meta($user_id, 'tfp_di_completed_course_ids', $completed_ids);

        if ($course_id === self::DISCIPLE_COURSE_ID) {
            delete_user_meta($user_id, 'tfp_di_58_week_completed');
        }

        self::sync_user($user_id, 'course_marked_incomplete');
    }

    /** Keep integration completion markers aligned with manual LearnDash admin edits. */
    private static function reconcile_course_completion_meta($user_id, $meta_key, $deleted = false) {
        if (!preg_match('/^course_completed_(\\d+)$/', (string) $meta_key, $matches)) return;
        $user_id = absint($user_id);
        $course_id = absint($matches[1]);
        if (!$user_id || !$course_id) return;

        $completed_ids = self::completed_course_ids($user_id);
        $is_completed = !$deleted && (bool) get_user_meta($user_id, $meta_key, true);
        if ($is_completed && !in_array($course_id, $completed_ids, true)) {
            $completed_ids[] = $course_id;
        } elseif (!$is_completed) {
            $completed_ids = array_values(array_diff($completed_ids, array($course_id)));
        }
        update_user_meta($user_id, 'tfp_di_completed_course_ids', array_values(array_unique($completed_ids)));

        if ($course_id === self::DISCIPLE_COURSE_ID) {
            if ($is_completed) update_user_meta($user_id, 'tfp_di_58_week_completed', '1');
            else delete_user_meta($user_id, 'tfp_di_58_week_completed');
        }

        self::sync_user($user_id, 'course_completion_meta_changed');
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

    public static function user_meta_changed($meta_id, $user_id, $meta_key, $meta_value) {
        $user_id = absint($user_id);
        if (!$user_id) return;

        if (preg_match('/^course_completed_\\d+$/', (string) $meta_key)) {
            self::reconcile_course_completion_meta($user_id, $meta_key, false);
            return;
        }

        if ($meta_key === 'tfp_cohort_choice') {
            if (!self::$suppress_cohort_meta_sync) {
                self::sync_user($user_id, 'cohort_assignment_changed');
            }
            return;
        }

        if ($meta_key === 'tfp_discord_user_id') {
            self::sync_user($user_id, 'discord_account_linked');
            $cohorts = get_posts(array(
                'post_type' => 'tfp_cohort',
                'post_status' => array('publish', 'private'),
                'posts_per_page' => -1,
                'fields' => 'ids',
            ));
            foreach ($cohorts as $cohort_id) {
                if (in_array($user_id, self::cohort_facilitator_user_ids($cohort_id), true)) {
                    self::sync_cohort_channel_permissions($cohort_id, self::cohort_is_ended($cohort_id));
                }
            }
        }
    }

    public static function user_meta_deleted($meta_ids, $user_id, $meta_key, $meta_value) {
        $user_id = absint($user_id);
        if (preg_match('/^course_completed_\\d+$/', (string) $meta_key)) {
            self::reconcile_course_completion_meta($user_id, $meta_key, true);
            return;
        }
        if ($meta_key === 'tfp_cohort_choice') {
            self::sync_user($user_id, 'cohort_assignment_removed');
        } elseif ($meta_key === 'tfp_discord_user_id') {
            $cohorts = get_posts(array('post_type' => 'tfp_cohort', 'post_status' => array('publish', 'private'), 'posts_per_page' => -1, 'fields' => 'ids'));
            foreach ($cohorts as $cohort_id) {
                if (in_array($user_id, self::cohort_facilitator_user_ids($cohort_id), true)) {
                    self::sync_cohort_channel_permissions($cohort_id, self::cohort_is_ended($cohort_id));
                }
            }
        }
    }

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
     * Make an authenticated Discord API request. JSON responses are returned
     * as [status, body]; non-success responses become WP_Error values.
     */
    private static function discord_request($method, $path, $body = null) {
        $settings = self::settings();
        $guild_id = preg_replace('/[^0-9]/', '', (string) ($settings['guild_id'] ?? ''));
        $token = TFP_DI_Crypto::decrypt($settings['bot_token'] ?? '');
        if ($guild_id === '' || $token === '') {
            return new WP_Error('tfp_di_not_configured', 'Discord bot token or server ID is missing.');
        }

        $args = array(
            'method' => strtoupper((string) $method),
            'timeout' => 25,
            'headers' => array(
                'Authorization' => 'Bot ' . $token,
                'Content-Type' => 'application/json',
            ),
        );
        if ($body !== null) $args['body'] = wp_json_encode($body);

        $response = wp_remote_request('https://discord.com/api/v10' . $path, $args);
        if (is_wp_error($response)) return $response;

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw = wp_remote_retrieve_body($response);
        $decoded = $raw !== '' ? json_decode($raw, true) : array();
        if ($code < 200 || $code >= 300) {
            $discord_code = is_array($decoded) && isset($decoded['code']) ? (string) $decoded['code'] : '';
            $discord_message = is_array($decoded) && !empty($decoded['message']) ? (string) $decoded['message'] : 'Unknown Discord API error';
            $message = 'Discord API ' . $code . ($discord_code !== '' ? ' (code ' . $discord_code . ')' : '') . ' at ' . $path . ': ' . $discord_message;
            return new WP_Error('tfp_di_api_error', $message, array(
                'status' => $code,
                'discord_code' => $discord_code,
                'discord_message' => $discord_message,
                'path' => $path,
                'response' => is_array($decoded) ? $decoded : array(),
            ));
        }
        return array('status' => $code, 'body' => is_array($decoded) ? $decoded : array());
    }

    private static function permission_overwrites($cohort_id, $read_only = false, $facilitator_only = false) {
        $guild_id = preg_replace('/[^0-9]/', '', (string) (self::settings()['guild_id'] ?? ''));
        $cohort_role = self::cohort_role_id($cohort_id);
        $admin_role = self::admin_role_id();
        $bot_user_id = self::bot_user_id();

        // Discord permissions: View Channel, Send Messages, Read History,
        // Connect and Speak. The bot also receives an explicit member overwrite
        // because @everyone is denied View Channel on every private category.
        $view = '1024';
        $send = '2048';
        $history = '65536';
        $connect = '1048576';
        $speak = '2097152';
        $full = '3214336';
        $read = '66560';
        $read_only_deny = '3147776';
        $overwrites = array();

        if ($guild_id !== '') {
            $overwrites[] = array('id' => $guild_id, 'type' => 0, 'allow' => '0', 'deny' => $view);
        }

        // Explicitly retain bot visibility and channel management access.
        if ($bot_user_id !== '') {
            $overwrites[] = array('id' => $bot_user_id, 'type' => 1, 'allow' => $full, 'deny' => '0');
        }

        // Global lifecycle/course roles must not expose unrelated cohorts.
        foreach (self::managed_role_ids() as $managed_role_id) {
            $managed_role_id = (string) $managed_role_id;
            if ($managed_role_id === '' || $managed_role_id === $cohort_role || $managed_role_id === $admin_role) continue;
            $overwrites[] = array('id' => $managed_role_id, 'type' => 0, 'allow' => '0', 'deny' => $view);
        }

        if (!$facilitator_only && $cohort_role !== '') {
            $overwrites[] = array(
                'id' => $cohort_role,
                'type' => 0,
                'allow' => $read_only ? $read : $full,
                'deny' => $read_only ? $read_only_deny : '0',
            );
        }

        if ($admin_role !== '') {
            $overwrites[] = array(
                'id' => $admin_role,
                'type' => 0,
                'allow' => $read_only ? $read : $full,
                'deny' => $read_only ? $read_only_deny : '0',
            );
        }

        // Facilitators receive access individually, not via a global role.
        foreach (self::cohort_facilitator_user_ids($cohort_id) as $wp_user_id) {
            $discord_id = preg_replace('/[^0-9]/', '', (string) get_user_meta($wp_user_id, 'tfp_discord_user_id', true));
            if ($discord_id === '') continue;
            $overwrites[] = array(
                'id' => $discord_id,
                'type' => 1,
                'allow' => $read_only ? $read : $full,
                'deny' => $read_only ? $read_only_deny : '0',
            );
        }

        return $overwrites;
    }
    /**
     * Create one cohort role, one private category, a meeting voice room,
     * a group chat text channel and a facilitator-only 1:1 voice room.
     * IDs are persisted immediately so a retry resumes rather than duplicating.
     */
    public static function provision_cohort($cohort_id) {
        $cohort_id = absint($cohort_id);
        $cohort = get_post($cohort_id);
        if (!$cohort || $cohort->post_type !== 'tfp_cohort' || $cohort->post_status !== 'publish') {
            return new WP_Error('tfp_di_invalid_cohort', 'A published cohort is required before Discord channels can be provisioned.');
        }
        if (self::cohort_is_ended($cohort_id)) {
            return new WP_Error('tfp_di_cohort_ended', 'This cohort has already ended.');
        }

        $course_id = absint(get_post_meta($cohort_id, '_related_course', true));
        if (!$course_id) return new WP_Error('tfp_di_cohort_course_missing', 'Assign a LearnDash course before provisioning Discord access.');

        update_post_meta($cohort_id, '_tfp_di_provision_status', 'provisioning');
        delete_post_meta($cohort_id, '_tfp_di_provision_error');

        $role_id = self::cohort_role_id($cohort_id);
        if ($role_id === '') {
            $role = self::discord_request('POST', '/guilds/' . rawurlencode((string) (self::settings()['guild_id'] ?? '')) . '/roles', array(
                'name' => sanitize_text_field(get_the_title($cohort_id)),
                'permissions' => '0',
                'hoist' => false,
                'mentionable' => false,
            ));
            if (is_wp_error($role)) {
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $role->get_error_message());
                return $role;
            }
            $role_id = preg_replace('/[^0-9]/', '', (string) ($role['body']['id'] ?? ''));
            if ($role_id === '') {
                $error = new WP_Error('tfp_di_role_create_invalid', 'Discord did not return a cohort role ID.');
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $error->get_error_message());
                return $error;
            }
            update_post_meta($cohort_id, '_tfp_di_cohort_role_id', $role_id);
        }

        $category_id = preg_replace('/[^0-9]/', '', (string) get_post_meta($cohort_id, '_tfp_di_category_id', true));
        if ($category_id === '') {
            $category = self::discord_request('POST', '/guilds/' . rawurlencode((string) (self::settings()['guild_id'] ?? '')) . '/channels', array(
                'name' => substr(sanitize_title(get_the_title($cohort_id)), 0, 90),
                'type' => 4,
                // Deny @everyone but explicitly allow the bot user to view
                // and manage the category from the instant it is created.
                // Without this initial bot overwrite, Discord hides the new
                // private category from the bot and the follow-up PATCH fails
                // with 50001 Missing Access.
                'permission_overwrites' => array_values(array_filter(array(
                    array(
                        'id' => preg_replace('/[^0-9]/', '', (string) (self::settings()['guild_id'] ?? '')),
                        'type' => 0,
                        'allow' => '0',
                        'deny' => '1024',
                    ),
                    self::bot_user_id() !== '' ? array(
                        'id' => self::bot_user_id(),
                        'type' => 1,
                        'allow' => '1040',
                        'deny' => '0',
                    ) : null,
                ))),
            ));
            if (is_wp_error($category)) {
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $category->get_error_message());
                return $category;
            }
            $category_id = preg_replace('/[^0-9]/', '', (string) ($category['body']['id'] ?? ''));
            if ($category_id === '') {
                $error = new WP_Error('tfp_di_category_create_invalid', 'Discord did not return a cohort category ID.');
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $error->get_error_message());
                return $error;
            }
            update_post_meta($cohort_id, '_tfp_di_category_id', $category_id);
        }

        // The private category denies @everyone. Apply the explicit bot-user
        // overwrite before trying to create child channels beneath it.
        $category_access = self::discord_request('PATCH', '/channels/' . rawurlencode($category_id), array(
            'permission_overwrites' => self::permission_overwrites($cohort_id, false),
        ));
        if (is_wp_error($category_access)) {
            update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
            update_post_meta($cohort_id, '_tfp_di_provision_error', $category_access->get_error_message());
            return $category_access;
        }

        $channel_specs = array(
            'meeting_room' => array('name' => 'meeting-room', 'type' => 2, 'facilitator_only' => false),
            'group_chat' => array('name' => 'group-chat', 'type' => 0, 'facilitator_only' => false),
            'facilitator_1to1' => array('name' => 'facilitator-1-to-1', 'type' => 2, 'facilitator_only' => true),
        );
        $channel_ids = get_post_meta($cohort_id, '_tfp_di_channel_ids', true);
        if (!is_array($channel_ids)) $channel_ids = array();

        foreach ($channel_specs as $key => $spec) {
            $existing = preg_replace('/[^0-9]/', '', (string) ($channel_ids[$key] ?? ''));
            if ($existing !== '') continue;

            $channel = self::discord_request('POST', '/guilds/' . rawurlencode((string) (self::settings()['guild_id'] ?? '')) . '/channels', array(
                'name' => $spec['name'],
                'type' => (int) $spec['type'],
                'parent_id' => $category_id,
                'permission_overwrites' => self::permission_overwrites($cohort_id, false, !empty($spec['facilitator_only'])),
            ));
            if (is_wp_error($channel)) {
                update_post_meta($cohort_id, '_tfp_di_channel_ids', $channel_ids);
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $channel->get_error_message());
                return $channel;
            }
            $channel_id = preg_replace('/[^0-9]/', '', (string) ($channel['body']['id'] ?? ''));
            if ($channel_id === '') {
                $error = new WP_Error('tfp_di_channel_create_invalid', 'Discord did not return the ID for the ' . $spec['name'] . ' channel.');
                update_post_meta($cohort_id, '_tfp_di_channel_ids', $channel_ids);
                update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_provision_error', $error->get_error_message());
                return $error;
            }
            $channel_ids[$key] = $channel_id;
            update_post_meta($cohort_id, '_tfp_di_channel_ids', $channel_ids);
        }

        $sync = self::sync_cohort_channel_permissions($cohort_id, false);
        if (is_wp_error($sync)) {
            update_post_meta($cohort_id, '_tfp_di_provision_status', 'failed');
            update_post_meta($cohort_id, '_tfp_di_provision_error', $sync->get_error_message());
            return $sync;
        }

        update_post_meta($cohort_id, '_tfp_di_provision_status', 'ready');
        update_post_meta($cohort_id, '_tfp_di_provisioned_at', current_time('mysql', true));
        delete_post_meta($cohort_id, '_tfp_di_provision_error');

        $member_sync = array('total' => 0, 'success' => 0, 'failed' => 0, 'not_linked' => 0);
        if (get_post_meta($cohort_id, '_tfp_di_initial_member_sync_done', true) !== '1') {
            $member_sync = self::sync_cohort_members($cohort_id);
            update_post_meta($cohort_id, '_tfp_di_initial_member_sync_done', '1');
            update_post_meta($cohort_id, '_tfp_di_member_sync_failures', absint($member_sync['failed'] ?? 0));
        }
        return array('status' => 'ready', 'role_id' => $role_id, 'category_id' => $category_id, 'channels' => $channel_ids, 'member_sync' => $member_sync);
    }

    /** Synchronize every student already assigned to a newly provisioned cohort. */
    public static function sync_cohort_members($cohort_id) {
        $cohort_id = absint($cohort_id);
        $student_ids = get_users(array(
            'meta_key' => 'tfp_cohort_choice',
            'meta_value' => $cohort_id,
            'fields' => 'ID',
            'number' => -1,
        ));
        $success = 0;
        $failed = 0;
        $not_linked = 0;
        foreach ($student_ids as $student_id) {
            $result = self::sync_user($student_id, 'cohort_provisioned');
            if (is_wp_error($result)) $failed++;
            elseif (($result['status'] ?? '') === 'not_linked') $not_linked++;
            else $success++;
        }
        return array('total' => count($student_ids), 'success' => $success, 'failed' => $failed, 'not_linked' => $not_linked);
    }

    public static function sync_cohort_channel_permissions($cohort_id, $read_only = false) {
        $cohort_id = absint($cohort_id);
        $overwrites = self::permission_overwrites($cohort_id, $read_only);
        $category_id = preg_replace('/[^0-9]/', '', (string) get_post_meta($cohort_id, '_tfp_di_category_id', true));
        $channel_ids = get_post_meta($cohort_id, '_tfp_di_channel_ids', true);
        if (!is_array($channel_ids)) $channel_ids = array();

        if ($category_id !== '') {
            $result = self::discord_request('PATCH', '/channels/' . rawurlencode($category_id), array('permission_overwrites' => self::permission_overwrites($cohort_id, $read_only, false)));
            if (is_wp_error($result)) return $result;
        }
        $facilitator_only_keys = array('facilitator_1to1');
        foreach ($channel_ids as $key => $channel_id) {
            $channel_id = preg_replace('/[^0-9]/', '', (string) $channel_id);
            if ($channel_id === '') continue;
            $channel_overwrites = self::permission_overwrites($cohort_id, $read_only, in_array($key, $facilitator_only_keys, true));
            $result = self::discord_request('PATCH', '/channels/' . rawurlencode($channel_id), array('permission_overwrites' => $channel_overwrites));
            if (is_wp_error($result)) return $result;
        }
        return array('status' => 'synced', 'read_only' => (bool) $read_only);
    }

    public static function cohort_saved($post_id, $post, $update) {
        if (!$post || $post->post_type !== 'tfp_cohort' || $post->post_status !== 'publish') return;
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        if (!absint(get_post_meta($post_id, '_related_course', true))) return;
        if (self::cohort_is_ended($post_id)) return;

        // New and edited cohorts use the same idempotent provisioning routine.
        $result = self::provision_cohort($post_id);
        if (is_wp_error($result)) {
            update_post_meta($post_id, '_tfp_di_provision_status', 'failed');
            update_post_meta($post_id, '_tfp_di_provision_error', $result->get_error_message());
        }
    }

    public static function end_cohort($cohort_id) {
        $cohort_id = absint($cohort_id);
        $cohort = get_post($cohort_id);
        if (!$cohort || $cohort->post_type !== 'tfp_cohort') {
            return new WP_Error('tfp_di_invalid_cohort', 'Cohort not found.');
        }
        $already_ended = self::cohort_is_ended($cohort_id);
        if ($already_ended && get_post_meta($cohort_id, '_tfp_di_end_status', true) === 'complete') {
            return array('status' => 'already_ended');
        }

        if (!$already_ended) {
            update_post_meta($cohort_id, '_tfp_di_cohort_ended_at', current_time('mysql', true));
            update_post_meta($cohort_id, '_tfp_di_cohort_ended_by', get_current_user_id());
        }

        $channels_result = self::sync_cohort_channel_permissions($cohort_id, true);
        if (is_wp_error($channels_result)) {
            update_post_meta($cohort_id, '_tfp_di_end_status', 'failed');
            update_post_meta($cohort_id, '_tfp_di_end_error', $channels_result->get_error_message());
            return $channels_result;
        }

        $category_id = preg_replace('/[^0-9]/', '', (string) get_post_meta($cohort_id, '_tfp_di_category_id', true));
        if ($category_id !== '') {
            $rename = self::discord_request('PATCH', '/channels/' . rawurlencode($category_id), array(
                'name' => substr('archived-' . sanitize_title(get_the_title($cohort_id)), 0, 100),
            ));
            if (is_wp_error($rename)) {
                update_post_meta($cohort_id, '_tfp_di_end_status', 'failed');
                update_post_meta($cohort_id, '_tfp_di_end_error', $rename->get_error_message());
                return $rename;
            }
        }

        $students = get_users(array(
            'meta_key' => 'tfp_cohort_choice',
            'meta_value' => $cohort_id,
            'fields' => 'ID',
            'number' => -1,
        ));
        $failed = 0;
        foreach ($students as $student_id) {
            $result = self::sync_user($student_id, 'cohort_ended');
            if (is_wp_error($result)) $failed++;
        }
        update_post_meta($cohort_id, '_tfp_di_end_status', $failed ? 'partial' : 'complete');
        update_post_meta($cohort_id, '_tfp_di_ended_member_sync_failures', $failed);
        return array('status' => $failed ? 'partial' : 'complete', 'members' => count($students), 'failed' => $failed);
    }

    public static function handle_provision_cohort() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to provision cohort channels.', 'tfp-discord-integration'), '', array('response' => 403));
        }
        $cohort_id = absint($_POST['cohort_id'] ?? 0);
        check_admin_referer('tfp_di_provision_cohort_' . $cohort_id, 'tfp_di_provision_cohort_nonce');
        $result = self::provision_cohort($cohort_id);
        $status = is_wp_error($result) ? 'failed' : ($result['status'] ?? 'ready');
        wp_safe_redirect(add_query_arg('discord_provision', rawurlencode($status), function_exists('tfp_admin_cohort_detail_url') ? tfp_admin_cohort_detail_url($cohort_id) : admin_url()));
        exit;
    }

    public static function handle_end_cohort() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to end cohorts.', 'tfp-discord-integration'), '', array('response' => 403));
        }
        $cohort_id = absint($_POST['cohort_id'] ?? 0);
        check_admin_referer('tfp_di_end_cohort_' . $cohort_id, 'tfp_di_end_cohort_nonce');
        $result = self::end_cohort($cohort_id);
        $status = is_wp_error($result) ? 'failed' : ($result['status'] ?? 'complete');
        wp_safe_redirect(add_query_arg('discord_end', rawurlencode($status), function_exists('tfp_admin_cohort_detail_url') ? tfp_admin_cohort_detail_url($cohort_id) : admin_url()));
        exit;
    }

    /** Load the same WooCommerce SelectWoo library used by TFP dashboard filters on user edit screens. */
    public static function enqueue_transfer_cohort_selectwoo($hook) {
        if (!in_array($hook, array('user-edit.php', 'profile.php'), true) || !defined('WC_PLUGIN_FILE')) return;
        wp_enqueue_style('tfp-di-selectwoo', plugins_url('assets/css/select2.css', WC_PLUGIN_FILE), array(), defined('WC_VERSION') ? WC_VERSION : null);
        wp_enqueue_script('tfp-di-selectwoo', plugins_url('assets/js/selectWoo/selectWoo.full.min.js', WC_PLUGIN_FILE), array('jquery'), defined('WC_VERSION') ? WC_VERSION : null, true);
        wp_add_inline_script('tfp-di-selectwoo', 'jQuery(function($){var $cohort=$(\'#tfp-di-transfer-cohort\');if($cohort.length&&$.fn.selectWoo&&!$cohort.hasClass(\'select2-hidden-accessible\')){$cohort.selectWoo({width:\'100%\',placeholder:\'Search and select a destination cohort\',allowClear:true});}});');
    }

    public static function render_transfer_cohort_section($user) {
        if (!current_user_can('manage_options') || !$user instanceof WP_User) return;
        $active_courses = self::active_course_ids($user->ID);
        $cohorts = array();
        if ($active_courses) {
            $cohorts = get_posts(array(
                'post_type' => 'tfp_cohort',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC',
                'meta_query' => array(array('key' => '_related_course', 'value' => $active_courses, 'compare' => 'IN')),
            ));
        }
        $current = absint(get_user_meta($user->ID, 'tfp_cohort_choice', true));
        $last = get_user_meta($user->ID, '_tfp_di_last_cohort_transfer', true);
        ?>
        <div class="tfp-di-transfer-card">
            <h2><?php esc_html_e('Cohort Assignment', 'tfp-discord-integration'); ?></h2>
            <p class="tfp-di-transfer-intro"><?php esc_html_e('Review the student’s current cohort or move them to another active cohort linked to a course they can access.', 'tfp-discord-integration'); ?></p>
            <div class="tfp-di-transfer-current">
                <span><?php esc_html_e('Current cohort', 'tfp-discord-integration'); ?></span>
                <strong><?php echo $current ? esc_html(get_the_title($current)) : esc_html__('No cohort assigned', 'tfp-discord-integration'); ?></strong>
            </div>
            <?php if ($cohorts) : ?>
                <div class="tfp-di-transfer-destination">
                    <label for="tfp-di-transfer-cohort"><?php esc_html_e('New cohort', 'tfp-discord-integration'); ?></label>
                    <select name="tfp_di_transfer_cohort_id" id="tfp-di-transfer-cohort" class="tfp-di-cohort-select" style="width:100%">
                        <option value=""><?php esc_html_e('Search and select a destination cohort', 'tfp-discord-integration'); ?></option>
                        <?php foreach ($cohorts as $cohort) : if ($cohort->ID === $current || self::cohort_is_ended($cohort->ID)) continue; ?>
                            <option value="<?php echo esc_attr($cohort->ID); ?>"><?php echo esc_html($cohort->post_title); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Only published cohorts linked to the student’s currently active courses are available.', 'tfp-discord-integration'); ?></p>
                </div>
                <?php wp_nonce_field('tfp_di_transfer_cohort_' . $user->ID, 'tfp_di_transfer_cohort_nonce'); ?>
                <p><button type="submit" class="button button-primary" name="tfp_di_transfer_cohort_submit" value="1"><?php esc_html_e('Transfer Student', 'tfp-discord-integration'); ?></button></p>
            <?php else : ?>
                <p class="description"><?php esc_html_e('No other active cohort is available for the student’s current course access.', 'tfp-discord-integration'); ?></p>
            <?php endif; ?>
            <?php if (is_array($last) && !empty($last['message'])) : ?>
                <p class="tfp-di-transfer-result"><?php echo esc_html($last['message']); ?></p>
            <?php endif; ?>
        </div>
        <style>
            .tfp-di-transfer-card{max-width:760px;margin:22px 0 30px;padding:22px 24px;background:#fff;border:1px solid #dcdcde;border-radius:10px;box-shadow:0 1px 2px rgba(0,0,0,.03)}
            .tfp-di-transfer-card h2{margin:0 0 7px!important;padding:0!important;font-size:19px!important}
            .tfp-di-transfer-intro{margin:0 0 18px;color:#646970;font-size:13px}
            .tfp-di-transfer-current{display:flex;flex-direction:column;gap:5px;margin-bottom:18px;padding:13px 15px;background:#f6f7f7;border:1px solid #e5e7e7;border-radius:7px}
            .tfp-di-transfer-current span,.tfp-di-transfer-destination label{font-size:12px;font-weight:600;color:#50575e}
            .tfp-di-transfer-current strong{font-size:14px;color:#1d2327}
            .tfp-di-transfer-destination{max-width:520px;margin-bottom:15px}
            .tfp-di-transfer-destination label{display:block;margin-bottom:7px}
            .tfp-di-transfer-destination .select2-container{width:100%!important}
            .tfp-di-transfer-result{margin:14px 0 0;padding:10px 12px;background:#f0f6fc;border-left:3px solid #2271b1}
        </style>
        <?php
    }

    public static function handle_transfer_cohort_profile_update($user_id) {
        if (empty($_POST['tfp_di_transfer_cohort_submit'])) return;
        if (!current_user_can('manage_options')) return;
        check_admin_referer('tfp_di_transfer_cohort_' . absint($user_id), 'tfp_di_transfer_cohort_nonce');

        $user_id = absint($user_id);
        $new_cohort_id = absint($_POST['tfp_di_transfer_cohort_id'] ?? 0);
        $new_cohort = get_post($new_cohort_id);
        if (!$user_id || !$new_cohort || $new_cohort->post_type !== 'tfp_cohort' || $new_cohort->post_status !== 'publish' || self::cohort_is_ended($new_cohort_id)) {
            update_user_meta($user_id, '_tfp_di_last_cohort_transfer', array('message' => __('Transfer failed: select a valid active cohort.', 'tfp-discord-integration')));
            return;
        }

        $course_id = absint(get_post_meta($new_cohort_id, '_related_course', true));
        $active_courses = self::active_course_ids($user_id);
        if (!$course_id || !in_array($course_id, $active_courses, true)) {
            update_user_meta($user_id, '_tfp_di_last_cohort_transfer', array('message' => __('Transfer failed: the student must have active access to the destination cohort course.', 'tfp-discord-integration')));
            return;
        }

        $old_cohort_id = absint(get_user_meta($user_id, 'tfp_cohort_choice', true));
        if ($old_cohort_id === $new_cohort_id) {
            update_user_meta($user_id, '_tfp_di_last_cohort_transfer', array('message' => __('The student is already assigned to this cohort.', 'tfp-discord-integration')));
            return;
        }

        self::$suppress_cohort_meta_sync = true;
        update_user_meta($user_id, 'tfp_cohort_choice', $new_cohort_id);
        self::$suppress_cohort_meta_sync = false;
        if (function_exists('tfp_cohort_flush_seats_cache')) {
            if ($old_cohort_id) tfp_cohort_flush_seats_cache($old_cohort_id);
            tfp_cohort_flush_seats_cache($new_cohort_id);
        }

        $sync = self::sync_user($user_id, 'cohort_transfer');
        $discord_status = is_wp_error($sync) ? 'pending' : ($sync['status'] ?? 'synced');
        $message = is_wp_error($sync)
            ? sprintf(__('WordPress cohort assignment updated, but Discord sync needs attention: %s', 'tfp-discord-integration'), $sync->get_error_message())
            : __('Cohort transfer saved. Old cohort role/access was removed where configured, and the new cohort role was assigned where Discord is linked.', 'tfp-discord-integration');

        update_user_meta($user_id, '_tfp_di_last_cohort_transfer', array(
            'from' => $old_cohort_id,
            'to' => $new_cohort_id,
            'date' => current_time('mysql', true),
            'discord_status' => $discord_status,
            'message' => $message,
        ));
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
        // Course roles are additive: retain mapped roles for active and completed programmes.
        $retained_course_ids = array_values(array_unique(array_merge($active_course_ids, self::completed_course_ids($user_id))));
        $target_course_ids = self::course_role_ids_for_courses($retained_course_ids);
        $course_role_ids = array_values(array_unique(array_map('strval', array_values(self::course_role_map()))));

        // A student can hold only the role for their current active cohort.
        // A completed or ended cohort is excluded; the corresponding role is revoked.
        $target_cohort_id = self::active_cohort_id_for_user($user_id, $active_course_ids);
        $target_cohort_role = $target_cohort_id ? self::cohort_role_id($target_cohort_id) : '';
        $all_cohort_role_ids = array_values(array_unique(array_map('strval', array_values(self::cohort_role_map()))));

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

        // Remove old/ended cohort roles before assigning the current cohort role.
        foreach ($all_cohort_role_ids as $cohort_role_id) {
            if ($cohort_role_id === '' || $cohort_role_id === $target_cohort_role || in_array($cohort_role_id, $target_static_ids, true) || in_array($cohort_role_id, $course_role_ids, true)) continue;
            $response = wp_remote_request($base . '/roles/' . rawurlencode($cohort_role_id), array(
                'method' => 'DELETE',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) return new WP_Error('tfp_di_cohort_role_remove_failed', $response->get_error_message());
            $code = (int) wp_remote_retrieve_response_code($response);
            if (!in_array($code, array(204, 404), true)) {
                return new WP_Error('tfp_di_cohort_role_remove_failed', 'Discord returned HTTP ' . $code . ' while removing an old cohort role.');
            }
            $results['removed'][] = 'cohort:' . $cohort_role_id;
        }

        if ($target_cohort_role !== '' && !in_array($target_cohort_role, $target_static_ids, true) && !in_array($target_cohort_role, $target_course_ids, true)) {
            $response = wp_remote_request($base . '/roles/' . rawurlencode($target_cohort_role), array(
                'method' => 'PUT',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) return new WP_Error('tfp_di_cohort_role_assign_failed', $response->get_error_message());
            if ((int) wp_remote_retrieve_response_code($response) !== 204) {
                return new WP_Error('tfp_di_cohort_role_assign_failed', 'Discord could not assign the current cohort role.');
            }
            $results['cohort_role'] = 'assigned';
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

        // Reconcile mapped course roles: remove managed course roles that are
        // no longer required, while retaining roles for active or completed
        // courses. Never remove an ID that is also serving a target static or
        // current cohort role.
        foreach ($course_role_ids as $role_id) {
            if ($role_id === ''
                || in_array($role_id, $target_course_ids, true)
                || in_array($role_id, $target_static_ids, true)
                || $role_id === $target_cohort_role
            ) {
                continue;
            }

            $response = wp_remote_request($base . '/roles/' . rawurlencode($role_id), array(
                'method' => 'DELETE',
                'timeout' => 20,
                'headers' => $headers,
            ));
            if (is_wp_error($response)) {
                return new WP_Error('tfp_di_course_role_remove_failed', $response->get_error_message());
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if (!in_array($code, array(204, 404), true)) {
                return new WP_Error('tfp_di_course_role_remove_failed', 'Discord returned HTTP ' . $code . ' while removing an obsolete course-specific role.');
            }
            $results['removed'][] = 'course:' . $role_id;
        }

        // Assign mapped course roles required by active or completed courses.
        foreach ($target_course_ids as $role_id) {
            if (in_array($role_id, $target_static_ids, true) || $role_id === $target_cohort_role) continue;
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
            'cohort_id' => $target_cohort_id,
            'cohort_role_id' => $target_cohort_role,
            'results' => $results,
            'reason' => sanitize_key($reason),
        );
    }
}
