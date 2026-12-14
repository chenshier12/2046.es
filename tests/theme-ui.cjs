const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright-core');
const { PNG } = require('pngjs');
const jsQR = require('jsqr');

const base = new URL(process.env.TEST_WP_URL || 'http://127.0.0.1:9405');
if (!['127.0.0.1', 'localhost'].includes(base.hostname)) {
    throw new Error('Tests require an isolated loopback site.');
}
const output = path.join(__dirname, '../dist/theme-ui');
const checks = [];

async function visit(page, route) {
    const response = await page.goto(new URL(route, base).href, {waitUntil: 'domcontentloaded'});
    assert.equal(response.status(), 200, route);
}
async function capture(page, name) {
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({path: path.join(output, name + '.png')});
}
async function noOverflow(page) {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), page.url());
}
function pass(message) {
    checks.push(message);
    console.log('PASS', message);
}
async function getFixture(admin, action) {
    const result = await admin.request.get(new URL('/wp-admin/admin-post.php?action=' + action, base).href);
    assert.equal(result.status(), 200);
    return result.json();
}
async function saveCard(page, name, url, size) {
    const pending = page.waitForEvent('download');
    await page.locator('[data-save]').click();
    const file = path.join(output, name + '.png');
    await (await pending).saveAs(file);
    const png = PNG.sync.read(await fs.readFile(file));
    assert.deepEqual([png.width, png.height], size);
    assert.equal(jsQR(Uint8ClampedArray.from(png.data), png.width, png.height)?.data, url);
}
async function verifyImage(locator) {
    await locator.scrollIntoViewIfNeeded();
    await locator.evaluate(image => image.decode());
    const measured = await locator.evaluate(image => {
        const {width, height} = image.getBoundingClientRect();
        return {
            width, height, naturalWidth: image.naturalWidth, naturalHeight: image.naturalHeight,
            source: image.currentSrc, left: image.getBoundingClientRect().left, right: image.getBoundingClientRect().right,
        };
    });
    assert.ok(measured.width > 0 && measured.height > 0);
    assert.ok(measured.left >= 0 && measured.right <= locator.page().viewportSize().width + 1);
    if (measured.naturalWidth < 100) {
        assert.ok(measured.width <= measured.naturalWidth + 1, JSON.stringify(measured));
    }
    assert.ok(Math.abs(measured.width * measured.naturalHeight / measured.naturalWidth - measured.height) < 1.5);
    return measured;
}

