const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright-core');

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
        const fixture = await (await admin.request.get(base + '/wp-admin/admin-post.php?action=nb2046_fixture')).json();

        const context = await browser.newContext({viewport: {width: 768, height: 1024}});
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            return url.origin === base ? route.continue() : route.abort();
        });
        await context.addInitScript(() => {
            window.fixtureCLS = 0;
            new PerformanceObserver(entries => {
                for (const entry of entries.getEntries()) {
                    if (!entry.hadRecentInput) window.fixtureCLS += entry.value;
                }
            }).observe({type: 'layout-shift', buffered: true});
        });
        const page = await context.newPage();
        const startedAt = performance.now();
        await page.goto(base, {waitUntil: 'load'});
        const navigationMs = Math.round(performance.now() - startedAt);
        await page.locator('.gallery-grid img').first().evaluate(img => img.decode());
        const measured = await page.evaluate(() => ({
            viewport: [innerWidth, innerHeight],
            ttfbMs: Math.round(performance.getEntriesByType('navigation')[0].responseStart) || null,
            fcpMs: Math.round(performance.getEntriesByName('first-contentful-paint')[0]?.startTime || 0),
            cls: window.fixtureCLS,
        }));
        measured.navigationMs = navigationMs;
        console.log('Local Chromium metrics', measured);
        assert.ok(Number.isFinite(measured.cls) && measured.cls < 0.1);
        assert.equal(await page.locator('.gallery-grid img[srcset]').count(), 1);
        await page.getByRole('link', {name: '下一页', exact: true}).click();
        await page.getByRole('link', {name: '继续阅读', exact: true}).waitFor();
        assert.equal(await page.locator('.entry-body').last().locator('p').count() < 20, true);
        await page.screenshot({path: 'dist/screenshots/13-page-two-tablet.png', fullPage: true});

        const id = fixture.posts[0].id;
        const endpoint = base + '/?rest_route=/2046/v1/likes';
        const post = (context, liked) => context.request.post(endpoint, {
            headers: {'X-2046-Request': 'like', Origin: base},
            data: {id, liked},
        });
        const initial = await post(context, true);
        assert.equal(initial.status(), 200);
        const count = (await initial.json())[id].count;
        const duplicate = await Promise.all([post(context, true), post(context, true), post(context, true)]);
        for (const response of duplicate) {
            assert.equal(response.status(), 200);
            assert.equal((await response.json())[id].count, count);
            assert.match(response.headers()['cache-control'], /no-store/);
        }
        const denied = await context.request.post(endpoint, {
            data: {id, liked: false}, headers: {'X-2046-Request': 'like', Origin: 'https://other.example.test'},
        });
        assert.equal(denied.status(), 403);
        const undone = await post(context, false);
        assert.equal((await undone.json())[id].count, count - 1);

        await page.goto(fixture.posts[0].url, {waitUntil: 'domcontentloaded'});
        assert.equal(await page.locator('link[rel=canonical]').count(), 1);
        assert.equal(await page.locator('meta[property="og:title"]').count(), 1);
        const data = JSON.parse(await page.locator('script[type="application/ld+json"]').first().innerText());
        assert.equal(data.headline, '重读一封没有寄出的信');
        for (const route of ['/feed/', '/wp-sitemap.xml', '/robots.txt']) {
            const response = await context.request.get(base + route);
            assert.equal(response.status(), 200);
        }
        for (const query of ['Lecturas', 'Français', '日本語', 'English', '松影']) {
            await page.goto(base + '/?s=' + encodeURIComponent(query), {waitUntil: 'domcontentloaded'});
            assert.equal(await page.locator('.stream article').count(), 1);
        }
        await page.goto(base + '/?s=not-a-fixture-match', {waitUntil: 'domcontentloaded'});
        await page.getByText('没有找到相关文章。').waitFor();

        await admin.goto(base + '/wp-admin/plugins.php', {waitUntil: 'domcontentloaded'});
        await admin.locator('tr[data-plugin="2046-core/2046-core.php"] a[href*="action=deactivate"]').click();
        await page.goto(fixture.posts[0].url, {waitUntil: 'domcontentloaded'});
        assert.equal(await page.locator('[data-like]').count(), 0);
        await page.getByRole('heading', {name: '重读一封没有寄出的信'}).waitFor();
        await admin.locator('tr[data-plugin="2046-core/2046-core.php"] a[href*="action=activate"]').click();
        await page.goto(fixture.archive, {waitUntil: 'domcontentloaded'});
        await page.getByText('2018 年 · 1 篇').waitFor();

        const results = {
            measured,
            checks: ['外部资源阻断时首页、响应式图片和分页正常', '相同访客并发重复点赞计数不变，拒绝跨来源写入，响应禁止缓存',
                'canonical、OG、结构化数据各有一份，RSS、Sitemap 和 robots 返回 200', '中英西法日多语搜索及无结果状态',
                '停用核心插件后文章仍可读，重新启用后原始创作日期仍保留'],
        };
        await fs.writeFile('dist/extended-results.json', JSON.stringify(results, null, 2));
        console.log(JSON.stringify(results, null, 2));
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
