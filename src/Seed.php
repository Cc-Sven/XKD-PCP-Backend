<?php
namespace XkdPcp;

use PDO;

/** 种子数据：演示用户 + 7 大模块默认数据（与 Node 版 backend/src/db/seed.ts 一致） */
final class Seed {
    public const DEMO_EMAIL = 'demo@xkd.local';
    public const DEMO_PASSWORD = 'Demo@123456';
    private const DEMO_USER_ID = '00000000-0000-4000-8000-000000000001';

    /** 幂等：演示用户已存在则跳过 */
    public static function run(): void {
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([self::DEMO_EMAIL]);
        if ((int) $stmt->fetchColumn() > 0) {
            echo "种子数据已存在，跳过\n";
            return;
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([self::DEMO_USER_ID, self::DEMO_EMAIL, password_hash(self::DEMO_PASSWORD, PASSWORD_BCRYPT)]);

            $modules = self::buildSeedModules();
            $stmt = $pdo->prepare('INSERT INTO user_modules (user_id, module_name, data) VALUES (?, ?, ?)');
            foreach ($modules as $name => $data) {
                $stmt->execute([self::DEMO_USER_ID, $name, Store::jsonEncode($data)]);
            }

            // 文件模块权威存储在 files_meta（seed 含 1 条演示文件）
            foreach (self::seedFiles() as $rec) {
                Store::createFile(self::DEMO_USER_ID, $rec);
            }

            $pdo->commit();
            echo "种子数据写入完成（演示用户 " . self::DEMO_EMAIL . " / " . self::DEMO_PASSWORD . "）\n";
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** 种子文件元数据（files 模块权威存储于 files_meta） */
    public static function seedFiles(): array {
        return [[
            'id' => 'f1',
            'title' => 'XKD 三端互联设计规范.pdf',
            'category' => '设计文档',
            'size' => '2.4 MB',
            'author' => 'David',
            'updatedAt' => '2026-08-06 18:00',
            'tags' => ['规范'],
            'path' => '',
        ]];
    }

    /** 构建 6 个 JSON 模块（files 由 files_meta 提供，见 schema.sql 注释） */
    public static function buildSeedModules(): array {
        return [
            'tasks' => [
                ['id' => 'XKD-2025-001', 'title' => '里程碑 M1 后端骨架交付', 'priority' => '高', 'status' => '进行中', 'time' => '今天 10:00', 'phase' => '研发', 'assignee' => ['name' => 'Brandon', 'avatar' => 'BR', 'role' => '产品经理'], 'project' => 'XKD-PCP 2.0', 'deadline' => '2026-08-10 18:00', 'tags' => ['里程碑'], 'description' => 'Fastify 后端骨架：JWT 双 Token、验证码注册、CRUD、种子数据'],
                ['id' => 'XKD-2025-002', 'title' => '系统托盘与自动更新联调', 'priority' => '高', 'status' => '已完成', 'time' => '昨天 15:00', 'phase' => '研发', 'assignee' => ['name' => 'Elena', 'avatar' => 'EL', 'role' => '前端'], 'project' => 'XKD-PCP 2.0', 'deadline' => '2026-08-06 18:00', 'tags' => ['桌面端'], 'description' => 'Electron 托盘、系统通知、electron-updater 验证通过'],
                ['id' => 'XKD-2025-003', 'title' => '三端互联规范评审', 'priority' => '中', 'status' => '已完成', 'time' => '周一 14:00', 'phase' => '需求评审', 'assignee' => ['name' => 'David', 'avatar' => 'DV', 'role' => '架构师'], 'project' => 'XKD-PCP 2.0', 'deadline' => '2026-08-05 18:00', 'tags' => ['规范'], 'description' => '桌面 / 手机 / Web 同源 + 自建后端设计文档评审通过'],
                ['id' => 'XKD-2025-004', 'title' => '主题三态切换落地', 'priority' => '中', 'status' => '已完成', 'time' => '周二 11:00', 'phase' => '研发', 'assignee' => ['name' => 'Brandon', 'avatar' => 'BR', 'role' => '产品经理'], 'project' => 'XKD-PCP 2.0', 'deadline' => '2026-08-04 18:00', 'tags' => ['主题'], 'description' => '纯黑 / 纯白 / 跟随系统，localStorage 持久化'],
            ],
            'schedules' => [
                ['id' => 1, 'title' => 'XKD-2025-001 需求评审会', 'time' => '10:00 - 11:30', 'startHour' => 10, 'endHour' => 11.5, 'room' => '线上会议室 Alpha', 'priority' => '高', 'day' => 24, 'attendees' => ['Brandon', 'Elena'], 'status' => '进行中'],
                ['id' => 2, 'title' => 'Q2 架构设计演进讨论', 'time' => '14:00 - 15:30', 'startHour' => 14, 'endHour' => 15.5, 'room' => '302 脑暴研讨室', 'priority' => '中', 'day' => 24, 'attendees' => ['David', 'Alex'], 'status' => '待开始'],
                ['id' => 3, 'title' => '前端 3D CoverFlow 走查', 'time' => '16:30 - 17:30', 'startHour' => 16.5, 'endHour' => 17.5, 'room' => '线上演示', 'priority' => '高', 'day' => 24, 'attendees' => ['David', 'Brandon'], 'status' => '待开始'],
                ['id' => 4, 'title' => '原型评审', 'time' => '15:00 - 16:00', 'startHour' => 15, 'endHour' => 16, 'room' => '设计中心', 'priority' => '中', 'day' => 28, 'attendees' => ['Elena', 'Sarah'], 'status' => '待开始'],
                ['id' => 5, 'title' => 'Sprint 计划会', 'time' => '09:30 - 10:30', 'startHour' => 9.5, 'endHour' => 10.5, 'room' => '会议室 B', 'priority' => '高', 'day' => 20, 'attendees' => ['Team'], 'status' => '已结束'],
                ['id' => 6, 'title' => 'API 联调同步', 'time' => '11:00 - 12:00', 'startHour' => 11, 'endHour' => 12, 'room' => '线上', 'priority' => '中', 'day' => 22, 'attendees' => ['David', 'Michael'], 'status' => '已结束'],
                ['id' => 7, 'title' => '用户访谈复盘', 'time' => '14:00 - 15:00', 'startHour' => 14, 'endHour' => 15, 'room' => 'UX Lab', 'priority' => '低', 'day' => 21, 'attendees' => ['Sarah'], 'status' => '已结束'],
            ],
            'projects' => [
                ['id' => 'p1', 'name' => 'XKD-PCP 2.0', 'health' => 94, 'risk' => '低', 'progress' => 87.5, 'team' => ['Brandon', 'David', 'Elena', 'Sarah', 'Alex', 'Michael']],
            ],
            'knowledge' => [
                ['id' => 'a1', 'title' => 'XKD-PCP 前端 Glassmorphic UI 交互规范指南', 'views' => '2.4k', 'category' => 'UI/UX 规范', 'author' => 'Elena', 'body' => '详细规定了暗黑高透明毛玻璃面板、3D Stack 卡片覆盖流、霓虹亮光与微交互动效的实现标准。', 'starred' => true],
                ['id' => 'a2', 'title' => 'React 19 + Framer Motion 3D 渲染最佳实践', 'views' => '1.8k', 'category' => '技术架构', 'author' => 'David', 'body' => '覆盖 transform-style、perspective、弹簧参数与性能预算。'],
                ['id' => 'a3', 'title' => '敏捷研发 2.0 需求评审与流转标准 SOP', 'views' => '3.1k', 'category' => '团队流程', 'author' => 'Brandon', 'body' => '从需求评审到验收的完整 SOP 与 RACI 矩阵。'],
                ['id' => 'a4', 'title' => 'AI 辅助工程代码走查与自动化单元测试指南', 'views' => '1.2k', 'category' => '质量保障', 'author' => 'Sarah', 'body' => 'AI 走查清单、覆盖率门槛与回归策略。'],
                ['id' => 'a5', 'title' => '液态玻璃 Design Token 与 DESIGN.md 协作规范', 'views' => '960', 'category' => 'UI/UX 规范', 'author' => 'Elena', 'body' => '颜色、模糊、半径、阴影与 Agent Prompt 统一约定。'],
                ['id' => 'a6', 'title' => 'GraphQL 网关鉴权与审计日志', 'views' => '1.1k', 'category' => '技术架构', 'author' => 'Michael', 'body' => 'JWT 轮换、字段级权限与审计链路。'],
            ],
            'team' => [
                ['name' => 'Brandon', 'avatar' => 'BR', 'role' => '产品经理', 'tasks' => 12, 'status' => '在线', 'workload' => '85%'],
                ['name' => 'David', 'avatar' => 'DV', 'role' => '前端架构师', 'tasks' => 8, 'status' => '忙碌中', 'workload' => '92%'],
                ['name' => 'Elena', 'avatar' => 'EL', 'role' => 'UI/UX设计师', 'tasks' => 6, 'status' => '在线', 'workload' => '78%'],
                ['name' => 'Sarah', 'avatar' => 'SR', 'role' => 'UX研究员', 'tasks' => 5, 'status' => '离线', 'workload' => '60%'],
                ['name' => 'Alex', 'avatar' => 'AX', 'role' => '产品助理', 'tasks' => 9, 'status' => '在线', 'workload' => '80%'],
                ['name' => 'Michael', 'avatar' => 'MC', 'role' => '后端工程师', 'tasks' => 11, 'status' => '在线', 'workload' => '88%'],
            ],
            'settings' => [
                'theme' => 'system',
                'accentColor' => '#10b981',
                'glassBlur' => 18,
                'confetti' => true,
                'desktopNotify' => true,
                'aiModel' => 'xkd-reasoner-3',
                'workspaces' => ['产品研发中心', '设计协同空间', 'AI 创新实验室', '市场运营中心'],
                'currentWorkspace' => '产品研发中心',
            ],
        ];
    }
}