<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <meta name="robots" content="noindex,nofollow" />
        <title>Sign in | <?= $e($settings['app_name']) ?></title>
        <link rel="stylesheet" href="/admin/assets/admin.css" />
    </head>
    <body class="auth-page">
        <a class="skip" href="#content">Skip to sign in</a>
        <main class="auth-main" id="content">
            <div class="auth-shell">
                <a class="auth-brand" href="/" aria-label="<?= $e($settings['app_name']) ?> home">
                    <?php if ($settings['logo'] !== null): ?>
                    <img
                        class="auth-logo"
                        src="/admin/branding/logo"
                        alt=""
                        width="44"
                        height="44"
                    />
                    <?php else: ?>
                    <span class="auth-mark" aria-hidden="true">C</span>
                    <?php endif; ?>
                    <span>
                        <?= $e($settings['app_name']) ?>
                        <small>Administration</small>
                    </span>
                </a>
                <section class="auth-card" aria-labelledby="signin-title">
                    <p class="auth-eyebrow">ADMIN CONSOLE</p>
                    <h1 id="signin-title">Welcome back</h1>
                    <p class="auth-intro">Sign in to manage your workspace.</p>
                    <?php if ($notice): ?>
                    <p class="auth-notice" role="status"><?= $e($notice) ?></p>
                    <?php endif; ?>
                    <?= $admin_body ?>
                    <div class="auth-access">
                        <span aria-hidden="true">&#9671;</span>
                        Access for authorized team members
                    </div>
                </section>
                <p class="auth-return"><a href="/">&#8592; Back to application</a></p>
            </div>
        </main>
        <footer class="auth-footer">
            Powered by
            <strong>Corevia</strong>
        </footer>
    </body>
</html>
