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
4. 测试夹具只允许在 `WP_ENVIRONMENT_TYPE=local` 下工作。它会生成合成数据，拦截外部请求和试验邮箱，切勿在生产环境挂载夹具。
