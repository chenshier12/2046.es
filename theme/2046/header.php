<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#content">跳到正文</a>
<header class="masthead">
    <div class="wrap">
        <a class="brand" href="<?php echo esc_url(home_url('/')); ?>"><strong>2046.</strong><span>笔记空间</span></a>
        <nav class="site-navigation" id="site-nav" aria-label="主导航">
            <?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'depth' => 2, 'fallback_cb' => 'nb2046_default_menu']); ?>
        </nav>
        <div class="controls">
            <button type="button" class="menu-toggle" aria-controls="site-nav" aria-expanded="false">菜单</button>
            <a href="<?php echo esc_url(home_url('/?s=')); ?>" aria-label="搜索">搜索</a>
            <button type="button" id="mode" aria-label="切换深浅色模式" aria-pressed="false">◐</button>
        </div>
    </div>
</header>
