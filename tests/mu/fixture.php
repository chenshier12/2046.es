<?php
/**
 * Local synthetic fixture. Mount this directory only in an isolated test site.
 */
if (!defined('ABSPATH') || wp_get_environment_type() !== 'local') {
    exit;
}

add_action('admin_post_nb2046_fixture', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Fixture requires an administrator.', '', ['response' => 403]);
    }
    if (get_option('nb2046_fixture')) {
        wp_send_json(get_option('nb2046_fixture'));
    }
    if (get_stylesheet() !== '2046' || !taxonomy_exists('nb2046_work')) {
        wp_die('Activate both packages before loading the fixture.');
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $terms = [];
    foreach (['life' => 'LIFE', 'writing' => 'WRITING', 'literature' => '文学', 'novel' => '小说', 'essay' => '散文', 'poetry' => '诗歌'] as $slug => $name) {
        $term = wp_insert_term($name, 'category', ['slug' => $slug, 'parent' => $terms['literature'] ?? 0]);
        $terms[$slug] = (int) $term['term_id'];
        set_theme_mod('nb2046_' . $slug, $terms[$slug]);
    }
    $posts = [];
    $items = [
        ['重读一封没有寄出的信', 'writing', '在整理旧笔记时，翻到一封没有寄出的信。信末写着「等天气暖一点」，后面是整整一页的空白。' . "\n\n" . '如今再读，那些留白比写下的句子更接近当时的心情。'],
        ['', 'life', '经过小广场时，听见街角有人练琴。走出两条街，还能想起那三个反复弹错的音。'],
        ['河岸 · 第一章', 'novel', '渡口的船停了一夜。天亮时，河面上仍漂着一层雾。'],
        ['河岸 · 第二章', 'novel', '有人站在对岸招手。我们沿着河一直往上走。'],
        ['松影', 'poetry', "天光穿过窗\n    停在未写完的纸上\n\n我没有动笔"],
        ['五月的市场', 'life', '周三早上，市场里的橘子还带着叶子。'],
        ['Lecturas de invierno', 'writing', 'Notas sobre un libro y una tarde de lluvia. Français, 日本語, English.'],
        ['长篇节选检查', 'essay', implode("\n\n", array_fill(0, 20, str_repeat('夜里的电车沿海边慢慢开过。', 8)))],
    ];
    $work = wp_insert_term('河岸', 'nb2046_work', ['slug' => 'river']);
    foreach ($items as $index => [$title, $category, $body]) {
        $order = $index + 1;
        $id = wp_insert_post([
            'post_title' => $title, 'post_name' => 'fixture-' . $order, 'post_content' => $body,
            'post_status' => 'publish', 'post_date' => '2025-05-' . (22 - $index) . ' 12:00:00',
            'post_category' => [$terms[$category]], 'comment_status' => 'open', 'menu_order' => $order,
        ], true);
        if (is_wp_error($id)) {
            wp_die(esc_html($id->get_error_message()));
        }
        if ($category === 'novel') {
            wp_set_object_terms($id, [(int) $work['term_id']], 'nb2046_work');
        }
        $posts[] = ['id' => $id, 'url' => get_permalink($id)];
    }
    $data = file_get_contents('/test-data/shore.jpg');
    $file = wp_upload_bits('shore.jpg', null, $data);
    $attachment = wp_insert_attachment(['post_title' => '测试图像 · 河岸', 'post_mime_type' => 'image/jpeg'], $file['file'], $posts[0]['id']);
    wp_update_attachment_metadata($attachment, wp_generate_attachment_metadata($attachment, $file['file']));
    update_post_meta($attachment, '_wp_attachment_image_alt', '河岸上的云、远山与水面');
    set_post_thumbnail($posts[0]['id'], $attachment);
    wp_update_post([
        'ID' => $posts[0]['id'],
        'post_content' => $items[0][2] . "\n\n" . wp_get_attachment_image($attachment, 'large'),
    ]);

    update_post_meta($posts[2]['id'], '_nb2046_created', '2018-11-07');
    wp_set_post_tags($posts[0]['id'], ['读书', '日常']);
    wp_set_post_tags($posts[6]['id'], ['test-reading']);
    wp_insert_comment(['comment_post_ID' => $posts[0]['id'], 'comment_author' => '测试读者', 'comment_content' => '这一段让我想起自己的旧笔记。', 'comment_approved' => 1]);
    $page = wp_insert_post(['post_type' => 'page', 'post_title' => '时间档案', 'post_status' => 'publish', 'page_template' => 'page-archive.php']);
    set_theme_mod('nb2046_archive', $page);
    wp_insert_post(['post_type' => 'page', 'post_title' => '关于', 'post_name' => 'about', 'post_content' => '一个记录生活、阅读与创作的笔记空间。', 'post_status' => 'publish']);
    wp_trash_post(1);
    update_option('users_can_register', 1);
    update_option('blog_public', 1);
    update_option('posts_per_page', 6);

    $data = ['posts' => $posts, 'archive' => get_permalink($page), 'literature' => get_category_link($terms['literature'])];
    update_option('nb2046_fixture', $data);
    wp_send_json($data);
});

