<?php
if (!defined('ABSPATH')) {
    exit;
}

add_filter('pre_option_comment_registration', static fn () => 1);
add_filter('pre_option_comment_whitelist', static fn () => 1);
add_filter('pre_comment_approved', function ($approved, $comment) {
    if ((int) $approved === 1 && !current_user_can('moderate_comments')
        && preg_match('~(?:https?://|<a\s|www\.)~i', $comment['comment_content'])) {
        return 0;
    }
    return $approved;
}, 10, 2);

add_filter('preprocess_comment', function ($comment) {
    if (!is_user_logged_in() && !current_user_can('moderate_comments')) {
        wp_die('请登录后发表评论。', '', ['response' => 403]);
    }
    if (!current_user_can('moderate_comments') && !nb2046_rate_limit('comment', 12, 300)) {
        wp_die('评论太频繁，请稍后再试。', '', ['response' => 429, 'back_link' => true]);
    }
    return $comment;
});

add_action('register_form', function () {
    echo '<p hidden aria-hidden="true"><label>网站地址 <input name="nb2046_website" tabindex="-1" autocomplete="off"></label></p>';
    if (defined('NB2046_TURNSTILE_SITE') && defined('NB2046_TURNSTILE_SECRET')) {
        echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><div class="cf-turnstile" data-sitekey="' . esc_attr(NB2046_TURNSTILE_SITE) . '"></div>';
    }
});

add_filter('registration_errors', function ($errors) {
    if (!empty($_POST['nb2046_website']) || !nb2046_rate_limit('register', 6, 600)) {
        $errors->add('nb2046_registration_limit', '暂时无法注册，请稍后重试。');
    }
    if (defined('NB2046_TURNSTILE_SITE') || defined('NB2046_TURNSTILE_SECRET')) {
        $token = isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response']) ? sanitize_text_field(wp_unslash($_POST['cf-turnstile-response'])) : '';
        $verified = false;
        if ($token && defined('NB2046_TURNSTILE_SITE') && defined('NB2046_TURNSTILE_SECRET')) {
            $response = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'timeout' => 8, 'body' => ['secret' => NB2046_TURNSTILE_SECRET, 'response' => $token],
            ]);
            $data = json_decode(wp_remote_retrieve_body($response), true);
            $verified = !empty($data['success']) && ($data['hostname'] ?? '') === wp_parse_url(home_url(), PHP_URL_HOST);
        }
        if (!$verified) {
            $errors->add('nb2046_turnstile', '人机验证失败，请重新验证。');
        }
    }
    return $errors;
});

add_action('register_new_user', function ($id) {
    (new WP_User($id))->set_role('subscriber');
    add_user_meta($id, '_nb2046_pending_email', 1, true);
    if (isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to'])) {
        $target = wp_validate_redirect(wp_unslash($_REQUEST['redirect_to']), '');
        if ($target !== '') {
            update_user_meta($id, '_nb2046_return', esc_url_raw($target));
        }
    }
}, 5);

// Core sends the signed, expiring password setup link to the registered address.
add_action('after_password_reset', function ($user) {
    delete_user_meta($user->ID, '_nb2046_pending_email');
}, 10, 1);

add_filter('wp_authenticate_user', function ($user) {
    if (get_user_meta($user->ID, '_nb2046_pending_email', true)) {
        return new WP_Error('nb2046_email', '请使用发送到注册邮箱的链接设置密码。也可以通过「忘记密码」重新获取链接。');
    }
    return $user;
});

add_filter('authenticate', function ($user, $username) {
    if ($username !== '' && !nb2046_rate_limit('login', 15, 600)) {
        return new WP_Error('nb2046_login_limit', '登录尝试太频繁，请稍后重试。');
    }
    return $user;
}, 40, 2);

add_filter('login_redirect', function ($redirect, $requested, $user) {
    if ($user instanceof WP_User) {
        $target = get_user_meta($user->ID, '_nb2046_return', true);
        if ($target) {
            delete_user_meta($user->ID, '_nb2046_return');
            return wp_validate_redirect($target, home_url('/'));
        }
    }
    return $redirect;
}, 10, 3);

add_action('login_enqueue_scripts', function () {
    wp_add_inline_style('login', '
        body.login{background:#f8f7f3;color:#242422}
        .login form,.login #login_error,.login .message,.login .success{background:#f8f7f3;border:1px solid #dedad2;box-shadow:none}
        .login h1 a{background:none;text-indent:0;font:700 2.8rem Georgia;color:#242422;width:auto;height:auto}
        .login .button-primary{background:#8c4038;border-color:#8c4038}
        @media(prefers-color-scheme:dark){body.login,.login form,.login #login_error,.login .message,.login .success{background:#20211f;color:#eee9dc}.login h1 a,.login #nav a,.login #backtoblog a{color:#eee9dc}}
    ');
});
add_filter('login_headertext', static fn () => '2046.');
add_filter('login_headerurl', static fn () => home_url('/'));

add_action('comment_form_logged_in_after', static function () {
    wp_nonce_field('nb2046_comment_' . get_the_ID(), 'nb2046_comment_token', false);
});
add_action('pre_comment_on_post', function ($id) {
    $nonce = $_POST['nb2046_comment_token'] ?? '';
    if (is_user_logged_in() && !current_user_can('moderate_comments')
        && (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'nb2046_comment_' . $id))) {
        wp_die('评论表单已过期，请重新加载文章。', '', ['response' => 403, 'back_link' => true]);
    }
});
