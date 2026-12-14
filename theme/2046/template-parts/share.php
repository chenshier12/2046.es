<?php
$share_options = [
    ['data-card="poster" aria-pressed="false"', '文章海报', '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m3 17 5-5 4 4 4-6 5 7"/>'],
    ['data-card="quote" aria-pressed="false"', '摘录卡片', '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 10h10M7 14h7"/>'],
    ['data-copy', '复制链接', '<path d="M10 13a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-2 2m3 5a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l2-2"/>'],
    ['data-system hidden', '系统分享', '<path d="M12 15V3m-4 4 4-4 4 4M5 11H4v9h16v-9h-1"/>'],
];
?>
<dialog id="share" class="share-dialog" aria-labelledby="share-title">
    <header class="share-heading">
        <h2 id="share-title">分享</h2>
        <form method="dialog">
            <button type="submit" class="dialog-close" autofocus aria-label="关闭分享"><span aria-hidden="true">×</span></button>
        </form>
    </header>
    <div class="share-options" role="group" aria-label="分享方式">
        <?php foreach ($share_options as [$attributes, $label, $icon]) : ?>
            <button type="button" class="share-option" <?php echo $attributes; ?>>
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><?php echo $icon; ?></svg>
                <span><?php echo esc_html($label); ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <p class="share-status" role="status" aria-atomic="true"></p>
    <p class="share-link" hidden><label>文章链接 <input type="url" readonly></label></p>
    <div class="share-editor" data-editor hidden>
        <label class="share-excerpt" data-quote hidden>摘录<textarea rows="4" maxlength="1600"></textarea></label>
        <div class="share-settings">
            <label>配色 <select data-palette><option value="paper">纸白</option><option value="ink">墨黑</option></select></label>
            <label>比例 <select data-ratio><option value="square">1:1</option><option value="portrait">3:4</option></select></label>
            <label data-cover-label hidden><input type="checkbox" data-cover> 使用配图</label>
        </div>
        <canvas aria-label="分享图片预览" role="img"></canvas>
        <button type="button" class="share-save" data-save disabled>保存 PNG</button>
    </div>
</dialog>
