const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright-core');
const { PNG } = require('pngjs');
const jsQR = require('jsqr');

async function main() {
    const base = process.env.TEST_WP_URL || 'http://127.0.0.1:9405';
    if (!['127.0.0.1', 'localhost'].includes(new URL(base).hostname)) {
        throw new Error('Tests require an isolated loopback site.');
    }
    const browser = await chromium.launch({executablePath: '/usr/bin/chromium'});
    try {
        const admin = await browser.newPage();
        await admin.goto(base + '/wp-login.php', {waitUntil: 'domcontentloaded'});
        await admin.locator('#user_login').fill('admin');
        await admin.locator('#user_pass').fill(process.env.TEST_WP_ADMIN_PASSWORD);
        await admin.locator('#wp-submit').click();
        await admin.locator('#wpadminbar').waitFor();
        const response = await admin.request.get(base + '/wp-admin/admin-post.php?action=nb2046_fixture_boundaries');
        assert.equal(response.status(), 200);
        const fixture = await response.json();

        const context = await browser.newContext({viewport: {width: 1280, height: 900}, permissions: ['clipboard-read', 'clipboard-write']});
        const page = await context.newPage();
        await page.goto(fixture.category, {waitUntil: 'domcontentloaded'});
        for (const [source, expected] of [[99, 99], [100, 100], [101, 99], [501, 99]]) {
            const id = fixture.posts[`字数 ${source}`].id;
            const article = page.locator('#post-' + id);
            const excerpt = await article.locator('.entry-body').innerText();
            assert.equal((excerpt.match(/字/g) || []).length, expected);
            assert.equal(await article.locator('.continue').count(), source === expected ? 0 : 1);
            assert.equal(Array.from(excerpt).length, source > 100 ? 100 : expected);
            assert.equal(await article.locator('.entry-preview').count(), 1);
        }

        for (const size of [2, 4, 9, 10]) {
            const gallery = page.locator('#post-' + fixture.posts[`图组 ${size}`].id + ' .gallery-grid');
            assert.equal(await gallery.locator('a').count(), size);
            assert.equal(await gallery.locator('a:visible').count(), Math.min(size, 9));
            assert.equal(await gallery.getAttribute('data-columns'), size <= 4 ? '2' : '3');
            if (size === 10) {
                await gallery.getByText('+1', {exact: true}).click();
                await page.keyboard.press('ArrowRight');
                await page.locator('#images').getByText('10 / 10').waitFor();
                await page.keyboard.press('Escape');
            }
        }

        const archive = new URL(fixture.archive);
        archive.searchParams.set('notebook', fixture.literature_id);
        await page.goto(archive.href, {waitUntil: 'domcontentloaded'});
        await page.getByText('2018 年 · 1 篇').waitFor();
        assert.equal(await page.locator('.archive').getByText('重读一封没有寄出的信', {exact: true}).count(), 0);

        await page.goto(fixture.poetry, {waitUntil: 'domcontentloaded'});
        const poem = page.locator('.poetry .entry-body');
        assert.match(await poem.innerText(), /天光穿过窗\n {4}停在未写完的纸上/);
        await page.locator('[data-share]').click();
        await page.locator('[data-card=quote]').click();
        await page.locator('[data-quote] textarea').fill('选中的诗歌摘录\n    停在未写完的纸上');
        await page.locator('[data-palette]').selectOption('ink');
        await page.locator('[data-copy]').click();
        assert.equal(await page.evaluate(() => navigator.clipboard.readText()), fixture.poetry);
        const pending = page.waitForEvent('download');
        await page.locator('[data-save]').click();
        const file = await pending;
        const square = 'dist/2046-test-quote.png';
        await file.saveAs(square);
        const png = PNG.sync.read(await fs.readFile(square));
        assert.deepEqual([png.width, png.height], [1080, 1080]);
        assert.equal(jsQR(Uint8ClampedArray.from(png.data), png.width, png.height)?.data, fixture.poetry);

        const protectedPost = fixture.posts['保密测试文章'];
        await page.goto(protectedPost.url, {waitUntil: 'domcontentloaded'});
        assert.equal(await page.locator('[data-share]').count(), 0);
        assert.equal(await page.locator('meta[property="og:title"]').count(), 0);
        assert.ok(!(await page.locator('body').innerText()).includes('synthetic-protected-content-2046'));
        const draft = fixture.posts['草稿测试文章'];
        assert.equal((await page.request.get(draft.url)).status(), 404);

        const result = {
            checks: ['99、100、101、501 字节选边界及省略号', '2、4、9、10 张图的网格列数与超出图片的浏览',
                '档案分类筛选', '诗歌缩进、摘录编辑、复制真实链接、墨黑 1:1 PNG 下载和二维码解码',
                '密码保护正文和草稿未公开'],
        };
        await fs.writeFile('dist/boundary-results.json', JSON.stringify(result, null, 2));
        console.log(JSON.stringify(result, null, 2));
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
