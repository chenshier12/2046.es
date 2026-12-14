<?php
/**
 * Plugin Name: 2046 Core
 * Description: 创作日期、文学作品、点赞和账号验证。
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/likes.php';
require __DIR__ . '/accounts.php';
require __DIR__ . '/google.php';

add_action('init', function () {
    register_taxonomy('nb2046_work', ['post'], [
        'labels' => ['name' => '文学作品', 'singular_name' => '作品'],
        'public' => true, 'show_in_rest' => true, 'show_admin_column' => true,
        'hierarchical' => true, 'rewrite' => false,
    ]);
    register_post_meta('post', '_nb2046_created', ['type' => 'string', 'single' => true, 'sanitize_callback' => 'nb2046_creation_date']);
    add_post_type_support('post', 'page-attributes');
});

function nb2046_creation_date($date) {
    if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)) {
        return '';
    }
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : '';
}

add_action('add_meta_boxes_post', function () {
    add_meta_box('nb2046_creation_date', '原始创作日期', function ($post) {
        wp_nonce_field('nb2046_creation_date', 'nb2046_date_nonce');
        printf('<label>日期 <input type="date" name="nb2046_created" value="%s"></label>', esc_attr(get_post_meta($post->ID, '_nb2046_created', true)));
        echo '<p>留空时，时间档案使用发布日期。小说使用「顺序」设置章次，并指定一个文学作品。</p>';
    }, 'post', 'side');
});

add_action('save_post_post', function ($id) {
    if (wp_is_post_revision($id) || wp_is_post_autosave($id) || !current_user_can('edit_post', $id)
        || !isset($_POST['nb2046_date_nonce'], $_POST['nb2046_created'])
        || !is_string($_POST['nb2046_date_nonce']) || !is_string($_POST['nb2046_created'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nb2046_date_nonce'])), 'nb2046_creation_date')) {
        return;
    }
    $value = wp_unslash($_POST['nb2046_created']);
    $date = nb2046_creation_date($value);
    if ($value === '') {
        delete_post_meta($id, '_nb2046_created');
    } elseif ($date !== '') {
        update_post_meta($id, '_nb2046_created', $date);
    }
});

add_filter('pre_get_posts', function ($query) {
    if (!is_admin() && $query->is_main_query() && $query->is_tax('nb2046_work')) {
        $query->set('orderby', ['menu_order' => 'ASC', 'ID' => 'ASC']);
    }
});

add_filter('wp_read_image_metadata', function ($metadata) {
    // Core's attachment metadata does not need GPS data.
    unset($metadata['gps'], $metadata['GPS']);
    return $metadata;
});

add_action('admin_init', function () {
    wp_add_privacy_policy_content('2046 笔记空间', '<p>浏览器使用一年期 Cookie 识别匿名点赞，站点保存由随机标识生成的摘要及对应文章。基础限流将加盐的 IP 摘要短期存储在站点内。用户可通过 WordPress 隐私请求申请账号数据删除。</p>');
});

function nb2046_clean_jpeg_upload($upload) {
    if (!empty($upload['error']) || !is_readable($upload['tmp_name']) || wp_get_image_mime($upload['tmp_name']) !== 'image/jpeg') {
        return $upload;
    }
    if (!function_exists('exif_read_data')) {
        return $upload;
    }
    $metadata = @exif_read_data($upload['tmp_name'], 'GPS', true);
    if (empty($metadata['GPS'])) {
        return $upload;
    }
    $file = $upload['tmp_name'];
    $editor = wp_get_image_editor($file);
    if (is_wp_error($editor) || is_wp_error($editor->maybe_exif_rotate())) {
        $upload['error'] = '无法安全移除照片的 GPS 信息。请移除位置数据后重新上传。';
        return $upload;
    }
    $editor->set_quality(94);
    $temporary = wp_tempnam('2046-photo.jpg', dirname($file));
    if (!$temporary) {
        $upload['error'] = '无法创建去除位置数据的临时图像。';
        return $upload;
    }
    $saved = $editor->save($temporary, 'image/jpeg');
    $sanitized = is_wp_error($saved) ? false : @exif_read_data($saved['path'], 'GPS', true);
    if (is_wp_error($saved) || !empty($sanitized['GPS']) || !copy($saved['path'], $file)) {
        $upload['error'] = '无法安全移除照片的 GPS 信息。请移除位置数据后重新上传。';
    }
    if (!is_wp_error($saved) && $saved['path'] !== $temporary) {
        wp_delete_file($saved['path']);
    }
    wp_delete_file($temporary);
    return $upload;
}
add_filter('wp_handle_upload_prefilter', 'nb2046_clean_jpeg_upload');
add_filter('wp_handle_sideload_prefilter', 'nb2046_clean_jpeg_upload');