// Acceptance runs without external services or update checks.
add_filter('pre_http_request', function ($pre, $request, $url) {
    $host = wp_parse_url($url, PHP_URL_HOST);
    return in_array($host, ['127.0.0.1', 'localhost'], true) ? $pre : new WP_Error('fixture_offline', 'External traffic disabled in the local fixture.');
}, 10, 3);

add_action('admin_post_nb2046_fixture_credentials', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Fixture requires an administrator.', '', ['response' => 403]);
    }
    $user = get_user_by('login', 'fixture-writer');
    if (!$user) {
        $id = wp_insert_user([
            'user_login' => 'fixture-writer', 'user_email' => 'writer@example.test',
            'user_pass' => wp_generate_password(60), 'role' => 'author',
        ]);
    } else {
        $id = $user->ID;
    }
    WP_Application_Passwords::delete_all_application_passwords($id);
    $created = WP_Application_Passwords::create_new_application_password($id, ['name' => 'Isolated Markdown smoke test']);
    if (is_wp_error($created)) {
        wp_die(esc_html($created->get_error_message()));
    }
    wp_send_json(['username' => 'fixture-writer', 'password' => $created[0]]);
});

add_filter('pre_wp_mail', function ($sent, $mail) {
    $target = $mail['to'];
    if (is_string($target) && str_ends_with($target, '@example.test')) {
        update_option('nb2046_test_mail_' . md5($target), $mail['message'], false);
        return true;
    }
    return $sent;
}, 10, 2);

add_action('admin_post_nb2046_fixture_mail', function () {
    $email = isset($_GET['email']) && is_string($_GET['email']) ? sanitize_email(wp_unslash($_GET['email'])) : '';
    if (!current_user_can('manage_options') || !str_ends_with($email, '@example.test')) {
        wp_die('Fixture requires an administrator and a synthetic mailbox.', '', ['response' => 403]);
    }
    wp_send_json(['message' => get_option('nb2046_test_mail_' . md5($email), '')]);
});

add_action('admin_post_nb2046_fixture_boundaries', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Fixture requires an administrator.', '', ['response' => 403]);
    }
    $archive = get_option('nb2046_fixture');
    $asset = get_the_post_thumbnail_url($archive['posts'][0]['id'], 'large');
    $category = get_term_by('slug', 'fixture-boundaries', 'category');
    if (!$category) {
        $created = wp_insert_term('验收边界', 'category', ['slug' => 'fixture-boundaries']);
        $category = get_category($created['term_id']);
    }
    $posts = [];
    foreach ([99, 100, 101, 501] as $count) {
        $paragraphs = '';
        for ($offset = 0; $offset < $count; $offset += 100) {
            $paragraphs .= '<p>' . str_repeat('字', min(100, $count - $offset)) . '</p>';
        }
        $posts[] = ['字数 ' . $count, $paragraphs, 'publish'];
    }
    foreach ([2, 4, 9, 10] as $size) {
        $markup = '';
        for ($index = 1; $index <= $size; ++$index) {
            $markup .= '<img width="1024" height="576" src="' . esc_url(add_query_arg('picture', $index, $asset)) . '" alt="合成图 ' . $index . '">';
        }
        $posts[] = ['图组 ' . $size, $markup, 'publish'];
    }
    $posts[] = ['保密测试文章', 'synthetic-protected-content-2046', 'publish', 'synthetic-test-password'];
    $posts[] = ['草稿测试文章', 'synthetic-draft-content-2046', 'draft'];
    $data = ['category' => get_category_link($category), 'archive' => $archive['archive'], 'literature_id' => nb2046_category('literature')];
    foreach ($posts as $index => $post) {
        $id = wp_insert_post([
            'post_title' => $post[0], 'post_content' => $post[1], 'post_status' => $post[2],
            'post_password' => $post[3] ?? '', 'post_name' => 'fixture-boundary-' . $index,
            'post_category' => [$category->term_id],
        ]);
        $data['posts'][$post[0]] = ['id' => $id, 'url' => get_permalink($id)];
    }
    $data['poetry'] = $archive['posts'][4]['url'];
    update_option('posts_per_page', 12);
    wp_send_json($data);
});

