# 2046.es · 笔记空间

个人网站：生活、记录、创作。基于现有自托管 WordPress（LucusHost），不迁移平台。

V1.0 目标：可直接安装使用的自研 WordPress 主题与必要的独立核心插件。首页是时间流，分类是笔记本，时间档案是历史索引，文学阅读像一本书。

## 开发入口

- [AGENTS.md](AGENTS.md)：AI 协作与开发原则
- [PRODUCT.md](docs/PRODUCT.md)：冻结功能范围
- [UI-UX.md](docs/UI-UX.md)：页面和交互设计规范
- [TECHNICAL.md](docs/TECHNICAL.md)：工程标准
- [ACCEPTANCE.md](docs/ACCEPTANCE.md)：验收与发布

主题源码位于 `theme/2046`，核心插件位于 `plugin/2046-core`。运行 `scripts/package.sh` 可构建候选安装包。

- [安装、配置与回退](docs/INSTALL.md)
- [Markdown 批量发布](docs/MARKDOWN.md)
- [依赖与许可证](docs/DEPENDENCIES.md)
- [候选版验收记录](docs/TEST-REPORT.md)
- [主题 1.0.1 验收](docs/THEME-UI-1.0.1.md)
- [更新记录](CHANGELOG.md)

负责人决定产品与最终验收；ChatGPT 负责设计与规范；Codex 负责实现、测试和打包。代码采用 GPL-2.0-or-later；个人文学作品、照片及私人笔记不因代码公开而获得开源授权。公开仓库不得保存私人文章、生产数据或密钥。
