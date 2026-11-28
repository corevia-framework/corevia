# Production and development error pages

Corevia renders a responsive HTML error page for browser requests, including 404,
405, request errors and unexpected HTTP/bootstrap failures. Production pages contain a
safe explanation, a home link and a reference ID. They never render exception messages,
stack traces, request bodies, credentials or configuration values.

JSON clients, JSON media types (including +json), API/auth/CVP paths and AJAX requests
retain their existing JSON error formats. Requests without an explicit HTML preference
retain the legacy JSON/CVP behavior. HEAD responses have no body.

## Enable local debugging

Set actual process environment variables; copying .env.example does not load them.

~~~powershell
$env:APP_ENV = 'development'
$env:APP_DEBUG = 'true'
php corevia serve
~~~

Debug diagnostics require all three: an allowed development/local/test environment,
APP_DEBUG=true (or app.debug=true when the environment override is absent), and a
loopback client address. APP_ENV=production or staging always disables details, even
when APP_DEBUG=true. Request query parameters cannot enable diagnostics.

The debug page displays the exception type, a bounded safe message, the request method/
path without query parameters, and relative source locations/stack calls. Credential-like
messages are withheld. Arguments, headers, cookies, environment dumps and source contents
are omitted. PHP 8.4 closure names and anonymous class names are normalized to avoid
absolute paths in stack labels. Application source is never read through an error-page URL.

Error pages are escaped, non-cacheable and protected by a nonce-based Content Security
Policy, anti-framing and nosniff headers. No Node build, JavaScript or external assets are
required. A failed handler's buffered partial output is discarded before a server-error
response; bootstrap configuration/parse failures use the same boundary. Streaming API
responses retain their existing error events rather than being replaced with HTML.

Set APP_ENV=production and APP_DEBUG=false for deployment, with public/ as the webroot.
Debug mode is for trusted local development, not a public reverse-proxy development host.
Application-owned validation/auth forms continue to render their existing feedback.

## Local staging application

The private local stage is under storage/local-stage in the implementation worktree.
It is ignored by Git and excluded from distribution, including credentials and SQLite data.

- Stage: http://127.0.0.1:8092
- Admin: http://127.0.0.1:8092/admin/login
- Inventory: http://127.0.0.1:8092/inventory/products
- Production-style failure: http://127.0.0.1:8092/stage/error
- Missing page: http://127.0.0.1:8092/stage/not-found
- Debug failure: http://127.0.0.1:8093/stage/error
- Redacted debug message: http://127.0.0.1:8093/stage/redacted-error

The stage uses APP_ENV=staging with debugging off, so it can be exercised over local
HTTP. It is a production-style error preview, not an HTTPS production deployment.
The debug process uses APP_ENV=development with debugging on. Both bind only to
127.0.0.1 and share the same disposable application/database.

Read storage/local-stage/credentials-private.json locally for the generated administrator
account. No default password is embedded in the source or displayed on the web page.
The panel includes Bootstrap, all ten themes, users/roles/settings/audit and real
Inventory CRUD with two sample products. No production sites are used and no mail is sent.

Start/restart from the implementation worktree:

~~~sh
python storage/local-stage/serve.py
~~~

Stop from another terminal:

~~~sh
python storage/local-stage/stop.py
~~~

Keep the server terminal open when running it yourself. The stop helper controls only
the owned supervisor/children; it does not terminate unrelated PHP processes.
Preview failure routes exist only in the private staging app and are not framework routes.

## Automated coverage

~~~sh
php tests/v402/errors.php
python tests/v402/error-pages.py
~~~

The HTTP suite checks both root and split-package front controllers across production,
staging, development with debug off and development with debug on. It covers HTML/JSON
negotiation, forced production privacy, credential/argument/header/cookie/path redaction,
buffered partial output, request-size failures, HEAD, bootstrap exceptions and real PHP
configuration syntax errors. All 88 requests passed on PHP 8.2, 8.3 and 8.4.

The actual local stage also passed browser login, real CRUD, ten-theme availability,
production/debug/404 pages, sensitive-message redaction, desktop/mobile screenshots
and a check for CSP/browser errors. An initial PHP 8.4 test exposed absolute filenames
inside closure labels; that was fixed and all three runtime suites passed on repeat.

![Production error, desktop](images/production-error-desktop.png)
![Production error, mobile](images/production-error-mobile.png)
![Local debug diagnostics, desktop](images/debug-error-desktop.png)
![Local debug diagnostics, mobile](images/debug-error-mobile.png)

The HTTP suite also forces PHP output_buffering=4096 and verifies that an SSE first
chunk arrives before a client acknowledgment releases the producer. Streaming responses
bypass the new error capture buffer; ordinary failed-response partial output stays protected.
