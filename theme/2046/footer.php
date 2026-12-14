<footer class="foot">
    <div class="wrap">
        <?php wp_nav_menu(['theme_location' => 'footer', 'container' => false, 'fallback_cb' => 'nb2046_footer_menu']); ?>
    </div>
</footer>
<dialog id="images" class="image-dialog" aria-labelledby="image-title">
    <header><h2 id="image-title">图片</h2><form method="dialog"><button autofocus aria-label="关闭图片">关闭</button></form></header>
    <figure><img alt=""></figure>
    <button type="button" data-prev>上一张</button>
    <button type="button" data-zoom aria-pressed="false">放大</button>
    <button type="button" data-next>下一张</button>
    <p role="status"></p>
</dialog>
<?php if (nb2046_share_available()) { get_template_part('template-parts/share'); } ?>
<?php wp_footer(); ?>
</body>
</html>
