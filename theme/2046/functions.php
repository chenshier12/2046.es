<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
    add_theme_support('responsive-embeds');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus(['primary' => '主导航', 'footer' => '页脚']);
});

add_action('wp_enqueue_scripts', function () {
    $version = wp_get_theme(get_template())->get('Version');
    wp_enqueue_style('nb2046', get_stylesheet_uri(), [], $version);
    wp_enqueue_script('nb2046-mode', get_theme_file_uri('assets/mode.js'), [], $version);
    wp_enqueue_script('nb2046', get_theme_file_uri('assets/site.js'), [], $version, true);
    if (nb2046_share_available()) {
        wp_enqueue_script('nb2046-qr', get_theme_file_uri('assets/qrcode.js'), [], '1.4.4', true);
        wp_enqueue_script('nb2046-share', get_theme_file_uri('assets/share.js'), ['nb2046-qr'], $version, true);
    }
    wp_add_inline_script('nb2046', 'window.nb2046 = ' . wp_json_encode([
        'likes' => function_exists('nb2046_like_endpoint') ? rest_url('2046/v1/likes') : '',
    ], JSON_HEX_TAG) . ';', 'before');
    if (is_singular() && comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
    }
});

function nb2046_share_available() {
    return is_home() || is_archive() || is_search()
        || (is_singular('post') && !get_post_field('post_password', get_queried_object_id()));
}

add_action('login_enqueue_scripts', function () {
    wp_enqueue_style('nb2046-login', get_theme_file_uri('assets/login.css'), ['login'], wp_get_theme(get_template())->get('Version'));
});

