<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <meta name="color-scheme" content="light dark" />
        <title><?= $e($title) ?> | Corevia</title>
        <link rel="icon" type="image/svg+xml" href="/assets/icon.svg" />
        <link rel="stylesheet" href="/assets/app.css" />
        <script src="/assets/app.js" defer></script>
    </head>
    <body>
        <a class="skip-link" href="#main-content">Skip to content</a>
        <div class="shell">
            <aside class="sidebar">
                <a class="brand" href="<?= $e($route('home')) ?>">
                    <span class="mark" aria-hidden="true">C</span>
                    <span>
                        corevia
                        <span class="brand-caption">APPLICATION FRAMEWORK</span>
                    </span>
                </a>
                <span class="version">V4.0 &middot; OPEN SOURCE</span>
                <p class="sidebar-label">YOUR FOUNDATION</p>
                <nav aria-label="Main navigation">
                    <?php foreach (['home' => ['/', 'Overview'], 'workspace' => ['/workspace', 'Workspace'], 'guide' => ['/guide', 'Routes & views'], 'database' => ['/database', 'Connect data'], 'contact' => ['/contact', 'Form example']] as $key => [$url, $label]): ?>
                    <a
                        class="nav-link <?= $path === $url ? 'active' : '' ?>"
                        <?= $path === $url ? 'aria-current="page"' : '' ?>
                        href="<?= $e($route($key)) ?>"
                    >
                        <span><?= $e($label) ?></span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <?php endforeach; ?>
                </nav>
                <div class="sidebar-bottom">
                    <p>
                        Build one clear step
                        <br />
                        at a time.
                    </p>
                    <a href="<?= $e($route('guide')) ?>">Explore the guide &rarr;</a>
                </div>
            </aside>
            <main id="main-content" tabindex="-1">
                <header class="topbar">
                    <span>
                        Workspace
                        <span class="slash">/</span>
                        <?= $e($title) ?>
                    </span>
                    <button
                        class="theme-toggle"
                        type="button"
                        data-theme-toggle
                        aria-label="Change color theme"
                    >
                        Theme: system
                    </button>
                </header>
                <div class="page"><?= $content ?></div>
                <footer>
                    <span>COREVIA &middot; V4.0</span>
                    <span>A foundation you can make your own.</span>
                </footer>
            </main>
        </div>
        <div class="sr-only" role="status" aria-live="polite" data-announcement></div>
    </body>
</html>
