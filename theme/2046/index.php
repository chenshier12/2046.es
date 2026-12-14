<?php get_header(); ?>
<div class="wrap main-grid">
    <main id="content" class="stream">
        <?php if (is_search()) : ?>
            <h1><?php echo get_search_query(false) === '' ? '搜索' : '搜索结果'; ?></h1>
            <?php get_search_form(); ?>
        <?php elseif (is_archive()) : ?>
            <h1><?php echo esc_html(is_category() || is_tag() ? single_term_title("", false) : get_the_archive_title()); ?></h1>
            <?php the_archive_description(); ?>
            <?php nb2046_child_categories(); ?>
        <?php else : ?>
            <h1 class="screen-reader-text">首页</h1>
        <?php endif; ?>
        <?php if (is_category(nb2046_category('literature')) && nb2046_category('literature')) { nb2046_work_index(); } ?>
        <?php if (have_posts() && (!is_search() || get_search_query(false) !== '')) : ?>
            <?php while (have_posts()) : the_post(); nb2046_entry(false); endwhile; ?>
            <?php the_posts_pagination(['prev_text' => '上一页', 'next_text' => '下一页']); ?>
        <?php elseif (!is_search() || get_search_query(false) !== '') : ?>
            <p class="empty-state"><?php echo is_search() ? '没有找到相关文章。' : '这个列表暂时没有文章。'; ?></p>
        <?php endif; ?>
    </main>
    <?php get_sidebar(); ?>
</div>
<?php get_footer(); ?>
