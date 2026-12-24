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
        if ($user_id && $course_id === self::DISCIPLE_COURSE_ID) {
            update_user_meta($user_id, 'tfp_di_58_week_completed', '1');
            self::sync_user($user_id, 'course_completed');
        }
    }

    public static function course_access_updated($user_id, $course_id, $access_list = array(), $remove = false) {
        $user_id = absint($user_id);
        $course_id = absint($course_id);
        if ($user_id && $course_id === self::DISCIPLE_COURSE_ID) {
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

    private static function target_role($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return '';

        // Facilitators are identified by the existing TFP WordPress role.
        if (in_array('group_leader', (array) $user->roles, true)) {
            return 'facilitator';
        }

        $course_id = function_exists('tfp_ld_get_program_course_id')
            ? (int) tfp_ld_get_program_course_id($user_id)
            : (int) get_user_meta($user_id, 'tfp_program_choice', true);

        if ($course_id !== self::DISCIPLE_COURSE_ID) return '';

        $completed = get_user_meta($user_id, 'tfp_di_58_week_completed', true) === '1';
        if (!$completed && function_exists('learndash_is_course_complete')) {
            $completed = (bool) learndash_is_course_complete($user_id, self::DISCIPLE_COURSE_ID);
        }
        if ($completed) return 'alumni';

        if (function_exists('tfp_billing_user_has_paid') && !tfp_billing_user_has_paid($user_id)) {
            return '';
        }
        if (function_exists('sfwd_lms_has_access') && !sfwd_lms_has_access(self::DISCIPLE_COURSE_ID, $user_id)) {
            return '';
        }
        return 'disciple';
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
