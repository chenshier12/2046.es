<?php get_header(); ?>
<main id="content" class="reading">
    <h1>找不到页面</h1>
    <p>可以搜索文章，或<a href="<?php echo esc_url(home_url('/')); ?>">返回首页</a>。</p>
    <?php get_search_form(); ?>
</main>
<?php get_footer(); ?>
