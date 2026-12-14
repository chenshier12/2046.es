<aside class="sidebar" aria-label="文章索引">
    <?php
    $categories = get_categories(['parent' => 0]);
    if ($categories) {
        echo '<section><h2>笔记本</h2><ul>';
        wp_list_categories(['title_li' => '', 'depth' => 2, 'exclude' => get_option('default_category')]);
        echo '</ul></section>';
    }
    $years = wp_get_archives(['type' => 'yearly', 'limit' => 12, 'echo' => false]);
    if ($years) {
        echo '<section><h2>年份</h2><ul>' . $years . '</ul></section>';
    }
    if (get_tags()) {
        echo '<section><h2>标签</h2>';
        wp_tag_cloud(['smallest' => 13, 'largest' => 13, 'unit' => 'px', 'number' => 24]);
        echo '</section>';
    }
    ?>
</aside>
