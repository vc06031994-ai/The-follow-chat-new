<?php
/** Admin Dashboard document library and document editing/assignment actions. */
if (!defined('ABSPATH')) exit;

function tfp_admin_documents_url() {
    return home_url('/admin-documents/');
}

function tfp_admin_documents_save_icon_markup() {
    return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 21H6.19691C5.07899 21 4.5192 21 4.0918 20.7822C3.71547 20.5905 3.40973 20.2837 3.21799 19.9074C3 19.4796 3 18.9203 3 17.8002V6.2002C3 5.08009 3 4.51962 3.21799 4.0918C3.40973 3.71547 3.71547 3.40973 4.0918 3.21799C4.51962 3 5.08009 3 6.2002 3H15.075C15.5998 3 15.8625 3 16.1073 3.06287C16.3242 3.11858 16.5303 3.21 16.7168 3.33398C16.9242 3.47181 17.0969 3.66374 17.4377 4.04241L20.1929 7.10378C20.487 7.43055 20.6366 7.59674 20.7432 7.78595C20.8393 7.95652 20.9095 8.14 20.9521 8.33105C21 8.54521 21 8.77072 21 9.21955V17.8031C21 18.921 21 19.4806 20.7822 19.908C20.5905 20.2843 20.2837 20.5905 19.9074 20.7822C19.48 21 18.921 21 17.8031 21L17 21.0002L7 21ZM17 21.0002V17.1969C17 16.079 17 15.5192 16.7822 15.0918C16.5905 14.7155 16.2837 14.4097 15.9074 14.218C15.4796 14 14.9203 14 13.8002 14H10.2002C9.08009 14 8.51962 14 8.0918 14.218C7.71547 14.4097 7.40973 14.7155 7.21799 15.0918C7 15.5196 7 16.0801 7 17.2002V21M15 7H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

function tfp_admin_documents_role_labels() {
    return [
        'all' => __('All Users', 'tfp-dashboard'),
        'subscriber' => __('Disciple', 'tfp-dashboard'),
        'administrator' => __('Admin', 'tfp-dashboard'),
        'group_leader' => __('Facilitator', 'tfp-dashboard'),
        'facilitator' => __('Facilitator', 'tfp-dashboard'),
        'accountant' => __('Accountant', 'tfp-dashboard'),
        'editor' => __('Editor', 'tfp-dashboard'),
        'course_12' => __('12 WKS COURSE', 'tfp-dashboard'),
        'course_58' => __('58 WKS COURSE', 'tfp-dashboard'),
    ];
}

function tfp_admin_documents_get_rows() {
    $posts = get_posts([
        'post_type' => 'tfp_student_document',
        'post_status' => ['publish', 'private', 'draft'],
        'posts_per_page' => 200,
        'orderby' => 'date',
        'order' => 'DESC',
    ]);
    $rows = [];
    foreach ($posts as $post) {
        $roles = get_post_meta($post->ID, '_tfp_assigned_roles', true);
        $roles = is_array($roles) ? $roles : [];
        $user_id = absint(get_post_meta($post->ID, '_user_id', true));
        if (!$roles && $user_id) {
            $user = get_userdata($user_id);
            $roles = $user ? (array) $user->roles : [];
        }
        $date = get_post_meta($post->ID, '_date_issued', true) ?: get_post_field('post_date', $post->ID);
        $rows[] = [
            'id' => (int) $post->ID,
            'title' => get_the_title($post),
            'type' => (string) get_post_meta($post->ID, '_type', true) ?: 'Agreement',
            'date' => $date,
            'status' => (string) get_post_meta($post->ID, '_status', true) ?: 'active',
            'roles' => array_values(array_unique($roles)),
            'url' => (string) get_post_meta($post->ID, '_document_url', true),
            'edit_url' => get_edit_post_link($post->ID, 'raw'),
        ];
    }
    return $rows;
}

function tfp_admin_documents_render_content() {
    $rows = tfp_admin_documents_get_rows();
    $tab = isset($_GET['doc_tab']) ? sanitize_key(wp_unslash($_GET['doc_tab'])) : 'all';
    $tabs = ['all' => __('All', 'tfp-dashboard'), 'agreements' => __('Agreements', 'tfp-dashboard'), 'certificates' => __('Certificates', 'tfp-dashboard'), 'receipts' => __('Receipts', 'tfp-dashboard')];
    if (!isset($tabs[$tab])) $tab = 'all';
    $filters = ['agreements' => 'agreement', 'certificates' => 'certificate', 'receipts' => 'receipt'];
    $visible_rows = array_values(array_filter($rows, function ($row) use ($tab, $filters) {
        return $tab === 'all' || stripos($row['type'], $filters[$tab]) !== false;
    }));
    $selected_id = isset($_GET['document_id']) ? absint($_GET['document_id']) : (!empty($visible_rows) ? $visible_rows[0]['id'] : 0);
    $selected = null;
    foreach ($rows as $row) {
        if ($row['id'] === $selected_id) { $selected = $row; break; }
    }
    $role_labels = tfp_admin_documents_role_labels();
    ?>
    <div class="tfp-admin-documents-page">
        <div class="tfp-admin-breadcrumb"><a href="<?php echo esc_url(tfp_admin_dashboard_page_url()); ?>"><?php esc_html_e('Admin', 'tfp-dashboard'); ?></a><b>/</b><strong><?php esc_html_e('Documents', 'tfp-dashboard'); ?></strong></div>
        <header class="tfp-admin-documents-heading"><h1><?php esc_html_e('Documents', 'tfp-dashboard'); ?></h1><p><?php esc_html_e('Assign documents to multiple categories or to everyone. Certificates can be assigned to course types.', 'tfp-dashboard'); ?></p></header>
        <nav class="tfp-admin-documents-tabs" aria-label="<?php esc_attr_e('Document categories', 'tfp-dashboard'); ?>">
            <?php foreach ($tabs as $key => $label) : ?><a class="<?php echo $tab === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('doc_tab', $key, tfp_admin_documents_url())); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?>
        </nav>
        <section class="tfp-admin-documents-table-panel">
            <h2><?php echo esc_html($tab === 'all' ? __('My Agreements', 'tfp-dashboard') : $tabs[$tab]); ?></h2>
            <div class="tfp-admin-documents-table-wrap" data-documents-scroll>
                <table class="tfp-admin-documents-table"><thead><tr><th><?php esc_html_e('Document', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Type', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Date', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Status', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Assigned', 'tfp-dashboard'); ?></th><th><?php esc_html_e('Actions', 'tfp-dashboard'); ?></th></tr></thead><tbody>
                <?php foreach ($visible_rows as $row) : $date_label = $row['date'] ? wp_date('Y-m-d', strtotime($row['date'])) : '—'; ?>
                    <tr>
                        <td><strong><?php echo esc_html($row['title']); ?></strong></td>
                        <td><?php echo esc_html($row['type']); ?></td>
                        <td><?php echo esc_html($date_label); ?></td>
                        <td><span class="tfp-admin-document-status"><?php echo esc_html(ucfirst(str_replace('_', ' ', $row['status']))); ?></span></td>
                        <td><div class="tfp-admin-document-chips" data-document-assigned-list><?php foreach ($row['roles'] as $role) : ?><span><?php echo esc_html($role_labels[$role] ?? ucfirst(str_replace('_', ' ', $role))); ?></span><?php endforeach; ?><?php if (!$row['roles']) : ?><span class="is-empty">—</span><?php endif; ?></div></td>
                        <td><div class="tfp-admin-document-actions">
                            <button type="button" class="tfp-admin-document-btn" data-view-document data-document-id="<?php echo esc_attr($row['id']); ?>" data-document-title="<?php echo esc_attr($row['title']); ?>" data-document-type="<?php echo esc_attr($row['type']); ?>" data-document-date="<?php echo esc_attr($date_label); ?>" data-document-status="<?php echo esc_attr($row['status']); ?>" data-document-url="<?php echo esc_attr($row['url']); ?>" data-document-roles="<?php echo esc_attr(implode(',', $row['roles'])); ?>"><?php esc_html_e('View', 'tfp-dashboard'); ?></button>
                            <button type="button" class="tfp-admin-document-btn" data-edit-document data-document-id="<?php echo esc_attr($row['id']); ?>" data-document-title="<?php echo esc_attr($row['title']); ?>" data-document-type="<?php echo esc_attr($row['type']); ?>" data-document-date="<?php echo esc_attr($date_label); ?>" data-document-status="<?php echo esc_attr($row['status']); ?>" data-document-url="<?php echo esc_attr($row['url']); ?>"><?php esc_html_e('Edit', 'tfp-dashboard'); ?></button>
                            <button type="button" class="tfp-admin-document-assign" data-document-id="<?php echo esc_attr($row['id']); ?>" data-document-title="<?php echo esc_attr($row['title']); ?>" data-document-date="<?php echo esc_attr($date_label); ?>" data-document-roles="<?php echo esc_attr(implode(',', $row['roles'])); ?>"><?php esc_html_e('Assign', 'tfp-dashboard'); ?></button>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visible_rows) : ?><tr><td colspan="6" class="tfp-admin-documents-empty"><?php esc_html_e('No documents found in this category.', 'tfp-dashboard'); ?></td></tr><?php endif; ?>
                </tbody></table>
            </div>
        </section>


        <?php if ($selected) : $selected_date = $selected['date'] ? wp_date('Y-m-d', strtotime($selected['date'])) : ''; ?>
            <section class="tfp-admin-document-preview">
                <header><div><h2><?php echo esc_html($selected['title']); ?></h2><small><?php echo esc_html($selected_date); ?></small></div><a class="tfp-admin-document-btn" href="<?php echo esc_url(add_query_arg('doc_tab', $tab, tfp_admin_documents_url())); ?>"><?php esc_html_e('Close', 'tfp-dashboard'); ?></a></header>
                <div class="tfp-admin-document-preview-grid">
                    <div><h3><?php esc_html_e('Preview', 'tfp-dashboard'); ?></h3><?php if ($selected['url']) : ?><iframe title="<?php echo esc_attr($selected['title']); ?>" src="<?php echo esc_url($selected['url']); ?>"></iframe><?php else : ?><div class="tfp-admin-document-file-preview"><?php echo esc_html($selected['title']); ?></div><?php endif; ?><p><strong><?php esc_html_e('Assigned', 'tfp-dashboard'); ?></strong></p><div class="tfp-admin-document-chips" data-preview-assigned-list><?php foreach ($selected['roles'] as $role) : ?><span><?php echo esc_html($role_labels[$role] ?? ucfirst(str_replace('_', ' ', $role))); ?></span><?php endforeach; ?><?php if (!$selected['roles']) : ?><span class="is-empty">—</span><?php endif; ?></div></div>
                    <div class="tfp-admin-document-metadata"><h3><?php esc_html_e('Metadata', 'tfp-dashboard'); ?></h3><strong><?php esc_html_e('Type', 'tfp-dashboard'); ?></strong><small data-preview-type><?php echo esc_html($selected['type']); ?></small><strong><?php esc_html_e('Status', 'tfp-dashboard'); ?></strong><small data-preview-status><?php echo esc_html(ucfirst(str_replace('_', ' ', $selected['status']))); ?></small><div class="tfp-admin-document-preview-actions"><?php if ($selected['url']) : ?><a class="tfp-admin-document-btn tfp-admin-document-download" href="<?php echo esc_url($selected['url']); ?>" target="_blank" rel="noopener"><img class="tfp-admin-download-icon" src="https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Download_Package.png" alt="" aria-hidden="true"><?php esc_html_e('Download', 'tfp-dashboard'); ?></a><?php endif; ?><button type="button" class="tfp-admin-document-btn" data-document-id="<?php echo esc_attr($selected['id']); ?>" data-document-title="<?php echo esc_attr($selected['title']); ?>" data-document-date="<?php echo esc_attr($selected_date); ?>" data-document-roles="<?php echo esc_attr(implode(',', $selected['roles'])); ?>" data-open-document-assignment><?php esc_html_e('Manage assignment', 'tfp-dashboard'); ?></button></div></div>
                </div>
            </section>
        <?php endif; ?>

        <div class="tfp-admin-document-modal" data-document-modal aria-hidden="true"><div class="tfp-admin-document-modal-backdrop" data-close-document-modal></div><section class="tfp-admin-document-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-admin-document-modal-title"><header><div><h2 id="tfp-admin-document-modal-title"></h2><small data-modal-date></small></div><button type="button" data-close-document-modal><?php esc_html_e('Close', 'tfp-dashboard'); ?></button></header><div class="tfp-admin-document-modal-content"><div><h3><?php esc_html_e('Assign to (select one or more)', 'tfp-dashboard'); ?></h3><div class="tfp-admin-document-modal-all"><button type="button" data-assignment-role="all"><?php esc_html_e('All Users', 'tfp-dashboard'); ?></button><small><?php esc_html_e('Assign to everyone on the platform', 'tfp-dashboard'); ?></small></div><div class="tfp-admin-document-modal-roles"><?php foreach (['subscriber' => 'Disciple', 'group_leader' => 'Facilitator', 'accountant' => 'Accountant', 'editor' => 'Editor', 'administrator' => 'Admin'] as $role => $name) : ?><button type="button" data-assignment-role="<?php echo esc_attr($role); ?>"><?php echo esc_html($name); ?></button><?php endforeach; ?></div><div class="tfp-admin-document-modal-actions"><button type="button" data-clear-document-roles><?php esc_html_e('Clear', 'tfp-dashboard'); ?></button><button type="button" class="is-save" data-save-document-roles><span class="tfp-admin-save-icon" aria-hidden="true"><?php echo tfp_admin_documents_save_icon_markup(); ?></span><?php esc_html_e('Save', 'tfp-dashboard'); ?></button></div><p data-document-save-message aria-live="polite"></p></div><aside><h3><?php esc_html_e('Current assignments', 'tfp-dashboard'); ?></h3><div class="tfp-admin-document-modal-chips" data-document-current-chips></div><p><?php esc_html_e('Tip: use “All Users” for platform-wide docs (e.g., NDA).', 'tfp-dashboard'); ?></p></aside></div></section></div>

        <div class="tfp-admin-document-view-modal" data-document-view-modal aria-hidden="true">
            <div class="tfp-admin-document-view-backdrop" data-close-view-modal></div>
            <section role="dialog" aria-modal="true" aria-labelledby="tfp-document-view-title">
                <header><div><h2 id="tfp-document-view-title" data-view-title></h2><small data-view-date></small></div><button type="button" data-close-view-modal><?php esc_html_e('Close', 'tfp-dashboard'); ?></button></header>
                <div class="tfp-admin-document-view-grid">
                    <div class="tfp-admin-document-view-preview"><h3><?php esc_html_e('Preview', 'tfp-dashboard'); ?></h3><div data-view-preview><div class="tfp-admin-document-view-file"></div></div><p><strong><?php esc_html_e('Assigned', 'tfp-dashboard'); ?></strong></p><div class="tfp-admin-document-chips" data-view-assigned></div></div>
                    <aside class="tfp-admin-document-view-metadata"><h3><?php esc_html_e('Metadata', 'tfp-dashboard'); ?></h3><strong><?php esc_html_e('Type', 'tfp-dashboard'); ?></strong><small data-view-type></small><strong><?php esc_html_e('Status', 'tfp-dashboard'); ?></strong><small data-view-status></small><div class="tfp-admin-document-view-actions"><a class="tfp-admin-document-btn" data-view-download target="_blank" rel="noopener" hidden><img class="tfp-admin-download-icon" src="https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Download_Package.png" alt="" aria-hidden="true"><?php esc_html_e('Download', 'tfp-dashboard'); ?></a><button type="button" class="tfp-admin-document-btn" data-open-view-assignment><?php esc_html_e('Manage assignment', 'tfp-dashboard'); ?></button></div></aside>
                </div>
            </section>
        </div>

        <div class="tfp-admin-document-edit-modal" data-document-edit-modal aria-hidden="true">
            <div class="tfp-admin-document-edit-backdrop" data-close-edit-modal></div>
            <section role="dialog" aria-modal="true" aria-labelledby="tfp-document-edit-title">
                <header>
                    <div><h2 id="tfp-document-edit-title"></h2><p data-edit-date></p></div>
                    <button type="button" data-close-edit-modal><?php esc_html_e('Close', 'tfp-dashboard'); ?></button>
                </header>
                <form data-document-edit-form enctype="multipart/form-data">
                    <input type="hidden" name="document_id">
                    <div class="tfp-admin-document-edit-main">
                        <label><?php esc_html_e('Document name', 'tfp-dashboard'); ?><input name="title" type="text" required></label>
                        <label><?php esc_html_e('Status', 'tfp-dashboard'); ?><select name="status"><?php foreach (tfp_student_document_statuses() as $status_key => $status_label) : ?><option value="<?php echo esc_attr($status_key); ?>"><?php echo esc_html($status_label); ?></option><?php endforeach; ?></select></label>
                        <div class="tfp-admin-document-edit-actions"><button type="button" class="tfp-admin-document-btn" data-close-edit-modal><?php esc_html_e('Cancel', 'tfp-dashboard'); ?></button><button type="submit" class="tfp-admin-document-save"><span class="tfp-admin-save-icon" aria-hidden="true"><?php echo tfp_admin_documents_save_icon_markup(); ?></span><?php esc_html_e('Save changes', 'tfp-dashboard'); ?></button></div>
                        <p class="tfp-admin-document-edit-message" data-edit-message aria-live="polite"></p>
                    </div>
                    <div class="tfp-admin-document-edit-file">
                        <h3><?php esc_html_e('File', 'tfp-dashboard'); ?></h3>
                        <div class="tfp-admin-document-edit-file-preview" data-edit-file-preview><?php esc_html_e('No file attached', 'tfp-dashboard'); ?></div>
                        <label class="tfp-admin-document-replace-label"><?php esc_html_e('Replace document', 'tfp-dashboard'); ?><input type="file" name="document_file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"></label>
                        <div class="tfp-admin-document-edit-file-actions"><button type="button" class="tfp-admin-document-btn" data-select-preview><?php esc_html_e('Select & Preview', 'tfp-dashboard'); ?></button><button type="submit" name="replace_file" value="1" class="tfp-admin-document-save"><?php esc_html_e('Replace', 'tfp-dashboard'); ?></button></div>
                    </div>
                </form>
            </section>
        </div>
    </div>
    <?php
}

