<?php
/** Secure CSV import helpers for LearnDash courses. */
if (!defined('ABSPATH')) exit;

add_action('admin_post_tfp_course_csv_import', 'tfp_admin_course_csv_import');
add_action('admin_post_tfp_course_csv_template', 'tfp_admin_course_csv_template');
add_action('wp_enqueue_scripts', 'tfp_admin_course_csv_add_page_assets');
add_action('wp_footer', 'tfp_admin_course_csv_add_page_button', 5);

function tfp_admin_course_csv_is_add_page() {
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    return is_page('admin-course-add') || basename($path) === 'admin-course-add';
}

function tfp_admin_course_csv_add_page_assets() {
    if (!tfp_admin_course_csv_is_add_page() || !current_user_can('manage_options')) return;
    $url = defined('TFP_DASH_URL') ? TFP_DASH_URL : plugins_url('/', dirname(__DIR__, 2) . '/tfp-dashboard.php');
    $assets = dirname(__DIR__, 2) . '/assets/';
    wp_enqueue_style('tfp-admin-add-user-modal', $url . 'assets/css/admin-add-user-modal.css', [], file_exists($assets . 'css/admin-add-user-modal.css') ? (string) filemtime($assets . 'css/admin-add-user-modal.css') : '1.0.0');
    wp_enqueue_style('tfp-admin-course-csv-launcher', $url . 'assets/css/admin-course-csv-modal.css', ['tfp-admin-add-user-modal'], file_exists($assets . 'css/admin-course-csv-modal.css') ? (string) filemtime($assets . 'css/admin-course-csv-modal.css') : '1.0.0');
    wp_enqueue_script('tfp-admin-course-csv-modal', $url . 'assets/js/admin-course-csv-modal.js', [], file_exists($assets . 'js/admin-course-csv-modal.js') ? (string) filemtime($assets . 'js/admin-course-csv-modal.js') : '1.0.0', true);
}

function tfp_admin_course_csv_add_page_button() {
    if (!tfp_admin_course_csv_is_add_page() || !current_user_can('manage_options')) return;
    ob_start();
    ?>
    <div class="tfp-course-csv-launcher"><button type="button" class="tfp-course-csv-launch-button" data-course-csv-open aria-haspopup="dialog" aria-controls="tfp-course-csv-modal"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5h14v-5"/></svg><span><?php esc_html_e('Import Courses from CSV', 'tfp-dashboard'); ?></span></button></div>
    <div class="tfp-admin-add-user-modal" id="tfp-course-csv-modal" data-course-csv-modal aria-hidden="true">
        <div class="tfp-admin-add-user-backdrop" data-course-csv-close aria-hidden="true"></div>
        <section class="tfp-admin-add-user-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-course-csv-title" tabindex="-1">
            <button type="button" class="tfp-admin-add-user-close" data-course-csv-close aria-label="<?php esc_attr_e('Close import dialog', 'tfp-dashboard'); ?>">×</button>
            <div class="tfp-add-user-content">
                <section class="tfp-add-user-section">
                    <div class="tfp-add-user-section-heading"><h2 id="tfp-course-csv-title"><?php esc_html_e('Import Courses from CSV', 'tfp-dashboard'); ?></h2><p><?php esc_html_e('Upload your course list to add multiple courses at once.', 'tfp-dashboard'); ?></p></div>
                </section>
                <?php tfp_admin_course_csv_import_form('course-add'); ?>
            </div>
        </section>
    </div>
    <?php
    $modal = ob_get_clean();
    $notice = '';
    if (isset($_GET['course_csv_created'], $_GET['course_csv_skipped'], $_GET['course_csv_errors'])) {
        $notice = sprintf('<p class="tfp-course-csv-result"><strong>%s</strong> %s · %s · %s</p>', esc_html__('CSV import complete:', 'tfp-dashboard'), esc_html(sprintf(_n('%d course created', '%d courses created', absint($_GET['course_csv_created']), 'tfp-dashboard'), absint($_GET['course_csv_created']))), esc_html(sprintf(_n('%d duplicate skipped', '%d duplicates skipped', absint($_GET['course_csv_skipped']), 'tfp-dashboard'), absint($_GET['course_csv_skipped']))), esc_html(sprintf(_n('%d row error', '%d row errors', absint($_GET['course_csv_errors']), 'tfp-dashboard'), absint($_GET['course_csv_errors']))));
    }
    echo $notice . $modal;
}

function tfp_admin_course_csv_template() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'tfp-dashboard'), '', ['response' => 403]);
    check_admin_referer('tfp_course_csv_template');
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="course-import-template.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['title', 'description', 'status', 'category', 'weeks']);
    fputcsv($out, ['Example course', 'Course description', 'draft', 'Existing category name', '8']);
    fclose($out);
    exit;
}