add_action('customize_register', function ($customizer) {
    $customizer->add_section('nb2046', ['title' => '2046 笔记空间']);
    $category_options = [0 => '选择分类'];
    foreach (get_categories(['hide_empty' => false]) as $category) {
        $category_options[$category->term_id] = $category->name;
    }
    foreach (['life' => 'LIFE', 'writing' => 'WRITING', 'literature' => '文学', 'novel' => '小说', 'essay' => '散文', 'poetry' => '诗歌'] as $key => $label) {
        $customizer->add_setting('nb2046_' . $key, ['sanitize_callback' => 'absint']);
        $customizer->add_control('nb2046_' . $key, [
            'section' => 'nb2046', 'label' => $label, 'type' => 'select', 'choices' => $category_options,
        ]);
    }
    $customizer->add_setting('nb2046_archive', ['sanitize_callback' => 'absint']);
    $customizer->add_control('nb2046_archive', ['section' => 'nb2046', 'label' => '时间档案页面', 'type' => 'dropdown-pages']);
    $customizer->add_setting('nb2046_seo', ['default' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);
    $customizer->add_control('nb2046_seo', ['section' => 'nb2046', 'label' => '输出文章 SEO 元信息', 'type' => 'checkbox']);
});

function nb2046_category($name) {
    return absint(get_theme_mod('nb2046_' . $name));
}

function nb2046_genre($id) {
    foreach (['poetry', 'novel', 'essay', 'literature'] as $name) {
        $category = nb2046_category($name);
        if ($category && has_category($category, $id)) {
            return $name;
        }
    }
    return '';
}

function nb2046_default_menu() {
    echo '<ul><li><a href="' . esc_url(home_url('/')) . '">首页</a></li>';
    foreach (['life', 'writing', 'literature'] as $name) {
        $term = get_category(nb2046_category($name));
        if ($term instanceof WP_Term) {
            echo '<li><a href="' . esc_url(get_category_link($term)) . '">' . esc_html($term->name) . '</a></li>';
        }
    }
    $page = absint(get_theme_mod('nb2046_archive'));
    if ($page && get_post_status($page) === 'publish') {
        echo '<li><a href="' . esc_url(get_permalink($page)) . '">时间档案</a></li>';
    }
    echo '</ul>';
}

function nb2046_footer_menu() {
    echo '<ul>';
    $about = get_page_by_path('about');
    if ($about && $about->post_status === 'publish') {
        echo '<li><a href="' . esc_url(get_permalink($about)) . '">关于</a></li>';
    }
    echo '<li><a href="' . esc_url(get_feed_link()) . '">RSS</a></li>';
    $privacy = get_privacy_policy_url();
    if ($privacy) {
        echo '<li><a href="' . esc_url($privacy) . '">隐私</a></li>';
    }
    echo '</ul>';
}

function nb2046_child_categories() {
    if (!is_category()) {
        return;
    }
    $children = wp_list_categories(['child_of' => get_queried_object_id(), 'title_li' => '', 'echo' => false]);
    if (get_categories(['parent' => get_queried_object_id()])) {
        echo '<ul>' . $children . '</ul>';
    }
}

function nb2046_plain($html) {
    return trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

require_once get_theme_file_path('inc/previews.php');
require_once get_theme_file_path('inc/media.php');

function nb2046_content_html($id, $genre) {
    $raw = get_post_field('post_content', $id);
    if ($genre !== 'poetry') {
        return apply_filters('the_content', $raw);
    }
    if (!has_blocks($raw) && wp_strip_all_tags(trim($raw)) === trim($raw)) {
        return '<div class="poem-text">' . esc_html($raw) . '</div>';
    }
    $html = apply_filters('the_content', $raw);
    return preg_replace('~(<br\s*/?>)\h*\r?\n~i', '$1', $html);
}

function nb2046_entry($single) {
    $id = get_the_ID();
    $genre = nb2046_genre($id);
    $title = get_the_title();
    $public = get_post_status($id) === 'publish' && !get_post_field('post_password', $id);
    $show_actions = $public && get_post_type($id) === 'post';
    $date = get_the_date();
    $url = get_permalink();
    $truncated = false;
    $cover = get_the_post_thumbnail_url($id, 'large');
    ?>
    <article <?php post_class(['entry', $genre]); ?> id="post-<?php echo esc_attr($id); ?>">
        <?php if (get_post_type() === 'post') : ?>
            <div class="meta"><time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($date); ?></a></time><?php the_category(' · '); ?></div>
        <?php endif; ?>
        <?php if ($title !== '') : ?>
            <?php if ($single) : ?><h1><?php echo esc_html($title); ?></h1>
            <?php else : ?><h2><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a></h2>
            <?php endif; ?>
        <?php elseif ($single) : ?><h1 class="screen-reader-text">记录 · <?php echo esc_html($date); ?></h1><?php endif; ?>
        <div class="entry-body">
        <?php
        if (post_password_required()) {
            echo get_the_password_form();
        } elseif ($single) {
            $html = $genre === 'poetry' ? nb2046_content_html($id, $genre) : apply_filters('the_content', get_the_content());
            $has_featured = nb2046_featured_image($id, $html);
            echo str_replace(']]>', ']]&gt;', nb2046_prepare_detail_images($html, $has_featured));
            wp_link_pages();
        } else {
            $html = nb2046_content_html($id, $genre);
            $images = nb2046_media($html, $id);
            [$excerpt, $truncated] = nb2046_preview(strip_shortcodes(get_post_field('post_content', $id)));
            if ($excerpt !== '') {
                echo '<p class="entry-preview">' . esc_html($excerpt) . '</p>';
            }
            if (!$cover && $images) {
                $cover = reset($images)['full'];
            }
        }
        ?>
        </div>
        <?php
        if (!$single && !empty($images)) {
            nb2046_gallery($images);
        }
        if ($truncated) {
            echo '<p><a class="continue" href="' . esc_url($url) . '">继续阅读</a></p>';
        }
        if ($show_actions) :
            ?>
            <div class="actions">
                <?php if (function_exists('nb2046_like_endpoint')) : ?>
                    <button type="button" data-like="<?php echo esc_attr($id); ?>" aria-pressed="false" disabled><span aria-hidden="true">♡</span> <span data-count></span><span class="screen-reader-text">点赞</span></button>
                <?php endif; ?>
                <?php if (comments_open() || get_comments_number()) : ?>
                    <a href="<?php echo esc_url($url . '#comments'); ?>">评论</a>
                <?php endif; ?>
                <button type="button" data-share data-url="<?php echo esc_url(wp_get_canonical_url($id) ?: $url); ?>" data-title="<?php echo esc_attr($title); ?>" data-date="<?php echo esc_attr($date); ?>" data-cover="<?php echo esc_url($cover ?: ''); ?>">分享</button>
                <span role="status" data-like-status></span>
            </div>
            <?php the_tags('<p class="tags">', ' · ', '</p>'); ?>
        <?php endif; ?>
    </article>
    <?php
}

function nb2046_work_index() {
    if (!taxonomy_exists('nb2046_work')) {
        return;
    }
    $works = get_terms(['taxonomy' => 'nb2046_work', 'hide_empty' => true]);
    if (is_wp_error($works) || !$works) {
        return;
    }
    echo '<section><h2>小说作品</h2><ul>';
    foreach ($works as $work) {
        $url = get_term_link($work);
        if (!is_wp_error($url)) {
            echo '<li><a href="' . esc_url($url) . '">' . esc_html($work->name) . '</a></li>';
        }
    }
    echo '</ul></section>';
}

function nb2046_chapters() {
    $terms = get_the_terms(get_the_ID(), 'nb2046_work');
    if (!$terms || is_wp_error($terms)) {
        return;
    }
    $work = reset($terms);
    $chapters = get_posts([
        'numberposts' => -1, 'post_status' => 'publish', 'has_password' => false,
        'tax_query' => [['taxonomy' => 'nb2046_work', 'terms' => $work->term_id]],
        'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC'],
    ]);
    $current = array_search(get_the_ID(), wp_list_pluck($chapters, 'ID'), true);
    echo '<nav aria-label="章节导航"><h2>' . esc_html($work->name) . ' · 目录</h2><ol>';
    foreach ($chapters as $chapter) {
        printf('<li><a %shref="%s">%s</a></li>', $chapter->ID === get_the_ID() ? 'aria-current="page" ' : '', esc_url(get_permalink($chapter)), esc_html(get_the_title($chapter) ?: '无题'));
    }
    echo '</ol>';
    if ($current !== false) {
        foreach ([-1 => '上一章', 1 => '下一章'] as $offset => $label) {
            if (isset($chapters[$current + $offset])) {
                echo '<p><a href="' . esc_url(get_permalink($chapters[$current + $offset])) . '">' . $label . '</a></p>';
            }
        }
    }
    echo '</nav>';
}

function nb2046_timeline() {
    $choices = array_filter(array_map('nb2046_category', ['life', 'writing', 'literature']));
    $selected = isset($_GET['notebook']) && is_scalar($_GET['notebook']) ? absint($_GET['notebook']) : 0;
    $selected = in_array($selected, $choices, true) ? $selected : 0;
    if ($choices) {
        echo '<form class="archive-filter" method="get" action="' . esc_url(get_permalink()) . '">';
        if (!get_option('permalink_structure')) {
            echo '<input type="hidden" name="page_id" value="' . esc_attr(get_the_ID()) . '">';
        }
        echo '<label>分类 <select name="notebook"><option value="0">全部</option>';
        foreach ($choices as $term_id) {
            $term = get_category($term_id);
            if ($term instanceof WP_Term) {
                printf('<option value="%d"%s>%s</option>', $term_id, selected($term_id, $selected, false), esc_html($term->name));
            }
        }
        echo '</select></label> <button>筛选</button></form>';
    }
    $page = isset($_GET['archive_page']) && is_scalar($_GET['archive_page']) ? max(1, absint($_GET['archive_page'])) : 1;
    $args = [
        'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 20, 'paged' => $page,
        'ignore_sticky_posts' => true, 'update_post_term_cache' => false, 'nb2046_timeline' => true,
    ];
    if ($selected) {
        $args['cat'] = $selected;
    }
    add_filter('posts_orderby', 'nb2046_timeline_order', 10, 2);
    $query = new WP_Query($args);
    remove_filter('posts_orderby', 'nb2046_timeline_order', 10);
    if (!$query->posts) {
        echo '<p class="empty-state">这个分类暂时没有可归档的文章。</p>';
    }
    $years = [];
    foreach ($query->posts as $post) {
        $date = get_post_meta($post->ID, '_nb2046_created', true) ?: get_the_date('Y-m-d', $post);
        $years[substr($date, 0, 4)][substr($date, 5, 2)][] = [$date, $post];
    }
    foreach ($years as $year => $months) {
        printf('<details><summary>%s 年 · %d 篇</summary>', esc_html($year), array_sum(array_map('count', $months)));
        foreach ($months as $month => $entries) {
            printf('<details><summary>%d 月 · %d 篇</summary><ul>', (int) $month, count($entries));
            foreach ($entries as [$date, $post]) {
                $title = get_the_title($post) ?: '无题';
                $url = get_permalink($post);
                [$preview, $truncated] = nb2046_preview(strip_shortcodes($post->post_content));
                printf('<li><time datetime="%s">%s</time><a href="%s">%s</a>', esc_attr($date), esc_html($date), esc_url($url), esc_html($title));
                if ($preview !== '') {
                    echo '<p class="entry-preview">' . esc_html($preview) . '</p>';
                }
                if ($truncated) {
                    echo '<a class="continue" href="' . esc_url($url) . '">继续阅读</a>';
                }
                echo '</li>';
            }
            echo '</ul></details>';
        }
        echo '</details>';
    }
    $archive_url = get_permalink();
    if ($selected) {
        $archive_url = add_query_arg('notebook', $selected, $archive_url);
    }
    $links = paginate_links([
        'base' => str_replace('987654321', '%#%', add_query_arg('archive_page', '987654321', $archive_url)),
        'format' => '', 'total' => $query->max_num_pages, 'current' => $page,
        'prev_text' => '上一页', 'next_text' => '下一页',
    ]);
    if ($links) {
        echo '<nav class="pagination" aria-label="时间档案分页"><div class="nav-links">' . $links . '</div></nav>';
    }

}

function nb2046_timeline_order($order, $query) {
    if (!$query->get('nb2046_timeline')) {
        return $order;
    }
    global $wpdb;
    return "COALESCE(NULLIF((SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = {$wpdb->posts}.ID AND meta_key = '_nb2046_created'
        ORDER BY meta_id DESC LIMIT 1), ''), SUBSTRING({$wpdb->posts}.post_date, 1, 10)) DESC, {$wpdb->posts}.ID DESC";
}

