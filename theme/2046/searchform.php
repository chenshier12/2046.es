<form role="search" method="get" class="search-form" action="<?php echo esc_url(home_url('/')); ?>">
    <label><span class="screen-reader-text">搜索文章</span><input type="search" name="s" value="<?php echo esc_attr(get_search_query(false)); ?>" placeholder="搜索文章"></label>
    <button>搜索</button>
    <?php if (get_search_query(false) !== '') : ?><a href="<?php echo esc_url(home_url('/?s=')); ?>">清除</a><?php endif; ?>
</form>