function tfp_admin_document_ajax_guard($document_id) {
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => __('Not allowed.', 'tfp-dashboard')], 403);
    check_ajax_referer('tfp_admin_document_assign', 'nonce');
    $document_id = absint($document_id);
    if (!$document_id || get_post_type($document_id) !== 'tfp_student_document' || !current_user_can('edit_post', $document_id)) {
        wp_send_json_error(['message' => __('Document not found or cannot be edited.', 'tfp-dashboard')], 404);
    }
    return $document_id;
}

add_action('wp_ajax_tfp_admin_document_assign_roles', function () {
    $document_id = tfp_admin_document_ajax_guard($_POST['document_id'] ?? 0);
    $allowed = ['all', 'subscriber', 'group_leader', 'facilitator', 'accountant', 'editor', 'administrator'];
    $roles = isset($_POST['roles']) ? array_map('sanitize_key', (array) wp_unslash($_POST['roles'])) : [];
    update_post_meta($document_id, '_tfp_assigned_roles', array_values(array_intersect($allowed, $roles)));
    wp_send_json_success(['message' => __('Assignments saved.', 'tfp-dashboard')]);
});

add_action('wp_ajax_tfp_admin_document_update', function () {
    $document_id = tfp_admin_document_ajax_guard($_POST['document_id'] ?? 0);
    $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    $status = sanitize_key(wp_unslash($_POST['status'] ?? 'active'));
    $valid_statuses = tfp_student_document_statuses();
    if ($title === '') wp_send_json_error(['message' => __('Document name is required.', 'tfp-dashboard')], 400);
    if (!isset($valid_statuses[$status])) wp_send_json_error(['message' => __('Choose a valid status.', 'tfp-dashboard')], 400);

    $attachment_id = 0;
    if (isset($_FILES['document_file']) && !empty($_FILES['document_file']['name']) && (int) $_FILES['document_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ((int) $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(['message' => __('The file upload did not complete. Please choose it again.', 'tfp-dashboard')], 400);
        }
        $extension = strtolower(pathinfo(sanitize_file_name($_FILES['document_file']['name']), PATHINFO_EXTENSION));
        if (!in_array($extension, ['pdf', 'doc', 'docx'], true)) {
            wp_send_json_error(['message' => __('Please upload a PDF, DOC, or DOCX file.', 'tfp-dashboard')], 400);
        }
        if (!current_user_can('upload_files')) wp_send_json_error(['message' => __('You do not have permission to upload files.', 'tfp-dashboard')], 403);
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_id = media_handle_upload('document_file', $document_id, [], ['test_form' => false]);
        if (is_wp_error($attachment_id)) wp_send_json_error(['message' => $attachment_id->get_error_message()], 400);
        $attachment_url = wp_get_attachment_url($attachment_id);
        if (!$attachment_url) wp_send_json_error(['message' => __('The uploaded file could not be accessed.', 'tfp-dashboard')], 400);
        update_post_meta($document_id, '_document_url', esc_url_raw($attachment_url));
        update_post_meta($document_id, '_tfp_document_attachment_id', absint($attachment_id));
    }

    $updated = wp_update_post(['ID' => $document_id, 'post_title' => $title], true);
    if (is_wp_error($updated)) wp_send_json_error(['message' => $updated->get_error_message()], 400);
    update_post_meta($document_id, '_status', $status);

    $url = (string) get_post_meta($document_id, '_document_url', true);
    $date = (string) get_post_meta($document_id, '_date_issued', true);
    $type = (string) get_post_meta($document_id, '_type', true) ?: 'Agreement';
    wp_send_json_success(['message' => $attachment_id ? __('Document details and file updated.', 'tfp-dashboard') : __('Document details updated.', 'tfp-dashboard'), 'document' => [
        'id' => $document_id,
        'title' => get_the_title($document_id),
        'type' => $type,
        'date' => $date,
        'status' => $status,
        'url' => $url,
        'filename' => $attachment_id ? get_the_title($attachment_id) : ($url ? basename((string) parse_url($url, PHP_URL_PATH)) : ''),
    ]]);
});
