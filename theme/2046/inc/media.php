<?php
if (!defined('ABSPATH')) {
    exit;
}

function nb2046_caption_map($html) {
    if (!class_exists('DOMDocument') || !preg_match('/figcaption|wp-caption-text/i', $html)) {
        return [];
    }
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $path = new DOMXPath($document);
    $captions = [];
    foreach ($path->query('//figcaption | //*[contains(concat(" ", normalize-space(@class), " "), " wp-caption-text ")]') as $caption) {
        $image = $path->query('.//img', $caption->parentNode)->item(0);
        if ($image) {
            $captions[$image->getAttribute('src')] = trim($caption->textContent);
        }
    }
    return $captions;
}

function nb2046_attachment_for_image($image, $src) {
    if (preg_match('/\bwp-image-(\d+)\b/', (string) $image->get_attribute('class'), $match)) {
        return absint($match[1]);
    }
    if ($image->get_attribute('srcset')) {
        return 0;
    }

    // Classic Editor posts may link straight to a local upload without an attachment class.
    $uploads = trailingslashit(wp_get_upload_dir()['baseurl']);
    if (!str_starts_with($src, $uploads)) {
        return 0;
    }
    $url = strtok($src, '?#');
    return attachment_url_to_postid($url);
}

function nb2046_media($html, $post_id) {
    $processor = new WP_HTML_Tag_Processor($html);
    $captions = nb2046_caption_map($html);
    $images = [];
    $featured = get_post_thumbnail_id($post_id);
    while ($processor->next_tag('IMG')) {
        $src = $processor->get_attribute('src');
        if (!is_string($src) || isset($images[$src]) || !esc_url($src)) {
            continue;
        }
        $attachment = nb2046_attachment_for_image($processor, $src);
        $images[$src] = [
            'id' => $attachment,
            'src' => $src,
            'full' => ($attachment ? wp_get_attachment_image_url($attachment, 'full') : false) ?: $src,
            'alt' => (string) $processor->get_attribute('alt'),
            'caption' => $captions[$src] ?? '',
            'width' => absint($processor->get_attribute('width')),
            'height' => absint($processor->get_attribute('height')),
            'srcset' => (string) $processor->get_attribute('srcset'),
        ];
    }
    $featured_url = $featured ? wp_get_attachment_image_url($featured, 'full') : false;
    if ($featured_url && !nb2046_has_featured_image($html, $featured)) {
        $images = [$featured_url => [
            'id' => $featured, 'src' => $featured_url, 'full' => $featured_url,
            'alt' => get_post_meta($featured, '_wp_attachment_image_alt', true),
            'caption' => '', 'width' => 0, 'height' => 0, 'srcset' => '',
        ]] + $images;
    }
    return $images;
}

function nb2046_has_featured_image($html, $id) {
    $processor = new WP_HTML_Tag_Processor($html);
    $urls = array_filter(array_map(static fn ($size) => wp_get_attachment_image_url($id, $size), ['thumbnail', 'medium', 'medium_large', 'large', 'full']));
    while ($processor->next_tag('IMG')) {
        if ($processor->has_class('wp-image-' . $id) || in_array($processor->get_attribute('src'), $urls, true)) {
            return true;
        }
    }
    return false;
}

function nb2046_featured_image($post_id, $html) {
    $id = get_post_thumbnail_id($post_id);
    if (!$id || nb2046_has_featured_image($html, $id)) {
        return false;
    }
    echo '<figure class="entry-featured">';
    echo wp_get_attachment_image($id, 'large', false, [
        'sizes' => '(max-width: 780px) calc(100vw - 32px), 700px',
        'loading' => 'eager',
        'fetchpriority' => 'high',
    ]);
    echo '</figure>';
    return true;
}

function nb2046_reserve_image_space($processor, $known = false) {
    $width = absint($processor->get_attribute('width'));
    $height = absint($processor->get_attribute('height'));
    if (!$width || !$height) {
        return;
    }
    $srcset = (string) $processor->get_attribute('srcset');
    $id = nb2046_attachment_for_image($processor, (string) $processor->get_attribute('src'));
    if (!$known && !$id && !preg_match_all('/(\d+)w(?:\s*,|$)/', $srcset, $variants)) {
        return;
    }
    $ratio_width = $width;
    $ratio_height = $height;
    if ($id && !$known) {
        $metadata = wp_get_attachment_metadata($id);
        if (!empty($metadata['width']) && !empty($metadata['height'])) {
            $width = min($width, (int) $metadata['width']);
            $ratio_width = (int) $metadata['width'];
            $ratio_height = (int) $metadata['height'];
        }
    } elseif (!empty($variants[1])) {
        $width = min($width, (int) max($variants[1]));
    }
    $style = rtrim((string) $processor->get_attribute('style'), '; ');
    $processor->set_attribute('style', $style . ($style === '' ? '' : ';')
        . "--nb-image-width:{$width}px;--nb-image-ratio:auto {$ratio_width}/{$ratio_height}");
}