async function main() {
    await fs.mkdir(output, {recursive: true});
    const browser = await chromium.launch({executablePath: '/usr/bin/chromium', args: ['--disable-dev-shm-usage']});
    const metrics = {};
    try {
        const admin = await browser.newPage({viewport: {width: 1440, height: 900}});
        await visit(admin, '/wp-login.php');
        await admin.locator('#user_login').fill('admin');
        await admin.locator('#user_pass').fill(process.env.TEST_WP_ADMIN_PASSWORD);
        await admin.locator('#wp-submit').click();
        await admin.locator('#wpadminbar').waitFor();
        const fixture = await getFixture(admin, 'nb2046_fixture');
        await visit(admin, '/wp-admin/themes.php');
        const preview = admin.locator('.theme.active .theme-screenshot img');
        await preview.evaluate(image => image.decode());
        assert.deepEqual(await preview.evaluate(image => [image.naturalWidth, image.naturalHeight]), [1200, 900]);
        await capture(admin, 'admin-theme-preview');
        pass('后台活动主题加载真实首页截图，原图 1200 × 900');

        for (const width of [375, 768, 1440]) {
            const context = await browser.newContext({
                viewport: {width, height: 900}, deviceScaleFactor: 1, reducedMotion: 'reduce', colorScheme: 'light',
                permissions: ['clipboard-read', 'clipboard-write'],
            });
            const external = [];
            await context.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.origin === base.origin) return route.continue();
                external.push([route.request().resourceType(), url.hostname]);
                return route.abort();
            });
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
            await visit(page, '/');
            await noOverflow(page);
            const first = page.locator('#post-' + fixture.posts[0].id);
            assert.equal(await first.locator('.actions a[href$="#comments"]').innerText(), '评论');
            const priorityImage = page.locator('.stream .gallery-grid img').first();
            assert.equal(await priorityImage.getAttribute('loading'), 'eager');
            assert.equal(await priorityImage.getAttribute('fetchpriority'), 'high');
            const image = first.locator('.gallery-grid img');
            assert.ok(await image.getAttribute('srcset'));
            metrics[width] = {timelineImage: await verifyImage(image)};
            await page.evaluate(() => scrollTo(0, 0));
            await capture(page, `home-${width}`);

            const trigger = first.locator('[data-share]');
            await trigger.focus();
            await page.keyboard.press('Enter');
            const dialog = page.locator('#share');
            await dialog.waitFor({state: 'visible'});
            assert.equal(await page.evaluate(() => document.activeElement.getAttribute('aria-label')), '关闭分享');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.dataset.card), 'poster');
            const box = await dialog.boundingBox();
            if (width === 375) assert.ok(Math.abs(box.y + box.height - 900) < 2 && box.width === width);
            else assert.ok(Math.abs(box.x + box.width / 2 - width / 2) < 2 && box.width < 550);
            assert.equal(await dialog.locator('[data-system]').isVisible(), await page.evaluate(() => typeof navigator.share === 'function'));
            await capture(page, `share-${width}`);
            await dialog.locator('[data-copy]').click();
            await dialog.getByRole('status').getByText('已复制', {exact: true}).waitFor();
            assert.equal(await page.evaluate(() => navigator.clipboard.readText()), fixture.posts[0].url);
            await page.keyboard.press('Escape');
            assert.equal(await trigger.evaluate(button => button === document.activeElement), true);
            await trigger.click();
            await page.mouse.click(width > 600 ? 5 : 10, 5);
            await dialog.waitFor({state: 'hidden'});
            assert.equal(await trigger.evaluate(button => button === document.activeElement), true);

            await visit(page, fixture.posts[0].url);
            await noOverflow(page);
            await capture(page, `article-${width}`);
            await visit(page, fixture.archive);
            const foundingYear = page.getByText('2018 年 · 1 篇');
            if (!(await foundingYear.count())) await page.getByRole('link', {name: '下一页'}).click();
            await foundingYear.click();
            await page.getByText('11 月 · 1 篇').click();
            await page.getByRole('link', {name: '河岸 · 第一章'}).waitFor();
            await capture(page, `archive-${width}`);
            await visit(page, '/?s=not-a-fixture-match');
            await page.getByText('没有找到相关文章。').waitFor();
            await noOverflow(page);
            await capture(page, `search-empty-${width}`);
            await visit(page, '/wp-login.php?action=register');
            await page.locator('#registerform').waitFor();
            await noOverflow(page);
            await capture(page, `register-${width}`);
            assert.equal(external.filter(([type]) => ['stylesheet','script','font'].includes(type)).length, 0);
            assert.deepEqual(errors, []);
            await context.close();
            pass(`${width}px 首页、详情、档案、空搜索和注册页面实测。分享定位、复制、遮罩和键盘正常，无横向溢出或控制台错误`);
        }
        assert.notEqual(metrics[375].timelineImage.source, metrics[1440].timelineImage.source);

        const slow = await browser.newPage({viewport: {width: 375, height: 900}});
        let releaseImage;
        const waitForImage = new Promise(resolve => { releaseImage = resolve; });
        await slow.route('**/*.jpg', async route => { await waitForImage; await route.continue(); });
        await visit(slow, '/');
        const slowImage = slow.locator('.stream .gallery-grid img').first();
        const beforeLoad = await slowImage.boundingBox();
        releaseImage();
        await slowImage.evaluate(image => image.decode());
        const afterLoad = await slowImage.boundingBox();
        assert.ok(beforeLoad.height > 0 && Math.abs(beforeLoad.height - afterLoad.height) < 2);
        await slow.close();
        pass('延迟首图请求时预留了比例空间，图片解码前后的高度差小于 2px');

        const data = await getFixture(admin, 'nb2046_fixture_theme_ui');
        const page = await browser.newPage({viewport: {width: 375, height: 900}});
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await visit(page, '/');
        assert.equal(await page.locator('.stream article').count(), 6);
        for (const route of ['/', data.category, '/?s=Theme+test']) {
            await visit(page, route);
            const previews = await page.locator('.entry-preview').allTextContents();
            assert.ok(previews.length > 0 && previews.some(text => text.endsWith('…')));
            assert.ok(previews.every(text => [...text].length <= 100 && !text.includes('\uFFFD')));
            await page.locator('.continue').first().waitFor();
            for (const label of await page.locator('.actions a[href$="#comments"]').allTextContents()) assert.equal(label, '评论');
        }
        await visit(page, data.archive);
        assert.equal(await page.locator('.archive li').count(), 20);
        for (const text of await page.locator('.archive .entry-preview').allTextContents()) assert.ok([...text].length <= 100);
        await page.getByRole('link', {name: '下一页'}).click();
        assert.ok(await page.locator('.archive li').count() < 20);
        assert.match(page.url(), /archive_page=2/);
        pass('中英法日阿文及组合字符在四种列表中按 100 字符截断，继续阅读、纯文本和档案分页正常');

        for (const width of [375, 768, 1440]) {
            await page.setViewportSize({width, height: 900});
            await visit(page, data.posts.zh.url);
            assert.match(await page.locator('.entry-body').innerText(), /END OF BODY/);
            const portrait = page.getByAltText('纵向图片', {exact: true});
            const small = page.getByAltText('小尺寸图片', {exact: true});
            assert.equal(await portrait.getAttribute('loading'), 'lazy');
            assert.ok(await portrait.getAttribute('srcset'));
            assert.ok(await page.getByAltText('历史横图', {exact: true}).getAttribute('srcset'));
            for (const name of ['历史横图','纵向图片','小尺寸图片']) {
                metrics[width][name] = await verifyImage(page.getByAltText(name, {exact: true}));
            }
            assert.ok((await small.boundingBox()).width <= 94.5);
            for (const caption of ['横图说明', '纵图说明', '小图说明']) await page.getByText(caption, {exact: true}).waitFor();
            await noOverflow(page);
            await page.evaluate(() => scrollTo(0, 0));
            await capture(page, `responsive-images-${width}`);
            await visit(page, data.posts.en.url);
            await verifyImage(page.locator('.entry-featured img'));
        }
        pass('三个宽度验证经典固定尺寸、Gutenberg 相册、说明、横竖图、小图和特色图片；首图 eager、后续 lazy，保持比例');

        await page.setViewportSize({width: 375, height: 900});
        await visit(page, data.posts.zh.url);
        await page.locator('[data-share]').click();
        await page.locator('[data-card=poster]').click();
        await page.locator('[data-ratio]').selectOption('portrait');
        await capture(page, 'poster-mobile');
        await saveCard(page, 'poster-download', data.posts.zh.url, [1080, 1440]);
        await page.locator('[data-card=quote]').click();
        const selected = '编辑器中保存的原文保持不变。'.repeat(65);
        await page.locator('[data-quote] textarea').fill(selected);
        await page.locator('[data-ratio]').selectOption('square');
        assert.equal(await page.locator('[data-quote] textarea').inputValue(), selected);
        await capture(page, 'quote-mobile');
        await saveCard(page, 'quote-download', data.posts.zh.url, [1080, 1080]);
        await page.keyboard.press('Escape');

        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', {value: {writeText: () => Promise.reject(new Error('Denied'))}});
            Object.defineProperty(navigator, 'share', {value: async data => { window.fixtureShared = data; }});
        });
        await visit(page, data.posts.en.url);
        await page.locator('[data-share]').click();
        await page.locator('[data-copy]').click();
        assert.equal(await page.locator('.share-link input').inputValue(), data.posts.en.url);
        await page.getByText('请选择并复制文章链接。').waitFor();
        await page.locator('[data-system]').click();
        assert.equal(await page.evaluate(() => window.fixtureShared.url), data.posts.en.url);
        await page.keyboard.press('Escape');
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await noOverflow(page);
        await page.locator('[data-share]').click();
        await page.locator('[data-card=quote]').click();
        await page.locator('[data-save]').scrollIntoViewIfNeeded();
        await noOverflow(page);
        assert.ok(await page.locator('[data-save]').isEnabled());
        assert.equal(await page.locator('#share').evaluate(dialog => dialog.scrollWidth <= dialog.clientWidth + 1), true);
        await capture(page, 'share-200-percent');
        assert.deepEqual(errors, []);
        pass('长中文标题和摘录生成两种尺寸 PNG，实际下载并解码；复制失败降级，系统分享能力注入验证参数，200% 根字号下按钮可用');

        await visit(admin, fixture.posts[0].url);
        await admin.locator('#comment').waitFor();
        await admin.locator('#comment').scrollIntoViewIfNeeded();
        await capture(admin, 'comment-desktop');
        const results = {browser: browser.version(), checks, metrics};
        await fs.writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
