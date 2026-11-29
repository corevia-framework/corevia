# Views, layouts and frontend stacks

Corevia keeps PHP templates as application-owned PHP. Use the provided escaping helper
for every untrusted value. Layout section strings escape automatically; template bodies
and captured markup are trusted application HTML. Do not wrap submitted HTML in TrustedHtml.

~~~sh
php corevia make:layout Dashboard --preset=sidebar --stack=bootstrap
php corevia make:view products/index --layout=Dashboard
php corevia make:component card
~~~

A child template at resources/views/products/index.php can use:

~~~php
<?php
$__layout->extend('layouts.Dashboard');
$__layout->section('title', $title ?? 'Products');
?>
<h1><?= $e($title ?? 'Products') ?></h1>
<?= $__layout->partial('components.card', ['title' => 'Inventory', 'text' => $message ?? 'Ready']) ?>
~~~

The parent renders sections with:

~~~php
<title><?= $__layout->yield('title', 'Corevia') ?></title>
<main><?= $__layout->yield('content') ?></main>
~~~

Use start('toolbar') and end() to capture application markup for another section,
then yield('toolbar') in the parent. Escape data inside captured markup with $e.
Inheritance can nest; child sections take precedence. A missing parent, inheritance
cycle, invalid name, traversal, absolute path or symlink fails explicitly. The legacy
$__render helper continues to work. Module views resolve beneath
resources/views/modules/<module>/ and use the matching module layout binding.

| Feature | Bootstrap | Tailwind | React |
| --- | --- | --- | --- |
| app:new web/auth/AI composition | Supported | Supported | Supported via existing frontend |
| Existing starter:auth | Prebuilt, no Node needed to install | Prebuilt, no Node needed to install | Prebuilt auth assets; Node for rebuilding edits |
| make:view / make:layout | Escaped PHP inheritance | Escaped PHP inheritance | Actual JSX component/layout, for the application's build pipeline |
| Complete make:crud web forms | Supported | Supported | Explicitly rejected; generate --api and build the React UI |
| admin:install | Fully functional, prebuilt | Fully functional, prebuilt | Explicitly rejected with actionable supported alternatives |
| Theme/layout settings in admin | Ten persistent presets/custom colors/sidebar/topnav | Same | No React admin completion claim |

No remote CDN or mandatory npm operation is introduced by PHP generation. Existing
React source/build workflows and their checked-in assets remain intact. JSX generation
is not a claim that an arbitrary React application has already been bundled and mounted.
See [the admin guide](admin.md) for real desktop/mobile/theme screenshots.

For the existing starter commands, keep their supported feature/stack flags:

~~~sh
php corevia app:new /new/application --features=auth --stack=bootstrap --runtime-path=/built/runtime
php corevia app:new /new/tailwind-application --features=auth --stack=tailwind --runtime-path=/built/runtime
php corevia app:new /new/react-application --features=auth --stack=react --runtime-path=/built/runtime
php corevia starter:auth --stack=bootstrap
~~~

Use new output directories. app:new consumes a verified built runtime, produced by
tools/v4-package.py; it is separate from root-project Composer create-project. Existing
auth starter installation refuses conflicting app files. Choose auth-first if public
account screens are needed alongside admin; do not replace an installed admin identity
store by blindly installing another auth configuration.
