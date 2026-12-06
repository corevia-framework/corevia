<p class="eyebrow">A SPACE FOR YOUR APPLICATION</p>
<h1>
    Your workspace.
    <br />
    <span>Your next step.</span>
</h1>
<p class="lede">
    This is a starting layout. Add your application's records, summaries and useful actions here
    when they exist.
</p>
<div class="workspace-grid">
    <section class="card">
        <span class="number">PAGES & INTERACTIONS</span>
        <h2>Shape the experience</h2>
        <p>Use the working routes and form example to build your first application flow.</p>
        <a class="text-link" href="<?= $e($route('guide')) ?>">Explore routes ↗</a>
    </section>
    <section class="card">
        <span class="number">ACCOUNTS</span>
        <h2><?= $hasAuth ? 'Continue your account setup' : 'Choose an account experience' ?></h2>
        <p><?= $hasAuth
            ? 'Your auth kit provides its own protected dashboard. Add business permissions before exposing account data.'
            : 'Add an auth kit when your application needs users. This public workspace contains no account information.' ?></p>
        <?php if ($hasAuth): ?>
        <a class="text-link" href="/login">Open sign in ↗</a>
        <?php else: ?>
        <code>php corevia starter:auth</code>
        <?php endif; ?>
    </section>
</div>
<section class="empty-state">
    <span class="empty-symbol" aria-hidden="true">＋</span>
    <h2>Your application data will live here.</h2>
    <p>
        No widgets or business records are configured yet.
        <br />
        Start with something useful for the people you are building for.
    </p>
    <a class="button primary" href="<?= $e($route('database')) ?>">Explore data connections ↗</a>
</section>
