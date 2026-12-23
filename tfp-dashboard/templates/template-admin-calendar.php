<?php
/**
 * TFP Admin Dashboard — Calendar page template.
 * Loaded via template_redirect for /admin-calendar/.
 */
if (!defined('ABSPATH')) {
    exit;
}
if (!is_user_logged_in()) {
    auth_redirect();
}
if (!current_user_can('manage_options') && !current_user_can('administrator')) {
    wp_die(esc_html__('You do not have permission to access this page.', 'tfp-dashboard'), esc_html__('Access denied', 'tfp-dashboard'), ['response' => 403]);
}
show_admin_bar(false);
status_header(200);
nocache_headers();

if (!function_exists('tfp_admin_calendar_render')) {
    require_once dirname(__DIR__) . '/includes/admin/calendar.php';
}

$dash_url = defined('TFP_DASH_URL') ? TFP_DASH_URL : plugin_dir_url(dirname(__DIR__));
$dash_ver = defined('TFP_DASH_VERSION') ? TFP_DASH_VERSION : '1.0.0';
$admin_css_path = dirname(__DIR__) . '/assets/css/admin-dashboard.css';
$admin_js_path = dirname(__DIR__) . '/assets/js/admin-dashboard.js';
$cal_css_path = dirname(__DIR__) . '/assets/css/admin-calendar.css';
$cal_js_path = dirname(__DIR__) . '/assets/js/admin-calendar.js';
$admin_css_ver = file_exists($admin_css_path) ? (string) filemtime($admin_css_path) : $dash_ver;
$admin_js_ver = file_exists($admin_js_path) ? (string) filemtime($admin_js_path) : $dash_ver;
$cal_css_ver = file_exists($cal_css_path) ? (string) filemtime($cal_css_path) : $dash_ver;
$cal_js_ver = file_exists($cal_js_path) ? (string) filemtime($cal_js_path) : $dash_ver;

wp_enqueue_style('dashicons');
wp_enqueue_style('tfp-dashboard-base', $dash_url . 'assets/css/core.css', [], $dash_ver);
wp_enqueue_style('tfp-dashboard-core', $dash_url . 'assets/css/dashboard.css', ['tfp-dashboard-base'], $dash_ver);
wp_enqueue_style('tfp-dashboard-components', $dash_url . 'assets/css/components.css', ['tfp-dashboard-core'], $dash_ver);
wp_enqueue_style('tfp-admin-dashboard', $dash_url . 'assets/css/admin-dashboard.css', ['tfp-dashboard-components'], $admin_css_ver);
wp_enqueue_style('tfp-admin-calendar', $dash_url . 'assets/css/admin-calendar.css', ['tfp-admin-dashboard'], $cal_css_ver);
wp_enqueue_script('tfp-admin-dashboard', $dash_url . 'assets/js/admin-dashboard.js', [], $admin_js_ver, true);
wp_enqueue_script('tfp-admin-calendar', $dash_url . 'assets/js/admin-calendar.js', [], $cal_js_ver, true);
wp_localize_script('tfp-admin-calendar', 'tfpAdminCalendar', [
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'nonce' => wp_create_nonce('tfp_admin_calendar_nonce'),
]);
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class('tfp-admin-dashboard-view tfp-admin-calendar-view'); ?>>
<?php
wp_body_open();
if (function_exists('tfp_admin_calendar_render')) {
    tfp_admin_calendar_render();
} else {
    echo '<main style="padding:40px;font:16px sans-serif">' . esc_html__('Calendar renderer is not loaded. Please check the TFP Dashboard plugin files.', 'tfp-dashboard') . '</main>';
}
wp_footer();
?>
</body>
</html>
