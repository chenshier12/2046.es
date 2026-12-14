# Markdown 批量发布

为每篇文章分配一个稳定的 ASCII ID。文件顶部使用两行 `---` 包围 JSON 元数据。分类和标签的值为 WordPress 已有 slug。

```markdown
---
{"id":"fixture-reading","title":"阅读笔记","categories":["writing"],"tags":["test-reading"]}
---
这里是合成的测试文章。

- 记录一
- 记录二
```

脚本使用 CommonMark 和表格扩展，源文件中的 HTML 按文本处理。文件可省略标题、分类和标签。默认状态为草稿。相同 ID 再次运行时更新已有草稿。脚本会报告每篇真实状态和链接。草稿操作遇到已发布、待审、私密、定时或回收站文章时会失败，以保护现有文章。请让每个站点只运行一个批次，仓库的 Actions 对其批次进行串行调度。

- GitHub Actions 从受控检出目录 `publish/*.md` 读取获授权的内容。为目标站点配置 GitHub Secrets `WP_URL`、`WP_USERNAME`、`WP_APP_PASSWORD`，并手动运行 WordPress Markdown。只有显式选中 publish 才发送发布请求。
- 私人未发表内容应保存在受控目录或私有仓库。可从私有环境安装 `scripts/requirements.txt` 后，使用受控变量调用 `python3 scripts/publish_markdown.py /private/path/*.md`。仅在获准发布时增加 `--publish` 参数。
- 检查 REST 返回的 ID、状态和链接。在隔离站用同一合成文件连续执行两次，应返回相同文章 ID。正式发布前在后台预览草稿。
