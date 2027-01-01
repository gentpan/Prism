# 棱镜 · Prism

面向中文个人博客的 WordPress 经典主题。用文章记录长篇内容，用说说分享照片与近况。首页的热力图展示最近 30 天的发布情况。存档页可按年份查看热力图，也可浏览全部文章、分类和标签。

[下载最新版 prism.zip](https://github.com/gentpan/Prism/releases/latest/download/prism.zip) · [版本记录](https://github.com/gentpan/Prism/releases) · [使用手册](docs/guide.md) · [反馈问题](https://github.com/gentpan/Prism/issues)

![Prism 首页，包含创作日历、最新说说与图文列表](screenshot.jpg)

## 快速安装

需要 WordPress 6.5 或更高版本、PHP 8.0 或更高版本。安装包包含编译好的前端资源。

1. 从 [Releases](https://github.com/gentpan/Prism/releases/latest) 下载附件 **prism.zip**。私有仓库需要先登录有访问权限的 GitHub 账号。
2. 打开「外观 → 主题 → 添加新主题 → 上传主题」，上传并启用安装包。请保留主题目录名 `prism`，GitHub 自动生成的源码压缩包用于开发。
3. 在「设置 → 阅读」选择显示最新文章。打开「主题设置 → 内容布局」，选择 Logo 和首页布局。
4. 新建页面并选择「说说」「文章归档」「站点统计」等模板，在「外观 → 菜单」将页面加入主导航。

## 功能

| 模块 | 使用方式 |
| --- | --- |
| 首页 | 在列表、卡片、瀑布流和社交流中选择，可混排文章、说说与可选的 X 动态。 |
| 写作与阅读 | 液态玻璃导航、明暗模式、引用复制、上下篇导航与无刷新跳转。 |
| 说说与相册 | 支持纯文字、天气记录、图片网格、点赞和评论。放大图片后可使用键盘、箭头或手机滑动切换。 |
| 图片处理 | 支持 WebP 的服务器会自动转换新上传的 JPEG 和静态 PNG。直接填写的图片网址保持原样。 |
| 导航与分类 | 可从[图标目录](docs/icons.md)选择图标，设置分类横幅、页面背景、站点 Logo 和社交链接。 |
| 站点统计 | 查看浏览量、发布趋势、分类和标签。探针显示本站请求响应和数据库耗时，主机资源读数仅管理员可见。 |

批量转换旧图片会改写站内引用，并在核验后删除已替换的原文件。请先备份数据库及上传目录。[查看转换范围与限制](docs/guide.md#批量处理媒体库旧图片)

天气和 X 同步可按需启用。详见[使用手册](docs/guide.md)。

## 版本检查与自动更新

启用主题后，打开「主题设置 → 版本更新」查看当前版本、最新正式版和检查时间。可以手动检查、立即安装新版本，或开启 WordPress 后台自动更新。设置与系统的主题自动更新开关同步。后台任务依赖 WordPress 定时任务和文件写入权限。

更新来源为本仓库的最新正式 Release，版本标签采用 `v主版本.次版本.修订号`。主题仅接受名称为 `prism.zip` 的安装包，下载后核对 GitHub 提供的 SHA-256。安装会替换整个主题目录，请将自定义修改放在子主题或插件中。

### 私有仓库授权

仓库公开时无需配置凭据。私有仓库需要为站点提供仅能读取此仓库内容的 GitHub 细粒度令牌。在服务器环境变量中设置 `PRISM_GITHUB_TOKEN`，然后在站点 `wp-config.php` 加载 WordPress 之前加入以下代码。

```php
define( 'PRISM_GITHUB_TOKEN', getenv( 'PRISM_GITHUB_TOKEN' ) ?: '' );
```

请勿将实际令牌提交到仓库或写入主题。配置后点击「检查更新」。没有 GitHub API 访问条件时，可下载正式版安装包，在 WordPress 中上传覆盖。

## 开发与发布

使用 Node.js 22 或更高版本和 Python 3.9 或更高版本。在仓库根目录运行以下命令。

```sh
npm ci
npm run package
```

- `npm run build` 只编译开发资源。`npm run package` 重新编译并生成安装包，检查版本号和文件数量。
- 0.1.0 安装包包含 23 个运行文件，以及 1∶1、4∶3 两套共 542 个 SVG 国旗文件。页面只加载实际显示的国旗。文章代码使用随包提供的 OpenMono 字体，按实际用到的字重和样式加载。常规前台页面加载主题的 `style.css` 和 `assets/prism.min.js`，后台资源独立加载。WordPress 核心、插件、图片、字体和可选语音输入服务另计。
- 升级保留页面已有的模板标识。直接引用主题内部 SVG 或 PHP 文件的自定义代码需要改用主题函数或 WordPress 模板接口。启用内容安全策略的站点需要允许 `img-src` 加载 `data:` 图标。
- `src/` 存放前端源码，`assets/` 包含编译产物和静态资源，`inc/` 实现主题功能，`page-templates/` 存放页面模板。
- 发布前同步修改 `style.css`、`package.json`、`package-lock.json` 中的版本号，编译并测试。打包脚本生成 `dist/prism.zip`，压缩包的唯一根目录为 `prism/`。
- 在已验证的提交上创建同版本标签，通过 GitHub Releases 发布正式版并附上 `dist/prism.zip`。打包时排除开发依赖、本地配置和 Git 历史。

## 许可

Prism 主题代码采用 [GPL-2.0-or-later](LICENSE)。随附的图标、字体和组件保留各自的[许可与署名](assets/licenses/)，其中包含 [Liquid Glass UI](https://github.com/bilalgursen/liquid-glass) 和 Kubai 图标。图标用于主题界面，请遵循其各自的分发条款。
