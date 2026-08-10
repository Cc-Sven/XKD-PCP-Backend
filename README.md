# XKD-PCP 应用后端（PHP 版）

XKD-PCP（Xiangmu-Kongzhi-Dashboard Project Control Platform）的应用后端，纯 PHP 8.2 + MySQL 实现，API 契约与旧 Node Fastify 版**完全兼容**，Web / 桌面 / 安卓三端**零改动**切换服务器地址即可使用。

## 技术栈

| 项 | 方案 |
|----|------|
| 语言 | PHP 8.2（phpStudy `D:\phpstudy_pro\Extensions\php\php8.2.9nts`） |
| 数据库 | MySQL 8.0（phpStudy，库 `xkd_pcp`） |
| 依赖 | 零 Composer 依赖，仅内置扩展：pdo_mysql、openssl、json、session、fileinfo |
| 架构 | 前端控制器路由（`public/index.php`）+ `src/` 类库 |
| 认证 | JWT（HMAC-SHA256 手写，零第三方库）双 Token：access 15 分钟 / refresh 30 天（轮换） |
| 密码 | `password_hash`（bcrypt） |
| 验证码 | 开发模式固定 `123456`；随机码落表（10 分钟 / 5 次上限 / 用后删除） |
| 文件 | `multipart/form-data` 上传，物理存储 `storage/uploads/{userId}/`，元数据入库 `files_meta` |
| 默认端口 | **4000**（与前端 `src/lib/api.ts` 的 `DEFAULT_SERVER_URL` 一致） |

## 目录结构

```
XKD-PCP-Backend/
├─ public/index.php      # 前端控制器（JSON body 解析 + CORS + 路由分发）
├─ src/
│  ├─ Config.php         # .env 读取
│  ├─ Db.php             # PDO 单例
│  ├─ Router.php         # 路由表 + 分发 + 统一错误处理
│  ├─ Routes.php         # 路由注册中心（集中对照接口文档）
│  ├─ ApiException.php   # 业务异常（错误码 + HTTP 状态）
│  ├─ Jwt.php            # JWT 签发/验签
│  ├─ Auth.php           # Bearer 鉴权中间件
│  ├─ Mail.php           # 邮箱验证码
│  ├─ Store.php          # 数据访问层（用户/token/模块 JSON/文件元数据）
│  ├─ Upload.php         # 文件上传/下载/删除（扩展名白名单）
│  ├─ Seed.php           # 种子数据（演示用户 + 7 大模块）
│  └─ Controller/        # 控制器：AuthController / AppController / FileController
├─ storage/uploads/      # 用户文件物理存储（gitignore）
├─ schema.sql            # 建库脚本（幂等）
├─ .env                  # 配置（gitignore）
└─ tests/                # 集成测试（php tests/run.php）
```

## 快速开始

### 方式一：phpStudy 面板（推荐）

1. 复制 `.env` 示例并填写数据库账号与 JWT 密钥（`db_name=xkd_pcp`）。
2. 执行建库：`mysql -uroot -proot < schema.sql`（可重复执行）。
3. 初始化种子数据：`php -r "require 'public/index.php'; XkdPcp\Seed::run();"`
4. phpStudy 面板 → 网站 → 新建/编辑站点：端口 **4000**，根目录指向本仓库 `public/`，PHP 版本 `8.2.9nts`。
   - nginx 伪静态（前端控制器）：
     ```nginx
     location / { try_files $uri $uri/ /index.php?$query_string; }
     ```
5. 面板启动站点 → 访问 `http://127.0.0.1:4000/api/health` 应返回 `{"status":"ok",...}`。

### 方式二：PHP 内置服务器（快速验证）

```powershell
php -S 127.0.0.1:4000 -t public public\index.php
```

### 演示账号

- 邮箱：`demo@xkd.local`
- 密码：`Demo@123456`

## API 清单

