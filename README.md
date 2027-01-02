# 棱镜 · Prism

Prism 是[西风](https://xifeng.net/about/)为中文个人博客设计的 WordPress 经典主题。你可以在同一个站点写长文、发照片、记录日常，也可以通过友链订阅读到其他博主的近况。

**0.1.3** · WordPress 6.5+ · PHP 8.0+ · [GPL-2.0-or-later](LICENSE)

[在线预览](https://xifeng.net/) · [下载 prism.zip](https://github.com/gentpan/Prism/releases/latest/download/prism.zip) · [版本记录](https://github.com/gentpan/Prism/releases) · [使用手册](docs/guide.md) · [反馈问题](https://github.com/gentpan/Prism/issues)

[![西风博客的 Prism 首页，顶部是最新说说和近 30 天的创作日历，下方是带摘要和特色图的文章列表](screenshot.jpg)](https://xifeng.net/)

## 功能一览

### 首页与阅读

- **[首页](https://xifeng.net/)** 顶部展示最新说说、社交链接和近 30 天的创作日历。绿色深浅表示每天的发布量，下方分别统计文章、说说和评论数。
- **首页布局**有四种。列表和卡片只展示文章，瀑布流和社交流可将文章、说说和 X 动态按发布时间混排。
- **[文章阅读](https://xifeng.net/2026/10/netfish-bbs/)** 根据屏幕宽度自动调整字号，沿用全站明暗模式。文末在同一张卡片中列出上一篇和下一篇的标题，下方每次最多推荐三篇相关文章，手机上可左右滑动。
- **导航与搜索**支持站内无刷新跳转、搜索和随机阅读。桌面导航位于顶部，手机导航固定在底部。

### 说说与交流

- **[说说](https://xifeng.net/talks/)** 支持在前台发布文字或最多九张图片，可附上关键词、地点和天气。读者可以按关键词筛选、放大浏览图片、点赞和评论。
- **评论区**用「几分钟前」「几天前」显示留言时间。悬停可查看具体日期和时间。访客地区与设备信息以胶囊样式呈现，浏览器和系统只显示图标，悬停可查看识别到的名称和版本。
- **[友情链接](https://xifeng.net/links/)** 支持按组展示。未手动指定头像时，主题会用网址匹配已审核的评论，自动识别带或不带 `www` 的同一网址。优先显示评论者的 Gravatar，找不到时依次使用网站图标和站名首字。
- **[友链订阅](https://xifeng.net/feeds/)** 自动汇集友站近 30 天的更新，也可用 RSS 区块指定来源。文章按更新时间倒序排列，每个来源最多展示两篇。

### 存档与站点管理

- **[登录页面与通行密钥](docs/guide.md#登录页面与通行密钥)** 默认使用深海，也可选择流光或雪峰。支持从媒体库上传或选择自定义登录背景。在个人资料中添加通行密钥后可免输密码登录。密码登录和找回密码继续可用。

- **[文章存档](https://xifeng.net/archives/)** 按月列出所有年份的文章。绿色热力图默认显示近 365 天，右上角可选择年份。切换时只更新热力图和发文统计，页面地址、阅读位置和文章列表保持不变。
- **分类与标签**在存档页直接展开。分类卡片展示封面、图标、简介和文章数，标签按文章数量排序，名称前有蓝色 `#`，后面标注篇数。
- **独立页面**还提供[关于](https://xifeng.net/about/)、器材、好物、访客来源和站点统计模板。可自定义 Logo、分类横幅和[导航图标](docs/icons.md)。
- **站点统计**展示浏览量、发布趋势、分类和标签。页脚可选显示最近 5 分钟的在线人数和访客地区。评论和页脚的地区查询会将公网 IP 发送到 CNIP 获取大致位置。
- **图片处理**可将新上传的 JPEG 和静态 PNG 自动转为 WebP，需要服务器支持 WebP 编码。批量转换旧图片会改写站内引用并在核验后删除原文件，请先备份数据库和上传目录。[查看转换范围与限制](docs/guide.md#批量处理媒体库旧图片)

## 快速安装

1. 从 [GitHub Releases](https://github.com/gentpan/Prism/releases/latest) 下载附件 **prism.zip**。该包已编译好前端资源，GitHub 自动生成的源码压缩包供开发使用。
2. 进入 WordPress 后台「外观 → 主题 → 添加新主题 → 上传主题」，上传并启用安装包。请保留目录名 `prism`。
3. 在「设置 → 阅读」选择显示最新文章，再到「主题设置 → 内容布局」设置 Logo 和首页布局。
4. 按需新建页面，选择「说说」「文章归档」「友情链接」「订阅」等模板，再到「外观 → 菜单」将页面加入主导航。

已有站点可在「主题设置 → 版本更新」检查并安装 0.1.3。升级前请备份对主题文件所做的修改。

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
- 安装包包含 29 个文件。评论区和页脚通过 [FlagCDN](https://flagcdn.io/css/flag-icons.min.css) 按需加载国旗，分别采用正方形和 4∶3 比例。站点如使用内容安全策略，请在 `style-src` 和 `img-src` 中允许 `https://flagcdn.io`。第三方服务不可用时仍显示地区文字。
- 文章代码使用随包提供的 OpenMono 字体，按实际用到的字重和样式加载。常规前台页面加载主题的 `style.css` 和 `assets/prism.min.js`，后台资源独立加载。WordPress 核心、插件、图片、字体和可选语音输入服务另计。
- 升级保留页面已有的模板标识。直接引用主题内部 SVG 或 PHP 文件的自定义代码需要改用主题函数或 WordPress 模板接口。启用内容安全策略的站点需要允许 `img-src` 加载 `data:` 图标。
- `src/` 存放前端源码，`assets/` 包含编译产物和静态资源，`inc/` 实现主题功能，`page-templates/` 存放页面模板。
- 发布前同步修改 `style.css`、`package.json`、`package-lock.json` 中的版本号，编译并测试。打包脚本生成 `dist/prism.zip`，压缩包的唯一根目录为 `prism/`。
- 在已验证的提交上创建同版本标签，通过 GitHub Releases 发布正式版并附上 `dist/prism.zip`。打包时排除开发依赖、本地配置和 Git 历史。

## 许可

Prism 主题代码采用 [GPL-2.0-or-later](LICENSE)。随附的图标、字体和组件保留各自的[许可与署名](assets/licenses/)，其中包含 [lbuchs/WebAuthn 2.2.0](https://github.com/lbuchs/WebAuthn/tree/20adb4a240c3997bd8cac7dc4dde38ab0bea0ed1)、[Liquid Glass UI](https://github.com/gentpan/liquidglass) 和 西风自己画的图标。图标用于主题界面，请遵循其各自的分发条款。
