<?php
if (!defined('ABSPATH')) {
    exit;
}

function nb2046_like_table() {
    global $wpdb;
    return $wpdb->prefix . 'nb2046_likes';
}

function nb2046_install_likes() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = nb2046_like_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        post_id bigint(20) unsigned NOT NULL,
        visitor char(64) NOT NULL,
        PRIMARY KEY  (post_id,visitor)
    ) $charset;");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('nb2046_schema', 1);
    }
}

register_activation_hook(__DIR__ . '/2046-core.php', 'nb2046_install_likes');
add_action('admin_init', function () {
    if (current_user_can('activate_plugins') && (int) get_option('nb2046_schema') < 1) {
        nb2046_install_likes();
    }
});

function nb2046_rate_limit($scope, $maximum, $seconds) {
    $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $key = 'nb2046_' . $scope . '_' . hash_hmac('sha256', $address, wp_salt('nonce'));
    $attempts = (int) get_transient($key);
    if ($attempts >= $maximum) {
        return false;
    }
    set_transient($key, $attempts + 1, $seconds);
    return true;
}

add_action('rest_api_init', function () {
    register_rest_route('2046/v1', '/likes', [
        'methods' => ['GET', 'POST'],
        'callback' => 'nb2046_like_endpoint',
        'permission_callback' => '__return_true',
    ]);
});

function nb2046_like_endpoint(WP_REST_Request $request) {
    global $wpdb;
    $write = $request->get_method() === 'POST';
    if ($write) {
        $origin = $request->get_header('origin');
        $site = wp_parse_url(home_url());
        $site_origin = $site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '');
        if ($request->get_header('x-2046-request') !== 'like' || ($origin !== '' && $origin !== $site_origin)) {
            return new WP_Error('nb2046_origin', '请求来源无效。', ['status' => 403]);
        }
        if (!nb2046_rate_limit('likes', 45, 60)) {
            return new WP_Error('nb2046_limit', '操作太频繁，请稍后再试。', ['status' => 429]);
        }
    }
    $ids = $write ? [$request->get_param('id')] : explode(',', (string) $request->get_param('ids'));
    $ids = array_values(array_unique(array_filter(array_map('absint', array_slice($ids, 0, 30)))));
    _prime_post_caches($ids, false, false);
    $ids = array_values(array_filter($ids, function ($id) {
        $post = get_post($id);
        return $post && $post->post_type === 'post' && $post->post_status === 'publish' && $post->post_password === '';
    }));
    if (!$ids) {
        return new WP_Error('nb2046_article', '找不到公开文章。', ['status' => 404]);
    }

    $table = nb2046_like_table();
    $cookie = $_COOKIE['nb2046_visitor'] ?? '';
    $visitor = is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D', $cookie) ? hash_hmac('sha256', $cookie, wp_salt('auth')) : '';
    if ($write) {
        $liked = $request->get_param('liked');
        if (!is_bool($liked)) {
            return new WP_Error('nb2046_liked', '点赞状态无效。', ['status' => 400]);
        }
        if (!$visitor && $liked) {
            $cookie = bin2hex(random_bytes(32));
            setcookie('nb2046_visitor', $cookie, [
                'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(),
                'httponly' => true, 'samesite' => 'Lax',
            ]);
            $visitor = hash_hmac('sha256', $cookie, wp_salt('auth'));
        }
        if ($visitor) {
            $result = $liked
                ? $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (post_id, visitor) VALUES (%d, %s)", $ids[0], $visitor))
                : $wpdb->delete($table, ['post_id' => $ids[0], 'visitor' => $visitor], ['%d', '%s']);
            if ($result === false) {
                return new WP_Error('nb2046_storage', '暂时无法保存点赞。', ['status' => 503]);
            }
        }
    }
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, COUNT(*) AS likes, MAX(CASE WHEN visitor = %s THEN 1 ELSE 0 END) AS liked FROM $table WHERE post_id IN ($placeholders) GROUP BY post_id",
        array_merge([$visitor], $ids)
    ), OBJECT_K);
    if ($wpdb->last_error) {
        return new WP_Error('nb2046_storage', '暂时无法读取点赞。', ['status' => 503]);
    }
    $states = [];
    foreach ($ids as $id) {
        $states[$id] = ['count' => (int) ($rows[$id]->likes ?? 0), 'liked' => (bool) ($rows[$id]->liked ?? false)];
    }
    $response = rest_ensure_response((object) $states);
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}

add_action('before_delete_post', function ($id) {
    global $wpdb;
    $wpdb->delete(nb2046_like_table(), ['post_id' => $id], ['%d']);
});

add_action('add_meta_boxes_post', function () {
    add_meta_box('nb2046_likes', '点赞', function ($post) {
        global $wpdb;
        $table = nb2046_like_table();
        echo '<p>当前点赞数 ' . esc_html($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE post_id = %d", $post->ID))) . '</p>';
        if (current_user_can('manage_options')) {
            wp_nonce_field('nb2046_reset_' . $post->ID, 'nb2046_reset_nonce');
            echo '<label><input type="checkbox" name="nb2046_reset">保存文章时清空该文章点赞</label>';
        }
    }, 'post', 'side');
});

add_action('save_post_post', function ($id) {
    global $wpdb;
    if (current_user_can('manage_options') && current_user_can('edit_post', $id)
        && !empty($_POST['nb2046_reset']) && isset($_POST['nb2046_reset_nonce']) && is_string($_POST['nb2046_reset_nonce'])
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nb2046_reset_nonce'])), 'nb2046_reset_' . $id)) {
        $wpdb->delete(nb2046_like_table(), ['post_id' => $id], ['%d']);
    }
});
