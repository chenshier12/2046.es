# 隔离验收复跑

需要 Node.js 24、WordPress Playground CLI 3.1.68、Chromium、Playwright Core 1.58.2、jsQR 1.4.0、pngjs 7.0.0，以及带 Pillow 的 Python 3。测试工具无需安装到站点。

1. 运行 `scripts/package.sh`。设置仅供当前隔离站使用的 `TEST_WP_ADMIN_PASSWORD`，再运行 `python3 tests/prepare_fixture.py /tmp/2046-test`。
2. 从仓库根目录为测试启动干净 Playground 服务。

   ```bash
   wp-playground-cli server --php=8.3 --wp=6.9.4 --port=9405 --workers=6 \
     --blueprint=/tmp/2046-test/blueprint.json \
     --mount="$PWD/tests/mu:/wordpress/wp-content/mu-plugins/nb2046-test" \
     --mount=/tmp/2046-test:/test-data
   ```

3. 等待 Ready。让 Node 能解析上述测试依赖，运行 `node tests/browser.cjs`。测试从后台上传并启用两个 ZIP，并产生 `dist/browser-results.json`、`dist/screenshots/` 与实际下载的海报。已安装这套包时可以设置 `TEST_REUSE_INSTALL=1` 复查功能。
4. 运行 `node tests/acceptance-extra.cjs` 可检查平板、SEO、并发点赞与插件停用恢复。
5. 运行 `node tests/boundaries.cjs` 检查节选和图组边界、档案筛选、诗歌及方形分享。该步骤增添合成文章，应在基础抓图之后运行。
6. 使用隔离站应用密码，设置 `WP_URL`、`WP_USERNAME`、`WP_APP_PASSWORD` 并运行 `python3 tests/markdown-smoke.py`。测试会在隔离站实际发布一篇合成文章。
7. 测试夹具只允许在 `WP_ENVIRONMENT_TYPE=local` 下工作。它会生成合成数据，拦截外部请求和试验邮箱，切勿在生产环境挂载夹具。

## 主题 1.0.1 界面回归

先在干净的隔离站运行 `node tests/browser.cjs`，由 WordPress 后台上传并启用主题和核心插件。再运行 `node tests/theme-ui.cjs` 检查主题预览图、图片、列表、分享、三个视口和放大字号。结果和浏览器截图写入 `dist/theme-ui/`。该套件最后会种入专门的 UI 边界文章，下次完整回归使用新的隔离站。

为主题根目录重新采集 1200 × 900 首页截图，可在安装和植入基础夹具时为浏览器测试设置 `TEST_CAPTURE_THEME_SCREENSHOT=1`。截图来自 Chromium 中实际运行的 WordPress 首页。