function tfp_admin_course_csv_import() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'tfp-dashboard'), '', ['response' => 403]);
    check_admin_referer('tfp_course_csv_import');
    $counts = ['created' => 0, 'skipped' => 0, 'errors' => 0];
    if (!post_type_exists('sfwd-courses') || empty($_FILES['course_csv']['tmp_name'])) {
        $counts['errors']++;
    } else {
        $file = $_FILES['course_csv'];
        if (!empty($file['error']) || !is_uploaded_file($file['tmp_name']) || strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION)) !== 'csv' || (int) $file['size'] > 5 * MB_IN_BYTES) {
            $counts['errors']++;
        } else {
            $handle = fopen($file['tmp_name'], 'r');
            $header = $handle ? fgetcsv($handle, 1048576, ',') : false;
            if (!$header || !is_array($header)) {
                $counts['errors']++;
            } else {
                $header = array_map(static function ($value) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value))); }, $header);
                $title_index = array_search('title', $header, true);
                if ($title_index === false) $title_index = array_search('course_title', $header, true);
                if ($title_index === false) {
                    $counts['errors']++;
                } else {
                    while (($cells = fgetcsv($handle, 1048576, ',')) !== false) {
                        if (!is_array($cells) || (count($cells) === 1 && trim((string) $cells[0]) === '')) continue;
                        $cell = static function ($key) use ($header, $cells) { $i = array_search($key, $header, true); return $i === false ? '' : trim((string) ($cells[$i] ?? '')); };
                        $title = sanitize_text_field($cells[$title_index] ?? '');
                        if ($title === '') { $counts['errors']++; continue; }
                        $duplicate = get_posts(['post_type' => 'sfwd-courses', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'title' => $title, 'posts_per_page' => 1, 'fields' => 'ids']);
                        if ($duplicate) { $counts['skipped']++; continue; }
                        $status = strtolower($cell('status'));
                        if (!in_array($status, ['draft', 'publish'], true)) $status = 'draft';
                        $post_id = wp_insert_post(['post_type' => 'sfwd-courses', 'post_title' => $title, 'post_content' => wp_kses_post($cell('description')), 'post_status' => $status], true);
                        if (is_wp_error($post_id)) { $counts['errors']++; continue; }
                        $category = sanitize_text_field($cell('category'));
                        if ($category !== '' && taxonomy_exists('ld_course_category')) {
                            $term = term_exists($category, 'ld_course_category');
                            if ($term) wp_set_object_terms($post_id, [(int) (is_array($term) ? $term['term_id'] : $term)], 'ld_course_category', false);
                        }
                        $weeks = absint($cell('weeks'));
                        if ($weeks > 0) update_post_meta($post_id, 'tfp_total_weeks', $weeks);
                        $counts['created']++;
                    }
                }
            }
            if ($handle) fclose($handle);
        }
    }
    $return_to = !empty($_POST['return_to']) ? sanitize_key(wp_unslash($_POST['return_to'])) : 'courses';
    if ($return_to === 'course-add') $target = home_url('/admin-course-add/');
    elseif ($return_to === 'curriculum' && function_exists('tfp_admin_curriculum_courses_page_url')) $target = tfp_admin_curriculum_courses_page_url();
    else $target = function_exists('tfp_admin_courses_page_url') ? tfp_admin_courses_page_url() : admin_url();
    wp_safe_redirect(add_query_arg(['course_csv_created' => $counts['created'], 'course_csv_skipped' => $counts['skipped'], 'course_csv_errors' => $counts['errors']], $target));
    exit;
}

function tfp_admin_course_csv_import_form($return_to = 'courses') {
    $template_url = wp_nonce_url(admin_url('admin-post.php?action=tfp_course_csv_template'), 'tfp_course_csv_template');
    ?>
    <form class="tfp-course-csv-form" data-tfp-add-user-form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
        <input type="hidden" name="action" value="tfp_course_csv_import">
        <input type="hidden" name="return_to" value="<?php echo esc_attr($return_to); ?>">
        <?php wp_nonce_field('tfp_course_csv_import'); ?>
        <div class="tfp-admin-add-user-field is-full">
            <label for="tfp-course-csv-file"><?php esc_html_e('CSV File', 'tfp-dashboard'); ?></label>
            <input id="tfp-course-csv-file" type="file" name="course_csv" accept=".csv,text/csv" required>
        </div>
        <p class="tfp-admin-add-user-help"><?php esc_html_e('CSV columns: title (required), description, status (draft or publish), category (existing category name), and weeks. Duplicate course titles are skipped; new courses default to draft.', 'tfp-dashboard'); ?> <a href="<?php echo esc_url($template_url); ?>"><?php esc_html_e('Download CSV template', 'tfp-dashboard'); ?></a></p>
        <div class="tfp-admin-add-user-actions">
            <button type="submit" class="tfp-admin-add-user-submit"><?php esc_html_e('Import Courses', 'tfp-dashboard'); ?></button>
        </div>
    </form>
    <?php
}
