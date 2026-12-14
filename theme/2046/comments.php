<?php if (post_password_required()) { return; } ?>
<section id="comments" class="comments" aria-labelledby="comments-title">
    <h2 id="comments-title">评论</h2>
    <?php if (have_comments()) : ?>
        <ol><?php wp_list_comments(['style' => 'ol', 'avatar_size' => 0]); ?></ol>
        <?php the_comments_pagination(); ?>
    <?php endif; ?>
    <?php comment_form([
        'title_reply' => '发表评论',
        'label_submit' => '提交评论',
        'logged_in_as' => '<p>' . esc_html(wp_get_current_user()->display_name) . ' · <a href="' . esc_url(wp_logout_url(get_permalink())) . '">退出</a></p>',
        'must_log_in' => '<p>请<a href="' . esc_url(wp_login_url(get_permalink() . '#comments')) . '">登录</a>'
            . (get_option('users_can_register') ? '或<a href="' . esc_url(add_query_arg('redirect_to', get_permalink() . '#comments', wp_registration_url())) . '">注册</a>' : '') . '后发表评论。</p>',
        'comment_field' => '<p><label for="comment">评论内容</label><textarea id="comment" name="comment" rows="5" required></textarea></p>',
    ]); ?>
</section>
