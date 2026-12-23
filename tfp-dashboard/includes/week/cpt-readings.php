<?php
if (!defined('ABSPATH')) exit;

/**
 * Register the custom post type for Reading Passages.
 */
add_action('init', function () {
    $labels = [
        'name'               => _x('Reading Passages', 'post type general name', 'tfp-dashboard'),
        'singular_name'      => _x('Reading Passage', 'post type singular name', 'tfp-dashboard'),
        'menu_name'          => _x('Readings', 'admin menu', 'tfp-dashboard'),
        'name_admin_bar'     => _x('Reading Passage', 'add new on admin bar', 'tfp-dashboard'),
        'add_new'            => _x('Add New', 'reading passage', 'tfp-dashboard'),
        'add_new_item'       => __('Add New Reading Passage', 'tfp-dashboard'),
        'new_item'           => __('New Reading Passage', 'tfp-dashboard'),
        'edit_item'          => __('Edit Reading Passage', 'tfp-dashboard'),
        'view_item'          => __('View Reading Passage', 'tfp-dashboard'),
        'all_items'          => __('All Reading Passages', 'tfp-dashboard'),
        'search_items'       => __('Search Reading Passages', 'tfp-dashboard'),
        'not_found'          => __('No reading passages found.', 'tfp-dashboard'),
        'not_found_in_trash' => __('No reading passages found in Trash.', 'tfp-dashboard')
    ];

    $args = [
        'labels'             => $labels,
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'query_var'          => false,
        'rewrite'            => false,
        'capability_type'    => 'post',
        'has_archive'        => false,
        'hierarchical'       => true, // Allow manual ordering using page attributes
        'menu_position'      => 58,
        'menu_icon'          => 'dashicons-book-alt',
        'supports'           => ['title', 'editor', 'page-attributes'],
        'show_in_rest'       => true,
    ];

    register_post_type('tfp_reading', $args);
});

/**
 * Resolve the LearnDash course assigned to a lesson.
 */
function tfp_reading_get_lesson_course_id($lesson_id)
{
    $lesson_id = absint($lesson_id);
    if (!$lesson_id) {
        return 0;
    }

    if (function_exists('learndash_get_course_id')) {
        $course_id = absint(learndash_get_course_id($lesson_id));
        if ($course_id) {
            return $course_id;
        }
    }

    return absint(get_post_meta($lesson_id, 'course_id', true));
}

