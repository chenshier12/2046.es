<?php
/* Template Name: 时间档案 */
get_header();
the_post();
?>
<main id="content" class="reading archive">
    <h1><?php the_title(); ?></h1>
    <?php nb2046_timeline(); ?>
</main>
<?php get_footer(); ?>
