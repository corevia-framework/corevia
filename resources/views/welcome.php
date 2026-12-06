<section class="hero">
    <p class="eyebrow">
        <span class="status-dot" aria-hidden="true"></span>
        YOUR NEXT IDEA STARTS HERE
    </p>
    <h1>
        A clear foundation.
        <br />
        <span>Room to build.</span>
    </h1>
    <p class="lede">
        Your application is ready for its first page, its own data and the people who will use it.
        Start small. Keep every part intentional.
    </p>
    <div class="actions">
        <a class="button primary" href="<?= $e($route('workspace')) ?>">Open your workspace &rarr;</a>
        <a class="button secondary" href="<?= $e($route('guide')) ?>">Build your first route</a>
    </div>
    <div class="runtime">
        <span>PHP first</span>
        <span>Database optional</span>
        <span>Your application, your code</span>
    </div>
</section>
<section class="section-heading">
    <div>
        <p class="eyebrow">MAKE IT YOURS</p>
        <h2>One useful step at a time.</h2>
    </div>
    <span class="muted">A SMALL START, A STRONG FOUNDATION</span>
</section>
<div class="steps-grid">
    <a class="card" href="<?= $e($route('guide')) ?>">
        <span class="number">01 / YOUR FIRST PAGE</span>
        <h3>Give your idea an address</h3>
        <p>
            Connect a named route to a controller and an escaped view. Keep behavior easy to follow.
        </p>
        <code>routes/web.php</code>
    </a>
    <a class="card" href="<?= $e($route('database')) ?>">
        <span class="number">02 / YOUR DATA</span>
        <h3>Choose what fits</h3>
        <p>
            Begin without a database, or configure an explicit SQL or document connection when you
            need one.
        </p>
        <code>config/settings/database.php</code>
    </a>
    <a class="card" href="<?= $e($route('contact')) ?>">
        <span class="number">03 / YOUR FIRST INTERACTION</span>
        <h3>Make something happen</h3>
        <p>
            Try a validated form with protected requests. Then replace the example with your own
            work.
        </p>
        <code>app/Http/</code>
    </a>
</div>
<section class="code-panel">
    <div>
        <p class="eyebrow">A COMFORTABLE START</p>
        <h2><?= $hasAuth ? 'Your sign-in kit is installed.' : 'Start with a ready-made sign-in kit.' ?></h2>
        <p><?= $hasAuth
            ? 'Continue shaping the account experience around your application. Your routes, views and assets belong to you.'
            : 'Choose Bootstrap, Tailwind or React. Frontend assets are included, so your host needs no frontend build step.' ?></p>
        <?php if ($hasAuth): ?>
        <a class="text-link" href="/login">Open sign in &rarr;</a>
        <?php else: ?>
        <a class="text-link" href="<?= $e($route('guide')) ?>">
            Learn the application structure &rarr;
        </a>
        <?php endif; ?>
    </div>
    <div>
        <pre id="starter-command"><?= $hasAuth?'php corevia route:list':'php corevia starter:auth --stack=react' ?></pre>
        <button class="button secondary" type="button" data-copy="starter-command">
            Copy command
        </button>
        <p class="note">Run commands in your application directory.</p>
    </div>
</section>