/**
 * Assignment box: select a Course first, then a Week (Lesson) in that course.
 * Existing _tfp_lesson_id assignments are used to preselect their course.
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'tfp_reading_lesson_metabox',
        __('Reading Assignment', 'tfp-dashboard'),
        'tfp_render_reading_lesson_metabox',
        'tfp_reading',
        'side',
        'high'
    );
});

function tfp_render_reading_lesson_metabox($post)
{
    wp_nonce_field('tfp_reading_lesson_nonce_action', 'tfp_reading_lesson_nonce');

    $selected_lesson = absint(get_post_meta($post->ID, '_tfp_lesson_id', true));
    $selected_course = absint(get_post_meta($post->ID, '_tfp_course_id', true));

    // Backward compatibility: derive the course from an existing week assignment.
    if (!$selected_course && $selected_lesson) {
        $selected_course = tfp_reading_get_lesson_course_id($selected_lesson);
    }

    $courses = get_posts([
        'post_type'      => 'sfwd-courses',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    $lessons = get_posts([
        'post_type'      => 'sfwd-lessons',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'orderby'        => 'menu_order title',
        'order'          => 'ASC',
    ]);
    ?>
    <p>
        <label for="tfp_course_id"><strong><?php esc_html_e('Select Course:', 'tfp-dashboard'); ?></strong></label>
        <select name="tfp_course_id" id="tfp_course_id" style="width:100%; margin-top:6px;">
            <option value=""><?php esc_html_e('— Select a Course —', 'tfp-dashboard'); ?></option>
            <?php foreach ($courses as $course) : ?>
                <option value="<?php echo esc_attr($course->ID); ?>" <?php selected($selected_course, $course->ID); ?>>
                    <?php echo esc_html(wp_strip_all_tags($course->post_title)); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>

    <p>
        <label for="tfp_lesson_id"><strong><?php esc_html_e('Select Week (Lesson):', 'tfp-dashboard'); ?></strong></label>
        <select name="tfp_lesson_id" id="tfp_lesson_id" style="width:100%; margin-top:6px;" <?php disabled(!$selected_course); ?>>
            <option value=""><?php esc_html_e('— Select a Week —', 'tfp-dashboard'); ?></option>
            <?php foreach ($lessons as $lesson) :
                $lesson_course_id = tfp_reading_get_lesson_course_id($lesson->ID);
                if (!$lesson_course_id) {
                    continue;
                }
            ?>
                <option
                    value="<?php echo esc_attr($lesson->ID); ?>"
                    data-course-id="<?php echo esc_attr($lesson_course_id); ?>"
                    <?php selected($selected_lesson, $lesson->ID); ?>
                >
                    <?php echo esc_html(wp_strip_all_tags($lesson->post_title)); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <span class="description" style="display:block; margin-top:6px;">
            <?php esc_html_e('Choose a course first. The Week dropdown will show only lessons from that course.', 'tfp-dashboard'); ?>
        </span>
    </p>

    <script>
    (function () {
        var courseSelect = document.getElementById('tfp_course_id');
        var weekSelect = document.getElementById('tfp_lesson_id');
        if (!courseSelect || !weekSelect) return;

        var weekOptions = Array.prototype.slice.call(weekSelect.options);

        function filterWeeks() {
            var courseId = courseSelect.value;
            var currentValue = weekSelect.value;

            weekOptions.forEach(function (option, index) {
                if (index === 0) {
                    option.hidden = false;
                    option.disabled = false;
                    return;
                }

                var matchesCourse = courseId && option.getAttribute('data-course-id') === courseId;
                option.hidden = !matchesCourse;
                option.disabled = !matchesCourse;
            });

            if (!courseId || !weekSelect.options[weekSelect.selectedIndex] ||
                weekSelect.options[weekSelect.selectedIndex].disabled) {
                weekSelect.value = '';
            }
            weekSelect.disabled = !courseId;

            // Keep the current selection only when it belongs to the chosen course.
            if (currentValue && courseId) {
                var selectedOption = weekOptions.find(function (option) {
                    return option.value === currentValue &&
                        option.getAttribute('data-course-id') === courseId;
                });
                if (selectedOption) {
                    weekSelect.value = currentValue;
                }
            }
        }

        courseSelect.addEventListener('change', function () {
            weekSelect.value = '';
            filterWeeks();
        });

        filterWeeks();
    })();
    </script>
    <?php
}

add_action('save_post_tfp_reading', function ($post_id) {
    if (
        !isset($_POST['tfp_reading_lesson_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tfp_reading_lesson_nonce'])), 'tfp_reading_lesson_nonce_action')
    ) {
        return;
    }

    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (!isset($_POST['tfp_course_id'], $_POST['tfp_lesson_id'])) {
        return;
    }

    $course_id = absint($_POST['tfp_course_id']);
    $lesson_id = absint($_POST['tfp_lesson_id']);

    // Allow an explicit clear of both fields.
    if (!$course_id && !$lesson_id) {
        delete_post_meta($post_id, '_tfp_course_id');
        delete_post_meta($post_id, '_tfp_lesson_id');
        return;
    }

    $course = get_post($course_id);
    $lesson = get_post($lesson_id);

    if (
        !$course ||
        $course->post_type !== 'sfwd-courses' ||
        !$lesson ||
        $lesson->post_type !== 'sfwd-lessons' ||
        tfp_reading_get_lesson_course_id($lesson_id) !== $course_id
    ) {
        // Invalid or mismatched selections do not overwrite an existing assignment.
        return;
    }

    update_post_meta($post_id, '_tfp_course_id', $course_id);
    update_post_meta($post_id, '_tfp_lesson_id', $lesson_id);
});
