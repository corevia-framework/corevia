<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <meta name="description" content="<?= $e($settings['seo_description']) ?>" />
        <title><?= $e($title) ?> | <?= $e($settings['app_name']) ?></title>
        <link rel="stylesheet" href="/admin/assets/admin.css" />
        <script src="/admin/assets/admin.js" defer></script>
    </head>
    <body class="admin-shell admin-layout-<?= $e($settings['layout']) ?>">
        <a class="skip" href="#content">Skip to content</a>
        <?php $items = [
            '/admin' => ['Dashboard', 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z'],
            '/admin/users' => [
                'Users',
                'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75'
            ],
            '/admin/roles' => ['Roles', 'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z M9 12l2 2 4-4'],
            '/admin/permissions' => ['Permissions', 'M7 14a5 5 0 1 1 4-8l10 0v4h-3v3h-4l-3-3 M7 7h.01'],
            '/admin/settings' => ['Settings', 'M4 7h16 M4 17h16 M8 4v6 M16 14v6'],
            '/admin/audit' => ['Audit', 'M9 3H5v18h14V3h-4 M9 2h6v4H9z M8 11h8 M8 15h8'],
            '/admin/profile' => [
                'My profile',
                'M20 21v-2a7 7 0 0 0-14 0v2 M13 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8'
            ]
        ]; ?>
        <nav class="admin-sidebar" aria-label="Administration">
            <a class="admin-brand" href="/admin">
                <?php if ($settings['logo'] !== null): ?>
                <img src="/admin/branding/logo" alt="Application logo" width="36" height="36" />
                <?php else: ?>
                <span class="admin-brand-mark" aria-hidden="true">C</span>
                <?php endif; ?>
                <span>
                    <?= $e($settings['app_name']) ?>
                    <small>Administration</small>
                </span>
            </a>
            <p class="nav-caption">WORKSPACE</p>
            <div class="admin-nav-links">
                <?= $admin_resource_menu ?? '' ?>
                <?php foreach ($items as $url => [$label, $icon]):
                    $active = $url === '/admin' ? $current_path === $url : $current_path === $url || str_starts_with($current_path, $url . '/'); ?>
                <a href="<?= $e($url) ?>" <?= $active ? ' aria-current="page"' : '' ?>>
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.6"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="<?= $e($icon) ?>" />
                    </svg>
                    <span><?= $e($label) ?></span>
                </a>
                <?php
                endforeach; ?>
            </div>
            <div class="sidebar-bottom">
                <span class="workspace-status">
                    <i aria-hidden="true"></i>
                    Admin workspace
                </span>
                <form method="post" action="/admin/logout">
                    <input type="hidden" name="_token" value="<?= $e($auth->csrf) ?>" />
                    <button type="submit">
                        Sign out
                        <span aria-hidden="true">&#8599;</span>
                    </button>
                </form>
            </div>
        </nav>
        <header class="admin-topbar">
            <span class="topbar-label">
                Workspace
                <span>/</span>
                <strong><?= $e($title) ?></strong>
            </span>
            <a class="admin-account" href="/admin/profile">
                <span class="admin-avatar" aria-hidden="true">
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.5"
                        aria-hidden="true"
                    >
                        <path d="M5 21v-2a7 7 0 0 1 14 0v2 M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8" />
                    </svg>
                </span>
                <span>
                    <?= $e($auth->user['name'] ?? 'Administrator') ?>
                    <small>Account settings</small>
                </span>
            </a>
        </header>
        <main id="content">
            <nav class="admin-breadcrumb" aria-label="Breadcrumb">
                <a href="/admin">Admin</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?= $e($title) ?></span>
            </nav>
            <div class="page-heading">
                <div>
                    <h1><?= $e($title) ?></h1>
                    <p><?= $e(
                        match ($title) {
                            'Dashboard' => 'An overview of your users, access and workspace activity.',
                            'Users' => 'Manage the people who have access to your application.',
                            'Roles' => 'Define responsibilities and control access across your workspace.',
                            'Known permissions' => 'Explore the capabilities available for role assignment.',
                            'Settings' => 'Make this workspace your own.',
                            'Audit log' => 'Review recorded actions across your administration workspace.',
                            'My profile' => 'Manage your identity and keep your account secure.',
                            default => 'Manage your application with confidence.'
                        }
                    ) ?></p>
                </div>
                <span class="workspace-chip">ADMINISTRATION</span>
            </div>
            <?php if ($notice): ?>
            <p class="admin-notice" role="status"><?= $e($notice) ?></p>
            <?php endif; ?>
            <div class="admin-content"><?= $admin_body ?></div>
        </main>
        <footer class="admin-footer">
            <span>
                Powered by
                <strong>Corevia</strong>
            </span>
            <span>
                <?= $e($settings['timezone']) ?>
                <span aria-hidden="true">&#183;</span>
                Administration workspace
            </span>
        </footer>
    </body>
</html>