function nb2046_prepare_detail_images($html, $has_featured) {
    $opening = !$has_featured && preg_match('/<img\b/i', $html, $match, PREG_OFFSET_CAPTURE)
        && preg_match('/^.{0,400}$/usD', nb2046_plain(substr($html, 0, $match[0][1])));
    $processor = new WP_HTML_Tag_Processor($html);
    while ($processor->next_tag('IMG')) {
        nb2046_reserve_image_space($processor);
        $width = absint($processor->get_attribute('width'));
        if ($opening && (!$width || $width >= 240)) {
            $processor->set_attribute('loading', 'eager');
            $processor->set_attribute('fetchpriority', 'high');
        } else {
            $processor->set_attribute('loading', 'lazy');
            if ($processor->get_attribute('fetchpriority') === 'high') {
                $processor->remove_attribute('fetchpriority');
            }
        }
        $opening = false;
    }
    return $processor->get_updated_html();
}

// The theme provides explicit slot widths without the browser's auto-size placeholder.
add_filter('wp_img_tag_add_auto_sizes', static fn ($enabled) => is_admin() ? $enabled : false);

function nb2046_gallery_image($image, $columns, $priority) {
    // Match the timeline column widths on small and large screens.
    $gaps = ($columns - 1) * 6;
    $sizes = sprintf('(max-width: 780px) calc((100vw - %dpx) / %d), (max-width: 1120px) %dvw, %dpx',
        32 + $gaps, $columns, (int) ceil(74 / $columns), (int) ceil((780 - $gaps) / $columns));
    $attributes = [
        'loading' => $priority ? 'eager' : 'lazy', 'decoding' => 'async',
        'fetchpriority' => $priority ? 'high' : 'auto', 'sizes' => $sizes,
    ];
    if ($image['id']) {
        $rendered = wp_get_attachment_image($image['id'], 'large', false, $attributes + ['alt' => $image['alt']]);
        if ($rendered) {
            $processor = new WP_HTML_Tag_Processor($rendered);
            if ($processor->next_tag('IMG')) {
                nb2046_reserve_image_space($processor, true);
            }
            return $processor->get_updated_html();
        }
    }

    $attributes['src'] = esc_url_raw($image['src']);
    $attributes['alt'] = $image['alt'];
    if ($image['srcset'] !== '') {
        $attributes['srcset'] = $image['srcset'];
    } else {
        unset($attributes['sizes']);
    }
    foreach (['width', 'height'] as $name) {
        if ($image[$name]) {
            $attributes[$name] = $image[$name];
        }
    }
    $tag = '<img';
    foreach ($attributes as $name => $value) {
        $tag .= ' ' . $name . '="' . esc_attr($value) . '"';
    }
    $processor = new WP_HTML_Tag_Processor($tag . '>');
    if ($processor->next_tag('IMG')) {
        nb2046_reserve_image_space($processor);
    }
    return $processor->get_updated_html();
}

function nb2046_gallery($images) {
    static $priority_available = true;
    $count = count($images);
    $columns = $count === 1 ? 1 : ($count <= 4 ? 2 : 3);
    printf('<div class="gallery-grid" data-columns="%d">', $columns);
    $index = 0;
    foreach ($images as $image) {
        ++$index;
        printf('<figure%s><a data-image data-alt="%s" aria-label="%s" href="%s">',
            $index > 9 ? ' hidden' : '', esc_attr($image['alt']), esc_attr($image['alt'] ?: '查看图片 ' . $index), esc_url($image['full']));
        if ($index <= 9) {
            echo nb2046_gallery_image($image, $columns, $priority_available);
            $priority_available = false;
        }
        if ($index === 9 && $count > 9) {
            echo '<span class="more-images" aria-hidden="true">+' . esc_html($count - 9) . '</span>';
        }
        echo '</a>';
        if ($index <= 9 && $image['caption'] !== '') {
            echo '<figcaption>' . esc_html($image['caption']) . '</figcaption>';
        }
        echo '</figure>';
    }
    echo '</div>';
}

// Give WordPress recognizable attachment IDs before its native content image pass.
add_filter('the_content', function ($html) {
    $processor = new WP_HTML_Tag_Processor($html);
    while ($processor->next_tag('IMG')) {
        $src = $processor->get_attribute('src');
        if (is_string($src) && $src !== '' && !preg_match('/\bwp-image-\d+\b/', (string) $processor->get_attribute('class'))) {
            $id = nb2046_attachment_for_image($processor, $src);
            if ($id) {
                $processor->add_class('wp-image-' . $id);
            }
        }
    }
    return $processor->get_updated_html();
}, 11);

add_filter('wp_content_img_tag', function ($tag, $context) {
    if ($context !== 'the_content' || !is_singular()) {
        return $tag;
    }
    $processor = new WP_HTML_Tag_Processor($tag);
    if (!$processor->next_tag('IMG')) {
        return $tag;
    }
    $sizes = (string) $processor->get_attribute('sizes');
    if (preg_match('/^(auto,\s*)?\(max-width: \d+px\) 100vw, (\d+)px$/', $sizes, $match) && (int) $match[2] > 700) {
        $processor->set_attribute('sizes', $match[1] . '(max-width: 780px) calc(100vw - 32px), 700px');
    }
    return $processor->get_updated_html();
}, 10, 2);