add_filter('document_title_parts', function ($parts) {
    if (is_singular('post') && empty($parts['title'])) {
        $parts['title'] = get_the_date();
    }
    return $parts;
});

add_action('wp_head', function () {
    if (!is_singular() || !get_theme_mod('nb2046_seo', true) || defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION')) {
        return;
    }
    $post = get_queried_object();
    if ($post->post_status !== 'publish' || $post->post_password || !get_option('blog_public')) {
        return;
    }
    $title = get_the_title($post) ?: get_the_date('', $post);
    $description = wp_html_excerpt(nb2046_plain(strip_shortcodes($post->post_excerpt ?: $post->post_content)), 160, '…');
    $url = wp_get_canonical_url($post);
    $image = get_the_post_thumbnail_url($post, 'large');
    foreach (['description' => $description, 'twitter:card' => $image ? 'summary_large_image' : 'summary'] as $name => $value) {
        printf('<meta name="%s" content="%s">' . "\n", esc_attr($name), esc_attr($value));
    }
    foreach (['og:title' => $title, 'og:description' => $description, 'og:url' => $url, 'og:type' => is_single() ? 'article' : 'website', 'og:image' => $image] as $property => $value) {
        if ($value) {
            printf('<meta property="%s" content="%s">' . "\n", esc_attr($property), esc_attr($value));
        }
    }
    if (is_single()) {
        $data = ['@context' => 'https://schema.org', '@type' => nb2046_genre($post->ID) === 'poetry' ? ['Article', 'CreativeWork'] : 'BlogPosting',
            'headline' => $title, 'description' => $description, 'url' => $url, 'datePublished' => get_the_date(DATE_W3C, $post),
            'dateModified' => get_the_modified_date(DATE_W3C, $post)];
        if ($image) {
            $data['image'] = $image;
        }
        echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
    }
});
