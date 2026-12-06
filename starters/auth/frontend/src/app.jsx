import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { t, errorText } from './presentation.js';
import Settings from './settings.jsx';
function Feedback({ error = '', notice = '' }) {
  const ref = useRef(null);
  useEffect(() => {
    if (error) ref.current?.focus();
  }, [error]);
  return (
    <p
      id="auth-feedback"
      data-account-notice
      ref={ref}
      tabIndex={-1}
      role={error ? 'alert' : 'status'}
      aria-live={error ? 'assertive' : 'polite'}
      aria-atomic="true"
    >
      {error || notice}
    </p>
  );
}
function Story() {
  return (
    <aside className="auth-story">
      <p>COREVIA / V4</p>
      <h2>{t('Your next chapter starts here.')}</h2>
      <p>{t('A space for your work, your ideas and the people you build for.')}</p>
    </aside>
  );
}
async function sendJson(path, payload, csrf) {
  const response = await fetch(path, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': csrf,
      Accept: 'application/json',
    },
    body: JSON.stringify(payload),
  });
  const result = await response.json();
  if (!response.ok) throw new Error(errorText(result.error));
  return result;
}
function AccountPanel({ session, loadingError }) {
  const [token, setToken] = useState(''),
    [error, setError] = useState(''),
    [notice, setNotice] = useState(''),
    [busy, setBusy] = useState(false);
  const page = location.pathname;
  useEffect(() => {
    function capture() {
      const parameters = new URLSearchParams(location.hash.slice(1));
      if (!parameters.has('token')) return;
      const value = parameters.get('token') ?? '';
      setToken(/^[a-f0-9]{64}$/.test(value) ? value : '');
      history.replaceState(null, '', location.pathname);
    }
    capture();
    addEventListener('hashchange', capture);
    return () => removeEventListener('hashchange', capture);
  }, []);
  async function send(event, operation) {
    event.preventDefault();
    if (!session || busy) return;
    const payload = { ...Object.fromEntries(new FormData(event.currentTarget)), token };
    setBusy(true);
    setError('');
    try {
      const result = await sendJson('/auth/' + operation, payload, session.csrf);
      setNotice(t(result.message));
      if (operation === 'password/reset') location.assign('/login');
      if (operation === 'email/verify') location.assign('/dashboard');
    } catch (error) {
      setError(error.message);
    } finally {
      setBusy(false);
    }
  }
  const title = t(
    page === '/forgot-password'
      ? 'Forgot your password?'
      : page === '/reset-password'
        ? 'Choose a new password.'
        : 'Verify your email.',
  );
  return (
    <div className="auth-layout">
      <Story />
      <section className="auth-surface">
        <p className="auth-eyebrow">COREVIA / {t('Account settings')}</p>
        <h1>{title}</h1>
        <Feedback error={error || loadingError} notice={notice} />
        {page === '/forgot-password' ? (
          <>
            <p>{t('Enter your email to request a recovery link.')}</p>
            <form
              method="post"
              action="/auth/password/forgot"
              aria-busy={busy}
              onSubmit={(event) => send(event, 'password/forgot')}
            >
              <input type="hidden" name="_token" value={session?.csrf ?? ''} />
              <label>
                {t('Email address')}
                <input
                  type="email"
                  name="email"
                  autoComplete="email"
                  maxLength={254}
                  aria-describedby={error ? 'auth-feedback' : undefined}
                  required
                />
              </label>
              <button disabled={!session || busy}>{t('Send recovery link')}</button>
            </form>
          </>
        ) : page === '/reset-password' ? (
          <form
            method="post"
            action="/auth/password/reset"
            aria-busy={busy}
            onSubmit={(event) => send(event, 'password/reset')}
          >
            <input type="hidden" name="_token" value={session?.csrf ?? ''} />
            <input type="hidden" name="token" value={token} />
            <label>
              {t('New password')}
              <input
                type="password"
                name="password"
                autoComplete="new-password"
                minLength={12}
                required
              />
            </label>
            <label>
              {t('Confirm password')}
              <input
                type="password"
                name="password_confirmation"
                autoComplete="new-password"
                required
              />
            </label>
            <button disabled={!session || busy || !token}>{t('Update password')}</button>
          </form>
        ) : !session?.user ? (
          <p>{t('Sign in to the account that requested this link, then open the link again.')}</p>
        ) : session.email_verified ? (
          <p>
            {t('Your email is verified. Your workspace is ready.')}{' '}
            <a href="/dashboard">{t('Open dashboard')}</a>
          </p>
        ) : (
          <>
            <p>{t('Confirm the link from your email, or request a new one.')}</p>
            <form
              method="post"
              action="/auth/email/verify"
              aria-busy={busy}
              onSubmit={(event) => send(event, 'email/verify')}
            >
              <input type="hidden" name="_token" value={session.csrf} />
              <input type="hidden" name="token" value={token} />
              <button disabled={!token || busy}>{t('Confirm email')}</button>
            </form>
            <form
              method="post"
              action="/auth/email/resend"
              onSubmit={(event) => send(event, 'email/resend')}
            >
              <input type="hidden" name="_token" value={session.csrf} />
              <button disabled={busy}>{t('Send verification link')}</button>
            </form>
          </>
        )}
        <p>
          <a href="/login">{t('Back to sign in')}</a>
        </p>
      </section>
    </div>
  );
}
function App() {
  const [session, setSession] = useState(null),
    [error, setError] = useState(''),
    [busy, setBusy] = useState(false);
  const register = location.pathname === '/register';
  useEffect(() => {
    const controller = new AbortController();
    fetch('/auth/session', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    })
      .then((response) => {
        if (!response.ok) throw new Error(t('Unable to open your session.'));
        return response.json();
      })
      .then(setSession)
      .catch((error) => {
        if (error.name !== 'AbortError') setError(error.message);
      });
    return () => controller.abort();
  }, []);
  async function providerStart(event) {
    event.preventDefault();
    if (!session || busy) return;
    const action = event.currentTarget.action;
    setBusy(true);
    setError('');
    try {
      const result = await sendJson(action, { _token: session.csrf }, session.csrf);
      const url = new URL(result.authorization_url);
      if (url.protocol !== 'https:' || url.username || url.password)
        throw new Error(t('Provider login failed.'));
      location.assign(url.href);
    } catch (error) {
      setError(error.message);
      setBusy(false);
    }
  }
  async function send(event) {
    event.preventDefault();
    if (!session || busy) return;
    const payload = Object.fromEntries(new FormData(event.currentTarget));
    setBusy(true);
    setError('');
    try {
      const operation = session.user ? 'logout' : register ? 'register' : 'login';
      await sendJson('/auth/' + operation, payload, session.csrf);
      location.assign(operation === 'logout' ? '/login' : '/dashboard');
    } catch (error) {
      setError(error.message);
    } finally {
      setBusy(false);
    }
  }
  if (['/forgot-password', '/reset-password', '/verify-email'].includes(location.pathname))
    return <AccountPanel session={session} loadingError={error} />;
  if (location.pathname === '/account')
    return <Settings session={session} setSession={setSession} loadingError={error} />;
  return (
    <div className={session?.user ? 'auth-settings' : 'auth-layout'}>
      {!session?.user && <Story />}
      <section className="auth-surface">
        <p className="auth-eyebrow">COREVIA / {t('Your workspace')}</p>
        <h1>
          {session?.user
            ? t('Welcome, :name', { name: session.user.name })
            : t(register ? 'Make it yours.' : 'Welcome back.')}
        </h1>
        <p className="auth-muted">
          {session?.user
            ? t('You are signed in as :email.', { email: session.user.email })
            : t(
                register
                  ? 'Create your account to open your workspace.'
                  : 'Sign in to continue building.',
              )}
        </p>
        {session?.user && session.recovery && (
          <p>
            {session.email_verified ? (
              t('Email verified.')
            ) : (
              <a href="/verify-email">{t('Verify email')}</a>
            )}
          </p>
        )}
        {session?.user && (
          <p>
            <a href="/account">{t('Account settings')}</a>
          </p>
        )}
        <Feedback error={error} />
        <form
          method="post"
          action={session?.user ? '/logout' : register ? '/register' : '/login'}
          onSubmit={send}
          aria-busy={busy}
        >
          <input type="hidden" name="_token" value={session?.csrf ?? ''} />
          {!session?.user && (
            <>
              {register && (
                <label>
                  {t('Your name')}
                  <input
                    name="name"
                    autoComplete="name"
                    maxLength={80}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? 'auth-feedback' : undefined}
                    required
                  />
                </label>
              )}
              <label>
                {t('Email address')}
                <input
                  name="email"
                  type="email"
                  autoComplete="username"
                  maxLength={254}
                  aria-invalid={Boolean(error)}
                  aria-describedby={error ? 'auth-feedback' : undefined}
                  required
                />
              </label>
              <label>
                {t('Password')}
                <input
                  name="password"
                  type="password"
                  autoComplete={register ? 'new-password' : 'current-password'}
                  minLength={register ? 12 : undefined}
                  aria-invalid={Boolean(error)}
                  aria-describedby={
                    error ? 'auth-feedback' : register ? 'password-hint' : undefined
                  }
                  required
                />
              </label>
              {!register && (
                <>
                  <label>
                    {t('Authenticator or recovery code (if enabled)')}
                    <input name="code" autoComplete="one-time-code" maxLength={32} />
                  </label>
                  <p>
                    <label>
                      <input type="checkbox" name="remember" value="1" />{' '}
                      {t('Remember me for up to 30 days')}
                    </label>
                  </p>
                </>
              )}
              {register && (
                <label>
                  {t('Confirm password')}
                  <input
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    aria-describedby="password-hint"
                    required
                  />
                  <small id="password-hint">{t('At least 12 characters, at most 72 bytes.')}</small>
                </label>
              )}
            </>
          )}
          <button className="w-full" disabled={!session || busy}>
            {t(
              busy
                ? 'Please wait…'
                : session?.user
                  ? 'Sign out'
                  : register
                    ? 'Create account'
                    : 'Sign in',
            )}
          </button>
        </form>
        {!session?.user && !register && session?.passkeys && (
          <p>
            <button
              type="button"
              data-passkey-login
              hidden={!window.PublicKeyCredential || !isSecureContext}
            >
              {t('Sign in with a passkey')}
            </button>
          </p>
        )}
        {!session?.user &&
          !register &&
          session?.providers?.map((provider) => (
            <form
              key={provider}
              method="post"
              action={'/auth/oauth/' + provider + '/start'}
              onSubmit={providerStart}
            >
              <input type="hidden" name="_token" value={session.csrf} />
              <button disabled={busy}>{t('Continue with :provider', { provider })}</button>
            </form>
          ))}
        {!session?.user && !register && session?.recovery && (
          <p>
            <a href="/forgot-password">{t('Forgot password?')}</a>
          </p>
        )}
        {!session?.user && (
          <p>
            {register ? (
              <a href="/login">{t('Already registered? Sign in')}</a>
            ) : (
              session?.registration && <a href="/register">{t('New here? Create an account')}</a>
            )}
          </p>
        )}
      </section>
    </div>
  );
}
createRoot(document.getElementById('root')).render(<App />);
