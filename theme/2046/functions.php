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
    wp_enqueue_style('nb2046', get_stylesheet_uri(), [], '1.0.0');
    wp_enqueue_script('nb2046-mode', get_theme_file_uri('assets/mode.js'), [], '1.0.0');
    wp_enqueue_script('nb2046-qr', get_theme_file_uri('assets/qrcode.js'), [], '1.4.4', true);
    wp_enqueue_script('nb2046', get_theme_file_uri('assets/site.js'), ['nb2046-qr'], '1.0.0', true);
    wp_add_inline_script('nb2046', 'window.nb2046 = ' . wp_json_encode([
        'likes' => function_exists('nb2046_like_endpoint') ? rest_url('2046/v1/likes') : '',
    ], JSON_HEX_TAG) . ';', 'before');
    if (is_singular() && comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
    }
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
    foreach (['short' => ['短文上限', 500], 'long' => ['长文起点', 1500], 'excerpt' => ['长文节选字数', 800]] as $key => [$label, $default]) {
        $customizer->add_setting('nb2046_' . $key, ['default' => $default, 'sanitize_callback' => 'absint']);
        $customizer->add_control('nb2046_' . $key, [
            'section' => 'nb2046', 'label' => $label, 'type' => 'number', 'input_attrs' => ['min' => 1, 'max' => 10000],
        ]);
    }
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

function nb2046_length($text) {
    // For spaced languages, count words. Count CJK characters individually.
    return preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]|[^\s\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]+/u', $text);
}

function nb2046_excerpt_html($html) {
    $short = max(1, absint(get_theme_mod('nb2046_short', 500)));
    $long = max($short, absint(get_theme_mod('nb2046_long', 1500)));
    $length = nb2046_length(nb2046_plain($html));
    if ($length <= $short) {
        return [$html, false];
    }
    $target = $length > $long ? max($short, absint(get_theme_mod('nb2046_excerpt', 800))) : $short;
    if (!class_exists('DOMDocument')) {
        return [wpautop(esc_html(wp_trim_words(nb2046_plain($html), $target))), true];
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $body = $doc->getElementsByTagName('body')->item(0);
    $result = '';
    $count = 0;
    foreach ($body->childNodes as $node) {
        $result .= $doc->saveHTML($node);
        $count += nb2046_length($node->textContent);
        if ($count >= $target) {
            $remaining = $node->nextSibling;
            while ($remaining && trim($remaining->textContent) === '' && $remaining->nodeType !== XML_ELEMENT_NODE) {
                $remaining = $remaining->nextSibling;
            }
            return [$result, (bool) $remaining];
        }
    }
    return [$result, false];
}

function nb2046_media($html) {
    $processor = new WP_HTML_Tag_Processor($html);
    $images = [];
    while ($processor->next_tag('IMG')) {
        $src = $processor->get_attribute('src');
        if (!$src || isset($images[$src]) || !esc_url($src)) {
            continue;
        }
        $attachment = 0;
        if (preg_match('/\bwp-image-(\d+)\b/', (string) $processor->get_attribute('class'), $match)) {
            $attachment = absint($match[1]);
        }
        $alt = (string) $processor->get_attribute('alt');
        $fallback = '<img loading="lazy" decoding="async" src="' . esc_url($src) . '" alt="' . esc_attr($alt) . '"';
        foreach (['srcset', 'sizes', 'width', 'height'] as $name) {
            $value = $processor->get_attribute($name);
            if (is_string($value) && $value !== '') {
                $fallback .= ' ' . $name . '="' . esc_attr($value) . '"';
            }
        }
        $images[$src] = [
            'full' => $attachment ? (wp_get_attachment_image_url($attachment, 'full') ?: $src) : $src,
            'image' => ($attachment ? wp_get_attachment_image($attachment, 'large', false, ['loading' => 'lazy']) : '') ?: $fallback . '>',
            'alt' => $alt,
        ];
    }
    return $images;
}

function nb2046_gallery($images) {
    $count = count($images);
    if (!$count) {
        return;
    }
    printf('<div class="gallery-grid" data-columns="%d">', $count === 1 ? 1 : ($count <= 4 ? 2 : 3));
    $index = 0;
    foreach ($images as $image) {
        ++$index;
        printf('<a data-image data-alt="%s" href="%s"%s>', esc_attr($image['alt']), esc_url($image['full']), $index > 9 ? ' hidden' : '');
        if ($index <= 9) {
            echo $image['image'];
        }
        if ($index === 9 && $count > 9) {
            echo '<span class="more-images">+' . esc_html($count - 9) . '</span>';
        }
        echo '</a>';
    }
    echo '</div>';
}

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
    $images = [];
    $truncated = false;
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
            if ($genre === 'poetry') {
                echo nb2046_content_html($id, $genre);
            } else {
                the_content();
                wp_link_pages();
            }
        } else {
            $html = nb2046_content_html($id, $genre);
            $images = nb2046_media($html);
            $html = preg_replace('~<img\b[^>]*>~i', '', $html);
            [$excerpt, $truncated] = nb2046_excerpt_html($html);
            echo $excerpt;
        }
        ?>
        </div>
        <?php
        if (!$single) {
            nb2046_gallery($images);
        }
        if ($truncated) {
            echo '<p><a class="continue" href="' . esc_url($url) . '">继续阅读</a></p>';
        }
        if ($show_actions) :
            $cover = get_the_post_thumbnail_url($id, 'large');
            if (!$cover && $images) {
                $cover = reset($images)['full'];
            }
            ?>
            <div class="actions">
                <?php if (function_exists('nb2046_like_endpoint')) : ?>
                    <button type="button" data-like="<?php echo esc_attr($id); ?>" aria-pressed="false" disabled><span aria-hidden="true">♡</span> <span data-count></span><span class="screen-reader-text">点赞</span></button>
                <?php endif; ?>
                <?php if (comments_open() || get_comments_number()) : ?>
                    <a href="<?php echo esc_url($url . '#comments'); ?>">评论 <?php echo esc_html(get_comments_number()); ?></a>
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
        echo '<form method="get" action="' . esc_url(get_permalink()) . '">';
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
    $query = [
        'numberposts' => -1, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
        'update_post_term_cache' => false,
    ];
    if ($selected) {
        $query['cat'] = $selected;
    }
    $ids = get_posts($query);
    if (!$ids) {
        echo '<p>这个分类暂时没有可归档的文章。</p>';
        return;
    }
    _prime_post_caches($ids, false, true);
    $years = [];
    foreach ($ids as $id) {
        $date = get_post_meta($id, '_nb2046_created', true) ?: get_the_date('Y-m-d', $id);
        $years[substr($date, 0, 4)][substr($date, 5, 2)][] = [$date, $id];
    }
    krsort($years);
    foreach ($years as $year => $months) {
        krsort($months);
        printf('<details><summary>%s 年 · %d 篇</summary>', esc_html($year), array_sum(array_map('count', $months)));
        foreach ($months as $month => $entries) {
            rsort($entries);
            printf('<details><summary>%d 月 · %d 篇</summary><ul>', (int) $month, count($entries));
            foreach ($entries as [$date, $id]) {
                $title = get_the_title($id) ?: wp_html_excerpt(nb2046_plain(strip_shortcodes(get_post_field('post_content', $id))), 75, '…');
                printf('<li><time datetime="%s">%s</time><a href="%s">%s</a></li>', esc_attr($date), esc_html($date), esc_url(get_permalink($id)), esc_html($title ?: '无题'));
            }
            echo '</ul></details>';
        }
        echo '</details>';
    }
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
