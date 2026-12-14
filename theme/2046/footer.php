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
<dialog id="share" aria-labelledby="share-title">
    <header><h2 id="share-title">分享</h2><form method="dialog"><button autofocus aria-label="关闭分享">关闭</button></form></header>
    <button type="button" data-card="poster">文章海报</button>
    <button type="button" data-card="quote">摘录卡片</button>
    <button type="button" data-copy>复制链接</button>
    <button type="button" data-system hidden>系统分享</button>
    <p class="share-link" hidden><label>文章链接 <input readonly></label></p>
    <div data-editor hidden>
        <label data-quote hidden>摘录<textarea rows="4" maxlength="1600"></textarea></label>
        <label>配色 <select data-palette><option value="paper">纸白</option><option value="ink">墨黑</option></select></label>
        <label>比例 <select data-ratio><option value="square">1:1</option><option value="portrait">3:4</option></select></label>
        <label data-cover-label hidden><input type="checkbox" data-cover>使用配图</label>
        <canvas aria-label="分享图片预览"></canvas>
        <button type="button" data-save disabled>保存 PNG</button>
    </div>
    <p role="status"></p>
</dialog>
<?php wp_footer(); ?>
</body>
</html>