| 方法 | 路径 | 鉴权 | 说明 |
|------|------|------|------|
| GET | `/api/health` | 否 | 健康检查 `{status,service,version,db,uptimeSeconds,now}` |
| POST | `/api/auth/code` | 否 | 请求验证码 `{email}` → `{ok,devCode}` |
| POST | `/api/auth/register` | 否 | 注册 `{email,password,code}` → 201 双 Token |
| POST | `/api/auth/login` | 否 | 登录 `{email,password}` → 双 Token |
| POST | `/api/auth/refresh` | 否 | 刷新 `{refreshToken}` → 新双 Token（旧 token 吊销） |
| POST | `/api/auth/logout` | 否 | 登出 `{refreshToken}` → `{ok:true}` |
| GET | `/api/bootstrap` | Bearer | 7 大模块水合（tasks/schedules/projects/files/knowledge/team/settings） |
| GET/POST | `/api/tasks` | Bearer | 任务列表 / 新建（201） |
| PATCH/DELETE | `/api/tasks/:id` | Bearer | 更新 / 删除（404 NOT_FOUND） |
| GET | `/api/files` | Bearer | 文件列表（不含 path 字段） |
| POST | `/api/files` | Bearer | 元数据新建（201） |
| POST | `/api/files/upload` | Bearer | multipart 上传 `file,title,category`（201） |
| PATCH/DELETE | `/api/files/:id` | Bearer | 更新 / 删除（同时删物理文件） |
| GET | `/api/files/:id/download` | Bearer | 下载（Content-Disposition attachment） |
| PUT | `/api/modules/:name` | Bearer | 整体替换模块（白名单 7 个，越界 INVALID_MODULE） |
| GET/PATCH | `/api/settings` | Bearer | 设置读取 / 浅合并更新 |

**错误码：** `INVALID_EMAIL` / `WEAK_PASSWORD` / `INVALID_CODE` / `EMAIL_EXISTS`(409) / `INVALID_CREDENTIALS`(401) / `MISSING_TOKEN` / `INVALID_TOKEN`(401) / `UNAUTHORIZED`(401) / `NOT_FOUND`(404) / `INVALID_MODULE` / `INVALID_BODY` / `NO_FILE` / `UPLOAD_FAILED`(500)。

## 数据模型

- `users`：账号（UUID 主键、邮箱唯一、bcrypt 密码哈希）。
- `refresh_tokens`：refresh token（JWT，轮换机制）。
- `email_codes`：验证码（10 分钟有效、5 次尝试上限）。
- `user_modules`：每用户模块 JSON（tasks/schedules/projects/knowledge/team/settings）。
- `files_meta`：文件元数据**权威存储**（复合主键 `(user_id,id)`），物理文件在 `storage/uploads/{userId}/{id}{ext}`；bootstrap 时合并进 files 模块，便于 phpMyAdmin 可视化与数据库端批量增删改。

## 测试

```powershell
php tests\run.php
```

覆盖：健康检查、认证五端点全流程（含 token 轮换与登出失效）、bootstrap 水合、tasks CRUD、modules PUT 白名单、settings 合并更新、文件元数据 CRUD、上传/下载、扩展名白名单、物理文件删除、越权拦截（无 token / 无效 token / 他人资源）。

HTTP 冒烟脚本：`tests\e2e-http.ps1`（起 PHP 内置服务器后用 curl 走全链路）。

## 与旧 Node 版的关系

- 接口契约、JSON 结构、错误码与 `backend/`（Node Fastify）逐字兼容，前端三端零改动。
- Node `backend/` 保留于主仓库，供对照与回退；默认运行入口切换为 PHP 版。
- 数据迁移：M1 暂不迁移旧数据，从种子数据开始；后续可提供一次性迁移脚本。

## 安全说明

- `.env`（数据库密码、JWT 密钥）与 `storage/uploads/` 已 gitignore，勿提交。
- 上传扩展名白名单：pdf/doc/docx/xlsx/ppt/pptx/png/jpg/jpeg/gif/webp/md/txt/zip。
- 下载按 `id` 查库取物理路径，防路径穿越；文件名为服务端生成。
- 每用户数据全部带 `user_id` 条件；模块写仅限白名单。