add_action('admin_post_nb2046_fixture_theme_ui', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Fixture requires an administrator.', '', ['response' => 403]);
    }
    if ($existing = get_option('nb2046_fixture_theme_ui')) {
        wp_send_json($existing);
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $category = wp_create_category('UI-验收');
    $posts = [];
    foreach ([
        'zh' => '界面验收中文 ' . str_repeat('长标题保持清晰并自动换行', 16),
        'en' => 'Theme test English, beyond a hundred characters',
        'mixed' => 'Theme test Français 日本語 العربية 😀',
    ] as $key => $title) {
        $body = [
            'zh' => '界面验收中文 ' . str_repeat('编辑器中保存的原文保持不变。', 35),
            'en' => 'Theme test English ' . str_repeat('Character boundaries apply to every language. ', 15),
            'mixed' => 'Theme test Français 日本語 العربية ' . str_repeat("e\u{0301} 👩‍💻 日本語 العربية &amp; ", 24),
        ][$key];
        $id = wp_insert_post([
            'post_title' => $title, 'post_name' => "fixture-ui-$key", 'post_status' => 'publish',
            'post_date' => '2025-06-02 12:00:00', 'post_category' => [$category],
            'post_content' => '<p><strong>' . $body . '</strong></p><p>正文末尾 END OF BODY</p>',
            'comment_status' => 'open', 'post_excerpt' => '保留手工摘要',
        ]);
        $posts[$key] = ['id' => $id, 'url' => get_permalink($id)];
    }
    $attachments = [];
    foreach (['wide', 'portrait', 'small'] as $name) {
        $upload = wp_upload_bits("$name.jpg", null, file_get_contents("/test-data/$name.jpg"));
        $id = wp_insert_attachment(['post_title' => $name, 'post_mime_type' => 'image/jpeg'], $upload['file'], $posts['zh']['id']);
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
        $attachments[$name] = $id;
    }
    $wide = wp_get_attachment_image_url($attachments['wide'], 'full');
    $portrait = wp_get_attachment_image_url($attachments['portrait'], 'full');
    $small = wp_get_attachment_image_url($attachments['small'], 'full');
    $body = get_post_field('post_content', $posts['zh']['id']);
    $body .= sprintf('<div class="wp-caption" style="width: 2500px"><img alt="历史横图" width="2400" height="1350" style="width:2400px;height:1350px" src="%s"><p class="wp-caption-text">横图说明</p></div>', esc_url($wide));
    $body .= str_repeat('<p>正文后面的图片保留延迟加载。</p>', 26);
    $body .= sprintf('<!-- wp:gallery {"linkTo":"none"} --><figure class="wp-block-gallery has-nested-images columns-2 wp-block-gallery-1 is-layout-flex"><!-- wp:image {"id":%d,"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img alt="纵向图片" class="wp-image-%d" width="720" height="1280" src="%s"/><figcaption class="wp-element-caption">纵图说明</figcaption></figure><!-- /wp:image -->
    <!-- wp:image {"id":%d,"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img alt="小尺寸图片" class="wp-image-%d" width="94" height="53" style="width:500px;height:200px" src="%s"/><figcaption class="wp-element-caption">小图说明</figcaption></figure><!-- /wp:image --></figure><!-- /wp:gallery -->',
        $attachments['portrait'], $attachments['portrait'], esc_url($portrait), $attachments['small'], $attachments['small'], esc_url($small));
    wp_update_post(['ID' => $posts['zh']['id'], 'post_content' => $body]);
    set_post_thumbnail($posts['en']['id'], $attachments['portrait']);

    foreach (range(1, 24) as $index) {
        wp_insert_post([
            'post_title' => "历史归档验收 $index", 'post_content' => '按页读取历史内容。',
            'post_date' => sprintf('2021-08-%02d 08:00:00', $index),
            'post_category' => [$category], 'post_status' => 'publish',
        ]);
    }

    $data = ['posts' => $posts, 'category' => get_category_link($category), 'archive' => get_permalink(get_theme_mod('nb2046_archive'))];
    update_option('nb2046_fixture_theme_ui', $data);
    wp_send_json($data);
});
