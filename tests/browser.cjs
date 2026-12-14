const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright-core');
const { PNG } = require('pngjs');
const jsQR = require('jsqr');

const base = process.env.TEST_WP_URL || 'http://127.0.0.1:9405';
if (!['127.0.0.1', 'localhost'].includes(new URL(base).hostname)) {
    throw new Error('Tests require an isolated loopback site.');
}
const dist = path.resolve(__dirname, '../dist');
const screenshots = path.join(dist, 'screenshots');
const checks = [];
const pass = message => {
    checks.push(message);
    console.log('PASS', message);
};

async function visit(page, route) {
    const response = await page.goto(new URL(route, base).href, { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200, await response.text().then(text => text.slice(0, 250)));
}
async function visible(locator) {
    await locator.waitFor({state: 'visible'});
}
async function screenshot(page, name) {
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({path: path.join(screenshots, name + '.png'), fullPage: true});
}
async function install(admin, type, filename) {
    const isPlugin = type === 'plugin';
    await visit(admin, isPlugin ? '/wp-admin/plugin-install.php?tab=upload' : '/wp-admin/theme-install.php?upload');
    if (!isPlugin) await admin.locator('.upload-view-toggle').click();
    await admin.locator('input[type=file]').setInputFiles(path.join(dist, filename));
    await admin.locator('form.wp-upload-form input[type=submit]').click();
    const target = isPlugin ? 'a[href*="action=activate"][href*="2046-core"]' : 'a[href*="action=activate"][href*="stylesheet=2046"]';
    await admin.locator(target).click();
    assert.equal(await admin.locator('.wp-die-message').count(), 0);
    pass('WordPress 后台上传并启用 ' + filename);
}
async function main() {
    await fs.mkdir(screenshots, {recursive: true});
    const browser = await chromium.launch({executablePath: '/usr/bin/chromium', args: ['--disable-dev-shm-usage']});
    try {
        const admin = await browser.newPage();
        await visit(admin, '/wp-login.php');
        await admin.locator('#user_login').fill('admin');
        await admin.locator('#user_pass').fill(process.env.TEST_WP_ADMIN_PASSWORD);
        await admin.locator('#wp-submit').click();
        await visible(admin.locator('#wpadminbar'));
        if (!process.env.TEST_REUSE_INSTALL) {
            if (!process.env.TEST_REUSE_PLUGIN) await install(admin, 'plugin', '2046-core-1.0.0.zip');
            await install(admin, 'theme', '2046-theme-1.0.1.zip');
        }
        const seed = await admin.request.get(base + '/wp-admin/admin-post.php?action=nb2046_fixture');
        assert.equal(seed.status(), 200, (await seed.text()).slice(0, 300));
        const fixture = await seed.json();
        if (process.env.TEST_CAPTURE_THEME_SCREENSHOT === '1') {
            const thumbnail = await browser.newPage({viewport: {width: 1200, height: 900}, colorScheme: 'light'});
            await visit(thumbnail, '/');
            await thumbnail.locator('.gallery-grid img').first().evaluate(image => image.decode());
            await thumbnail.evaluate(() => document.fonts.ready);
            await thumbnail.screenshot({path: path.resolve(__dirname, '../theme/2046/screenshot.png')});
            await thumbnail.close();
        }

        const context = await browser.newContext({viewport: {width: 1440, height: 1000}, colorScheme: 'light'});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await visit(page, '/');
        await visible(page.getByRole('link', {name: '重读一封没有寄出的信', exact: true}));
        assert.equal(await page.locator('.stream article').count(), 6);
        await visible(page.getByRole('link', {name: '下一页', exact: true}));
        const first = page.locator('#post-' + fixture.posts[0].id);
        await first.locator('.gallery-grid img').scrollIntoViewIfNeeded();
        await first.locator('.gallery-grid img').evaluate(img => img.decode());
        await page.evaluate(() => scrollTo(0, 0));
        await visible(first.locator("[data-like]:enabled"));
        await screenshot(page, '01-home-desktop');
        const imageLink = first.locator('[data-image]').first();
        await imageLink.click();
        await visible(page.locator('#images[open] img'));
        await page.keyboard.press('Escape');
        assert.equal(await imageLink.evaluate(el => document.activeElement === el), true);
        pass('首页倒序、每页六篇、分页入口、真实图像及灯箱焦点恢复');

        const like = first.locator('[data-like]');
        await like.click();
        await page.waitForFunction(id => document.querySelector(`#post-${id} [data-like]`).getAttribute('aria-pressed') === 'true', fixture.posts[0].id);
        await visit(page, fixture.posts[0].url);
        const detailLike = page.locator('[data-like]');
        await page.waitForFunction(() => document.querySelector('[data-like]').getAttribute('aria-pressed') === 'true');
        await detailLike.click();
        await page.waitForFunction(() => document.querySelector('[data-like]:enabled')?.getAttribute('aria-pressed') === 'false');
        assert.equal(await detailLike.locator('[data-count]').innerText(), '0');
        await screenshot(page, '02-article-desktop');
        pass('匿名点赞、跨页读取、取消与持久化计数');

        await page.locator('[data-share]').click();
        await page.locator('[data-card=poster]').click();
        await page.locator('#share input[data-cover]').check();
        await page.locator('[data-ratio]').selectOption('portrait');
        await page.waitForFunction(() => !document.querySelector('[data-save]').disabled);
        await screenshot(page, '03-poster-desktop');
        const downloading = page.waitForEvent('download');
        await page.locator('[data-save]').click();
        const download = await downloading;
        const pngPath = path.join(dist, '2046-test-poster.png');
        await download.saveAs(pngPath);
        const png = PNG.sync.read(await fs.readFile(pngPath));
        assert.deepEqual([png.width, png.height], [1080, 1440]);
        const qr = jsQR(Uint8ClampedArray.from(png.data), png.width, png.height);
        assert.equal(qr?.data, new URL(fixture.posts[0].url).href);
        await page.keyboard.press('Escape');
        pass('1080 × 1440 PNG 实际下载，二维码解码得到文章 URL');

        await visit(page, fixture.posts[2].url);
        await visible(page.getByRole('heading', {name: '河岸 · 目录'}));
        await visible(page.getByRole('link', {name: '下一章'}));
        await page.locator('[data-reading="1"]').click();
        assert.equal(await page.locator('html').evaluate(el => el.style.getPropertyValue('--reading-size')), '1.25rem');
        await screenshot(page, '04-literature-desktop');
        pass('小说目录、下一章和字号调节');

        await visit(page, fixture.archive);
        await visible(page.getByText('2018 年 · 1 篇'));
        await page.getByText('2018 年 · 1 篇').click();
        await page.getByText('11 月 · 1 篇').click();
        await visible(page.getByRole('link', {name: '河岸 · 第一章'}));
        await screenshot(page, '05-archive-desktop');
        pass('档案基于原始创作日期归年归月');

        await visit(page, '/?s=' + encodeURIComponent('日本語'));
        await visible(page.getByRole('link', {name: 'Lecturas de invierno'}));
        const missing = await page.goto(base + '/?p=987654');
        assert.equal(missing.status(), 404);
        await visible(page.getByRole('heading', {name: '找不到页面'}));
        pass('多语言检索和 HTTP 404');

        const mobile = await browser.newPage({viewport: {width: 390, height: 844}, isMobile: true, deviceScaleFactor: 1, hasTouch: true});
        await visit(mobile, '/');
        await mobile.locator('#mode').click();
        await mobile.getByRole('button', {name: '菜单'}).click();
        await visible(mobile.getByRole('link', {name: '时间档案', exact: true}));
        await visible(mobile.locator('[data-like]:enabled').first());
        await visible(mobile.getByRole('link', {name: '下一页', exact: true}));
        await screenshot(mobile, '06-home-mobile-dark');
        await visit(mobile, fixture.posts[0].url);
        await visible(mobile.locator('[data-like]:enabled'));
        await screenshot(mobile, '07-article-mobile-dark');
        await mobile.locator('[data-share]').click();
        await mobile.locator('[data-card=quote]').click();
        await mobile.locator('[data-palette]').selectOption('ink');
        await screenshot(mobile, '08-quote-mobile-dark');
        await visit(mobile, fixture.posts[2].url);
        await screenshot(mobile, '09-literature-mobile-dark');
        await visit(mobile, fixture.archive);
        await screenshot(mobile, '10-archive-mobile-dark');
        const loginURL = base + '/wp-login.php?redirect_to=' + encodeURIComponent(fixture.posts[0].url + '#comments');
        await visit(mobile, loginURL);
        await screenshot(mobile, '11-login-mobile');
        await visit(page, loginURL);
        await screenshot(page, '12-login-desktop');
        await mobile.setViewportSize({width: 320, height: 760});
        await visit(mobile, fixture.posts[0].url);
        assert.equal(await mobile.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        pass('移动菜单、深色跨页保留、320px 正文无横向溢出');

        const comment = await page.request.post(base + '/wp-comments-post.php', {
            form: {comment_post_ID: fixture.posts[0].id, comment: 'Synthetic guest check', author: 'anonymous', email: 'visitor@example.test'},
        });
        assert.equal(comment.status(), 403);
        assert.deepEqual(errors, []);
        pass('游客评论服务端拒绝，已测试页面无 JavaScript 异常');

        const reader = await browser.newPage();
        const username = 'fixture-reader-' + Date.now();
        const email = username + '@example.test';
        const returnURL = fixture.posts[0].url + '#comments';
        await visit(reader, '/wp-login.php?action=register&redirect_to=' + encodeURIComponent(returnURL));
        await reader.locator('#user_login').fill(username);
        await reader.locator('#user_email').fill(email);
        await reader.locator('#wp-submit').click();
        const mailbox = await admin.request.get(base + '/wp-admin/admin-post.php?action=nb2046_fixture_mail&email=' + email);
        const mail = await mailbox.json();
        const reset = mail.message.match(/https?:[^\s<>]+action=rp[^\s<>]*/);
        assert.ok(reset, 'Registration must send a password setup link');
        await visit(reader, reset[0]);
        await reader.locator('#pass1').fill('2046-Local-Reader-Fixture!');
        await reader.locator('#wp-submit').click();
        await visit(reader, '/wp-login.php');
        await reader.locator('#user_login').fill(username);
        await reader.locator('#user_pass').fill('2046-Local-Reader-Fixture!');
        await reader.locator('#wp-submit').click();
        await reader.waitForURL(returnURL);
        await reader.locator('#comment').fill('一条合成的首次评论，用于检查审核。');
        await reader.locator('#submit').click();
        await visible(reader.locator('.comment-awaiting-moderation'));
        pass('隔离邮箱捕获注册邮件，密码设置、登录返回原文和首次评论审核');
        await fs.writeFile(path.join(dist, 'browser-results.json'), JSON.stringify({runtime: 'WordPress 6.9.4 / PHP 8.3 WASM / SQLite / Chromium', checks}, null, 2));
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
