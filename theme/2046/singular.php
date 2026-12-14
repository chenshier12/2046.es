<?php
get_header();
while (have_posts()) :
    the_post();
    $genre = nb2046_genre(get_the_ID());
    ?>
    <main id="content" class="reading <?php echo esc_attr($genre ? 'literary ' . $genre : ''); ?>">
        <?php if ($genre) : ?>
            <div class="controls">
                <button type="button" data-reading="-1" aria-label="减小正文字号">A−</button>
                <button type="button" data-reading="1" aria-label="增大正文字号">A+</button>
            </div>
        <?php endif; ?>
        <?php nb2046_entry(true); ?>
        <?php if (!post_password_required() && $genre === 'novel') { nb2046_chapters(); } ?>
        <?php if (comments_open() || get_comments_number()) { comments_template(); } ?>
    </main>
<?php endwhile; ?>
<?php get_footer(); ?>
