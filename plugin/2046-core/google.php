<?php
if (!defined('ABSPATH')) {
    exit;
}

function nb2046_google_ready() {
    return defined('NB2046_GOOGLE_ID') && defined('NB2046_GOOGLE_SECRET') && is_ssl();
}

function nb2046_google_error() {
    wp_die('Google 登录未完成。请返回登录页重试，或使用邮箱登录。', '登录失败', ['response' => 400, 'back_link' => true]);
}

function nb2046_google_callback() {
    return site_url('wp-login.php?action=nb2046_google_callback', 'login');
}

add_action('login_form', function () {
    if (!nb2046_google_ready()) {
        return;
    }
    $target = isset($_GET['redirect_to']) && is_string($_GET['redirect_to']) ? wp_unslash($_GET['redirect_to']) : '';
    $url = add_query_arg([
        'action' => 'nb2046_google',
        'redirect_to' => wp_validate_redirect($target, home_url('/')),
    ], wp_login_url());
    echo '<p><a href="' . esc_url($url) . '">使用 Google 登录</a></p>';
});

add_action('login_form_nb2046_google', function () {
    if (!nb2046_google_ready() || !nb2046_rate_limit('google', 15, 600)) {
        nb2046_google_error();
    }
    $state = bin2hex(random_bytes(32));
    $verifier = bin2hex(random_bytes(32));
    $target = isset($_GET['redirect_to']) && is_string($_GET['redirect_to']) ? wp_unslash($_GET['redirect_to']) : '';
    set_transient('nb2046_google_' . $state, [$verifier, wp_validate_redirect($target, home_url('/'))], 5 * MINUTE_IN_SECONDS);
    setcookie('nb2046_google_state', $state, [
        'expires' => time() + 300, 'path' => COOKIEPATH ?: '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => NB2046_GOOGLE_ID, 'redirect_uri' => nb2046_google_callback(), 'response_type' => 'code',
        'scope' => 'openid email profile', 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986));
    exit;
});

add_action('login_form_nb2046_google_callback', function () {
    $state = $_GET['state'] ?? '';
    $cookie = $_COOKIE['nb2046_google_state'] ?? '';
    $code = $_GET['code'] ?? '';
    if (!nb2046_google_ready() || !is_string($state) || !preg_match('/^[a-f0-9]{64}$/D', $state)
        || !is_string($cookie) || !hash_equals($cookie, $state) || !is_string($code) || $code === '') {
        nb2046_google_error();
    }
    $flow = get_transient('nb2046_google_' . $state);
    delete_transient('nb2046_google_' . $state);
    setcookie('nb2046_google_state', '', ['expires' => time() - 1, 'path' => COOKIEPATH ?: '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    if (!$flow) {
        nb2046_google_error();
    }
    [$verifier, $target] = $flow;
    $token = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 10, 'body' => [
        'code' => wp_unslash($code), 'client_id' => NB2046_GOOGLE_ID, 'client_secret' => NB2046_GOOGLE_SECRET,
        'redirect_uri' => nb2046_google_callback(), 'grant_type' => 'authorization_code', 'code_verifier' => $verifier,
    ]]);
    $token_data = json_decode(wp_remote_retrieve_body($token), true);
    if (wp_remote_retrieve_response_code($token) !== 200 || empty($token_data['access_token'])) {
        nb2046_google_error();
    }
    $response = wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo', [
        'timeout' => 10, 'headers' => ['Authorization' => 'Bearer ' . $token_data['access_token']],
    ]);
    $profile = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || empty($profile['sub'])
        || ($profile['email_verified'] ?? false) !== true || !is_email($profile['email'] ?? '')) {
        nb2046_google_error();
    }
    $login = 'google_' . substr(hash('sha256', $profile['sub']), 0, 40);
    $user = get_user_by('login', $login);
    if ($user) {
        if (!hash_equals((string) get_user_meta($user->ID, '_nb2046_google_sub', true), $profile['sub'])) {
            nb2046_google_error();
        }
    } else {
        if (!get_option('users_can_register') || email_exists($profile['email'])) {
            nb2046_google_error();
        }
        $id = wp_insert_user([
            'user_login' => $login, 'user_pass' => wp_generate_password(64, true, true), 'user_email' => $profile['email'],
            'display_name' => sanitize_text_field($profile['name'] ?? '读者'), 'role' => 'subscriber',
        ]);
        if (is_wp_error($id)) {
            nb2046_google_error();
        }
        add_user_meta($id, '_nb2046_google_sub', $profile['sub'], true);
        $user = get_user_by('id', $id);
    }
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID);
    do_action('wp_login', $user->user_login, $user);
    wp_safe_redirect($target);
    exit;
});
