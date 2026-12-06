import React, { useEffect, useRef, useState } from 'react';
import { t, errorText } from './presentation.js';
export default function Settings({ session, setSession, loadingError }) {
  const [sessions, setSessions] = useState([]),
    [keys, setKeys] = useState([]),
    [error, setError] = useState(''),
    [notice, setNotice] = useState(''),
    [output, setOutput] = useState(''),
    [busy, setBusy] = useState(''),
    [receipt, setReceipt] = useState('');
  const feedback = useRef(null);
  useEffect(() => {
    if (error) feedback.current?.focus();
  }, [error]);
  useEffect(() => {
    if (!session) return;
    if (!session.user) {
      location.replace('/login');
      return;
    }
    const controller = new AbortController();
    async function load() {
      try {
        const response = await fetch('/auth/account/sessions', {
          credentials: 'same-origin',
          signal: controller.signal,
        });
        const result = await response.json();
        if (!response.ok) throw new Error(errorText(result.error));
        setSessions(result.sessions);
        if (session.passkeys) {
          const response = await fetch('/auth/passkeys', {
            credentials: 'same-origin',
            signal: controller.signal,
          });
          const result = await response.json();
          if (!response.ok) throw new Error(errorText(result.error));
          setKeys(result.passkeys);
        }
      } catch (error) {
        if (error.name !== 'AbortError') setError(error.message);
      }
    }
    load();
    return () => controller.abort();
  }, [session?.csrf]);
  async function send(event, exportData = false) {
    event.preventDefault();
    if (!session || busy) return;
    const action = event.currentTarget.action,
      payload = Object.fromEntries(new FormData(event.currentTarget));
    setBusy(action);
    setError('');
    try {
      const response = await fetch(action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': session.csrf,
          Accept: 'application/json',
        },
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(errorText(result.error));
      if (exportData) {
        const url = URL.createObjectURL(
          new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' }),
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = 'corevia-account-export.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        return;
      }
      if (result.operation_id) {
        setReceipt(result.operation_id);
        return;
      }
      setNotice(t(result.message ?? ''));
      if (result.setup || result.recovery_codes)
        setOutput(JSON.stringify(result.setup ?? result.recovery_codes, null, 2));
      if (result.csrf)
        setSession((previous) => ({
          ...previous,
          csrf: result.csrf,
          mfa_enabled:
            typeof result.mfa_enabled === 'boolean' ? result.mfa_enabled : previous.mfa_enabled,
        }));
      if (result.authorization_url) {
        const url = new URL(result.authorization_url);
        if (url.protocol !== 'https:' || url.username || url.password)
          throw new Error(t('Provider login failed.'));
        location.assign(url.href);
      } else if (result.redirect) {
        const url = new URL(result.redirect, location.origin);
        if (url.origin !== location.origin) throw new Error(t('Please try again.'));
        location.assign(url.href);
      }
    } catch (error) {
      setError(error.message);
    } finally {
      setBusy('');
    }
  }
  if (receipt)
    return (
      <div className="auth-settings">
        <section className="auth-surface">
          <h1>{t('Delete account')}</h1>
          <p role="status">{t('Erasure reference: :operation', { operation: receipt })}</p>
          <a href="/login">{t('Back to sign in')}</a>
        </section>
      </div>
    );
  if (!session?.user)
    return (
      <div className="auth-settings">
        <section className="auth-surface">
          <h1>{t('Account settings')}</h1>
          <p role={loadingError ? 'alert' : 'status'}>
            {loadingError || t('Loading your workspace…')}
          </p>
        </section>
      </div>
    );
  const token = <input type="hidden" name="_token" value={session.csrf} />;
  const confirmation = (requiredCode = false) => (
    <>
      <label>
        {t('Current password')}
        <input type="password" name="current_password" autoComplete="current-password" required />
      </label>
      <label>
        {t('Authenticator or recovery code')}
        <input name="code" autoComplete="one-time-code" maxLength={32} required={requiredCode} />
      </label>
    </>
  );
  const form = (action, label, children, exportData = false) => (
    <form
      method="post"
      action={action}
      aria-busy={busy === new URL(action, location.origin).href}
      onSubmit={(event) => send(event, exportData)}
    >
      {token}
      {children}
      <button disabled={Boolean(busy)}>{t(label)}</button>
    </form>
  );
  return (
    <div className="auth-settings">
      <h1>{t('Account settings')}</h1>
      <p>
        <a href="/dashboard">{t('Back to dashboard')}</a> &middot; <bdi>{session.user.email}</bdi>
      </p>
      <p
        id="auth-feedback"
        data-account-notice
        ref={feedback}
        tabIndex={-1}
        role={error ? 'alert' : 'status'}
        aria-live={error ? 'assertive' : 'polite'}
        aria-atomic="true"
      >
        {error || notice}
      </p>
      <pre data-account-output>{output}</pre>
      {['profile', 'email', 'password'].map((operation) => {
        const label = { profile: 'Name', email: 'Email', password: 'Password' }[operation],
          name = { profile: 'name', email: 'email', password: 'password' }[operation];
        return (
          <section key={operation}>
            <h2>{t('Change ' + label.toLowerCase())}</h2>
            {form(
              '/auth/account/' + operation,
              'Save ' + label.toLowerCase(),
              <>
                <label>
                  {t(label)}
                  <input
                    name={name}
                    type={operation === 'profile' ? 'text' : operation}
                    autoComplete={
                      operation === 'password'
                        ? 'new-password'
                        : operation === 'profile'
                          ? 'name'
                          : 'email'
                    }
                    maxLength={
                      operation === 'profile' ? 80 : operation === 'email' ? 254 : undefined
                    }
                    minLength={operation === 'password' ? 12 : undefined}
                    required
                  />
                </label>
                {operation === 'password' && (
                  <label>
                    {t('Confirm new password')}
                    <input
                      type="password"
                      name="password_confirmation"
                      autoComplete="new-password"
                      required
                    />
                  </label>
                )}
                {confirmation()}
              </>,
            )}
          </section>
        );
      })}
      <section>
        <h2>{t('Authenticator')}</h2>
        <p>
          {t(
            session.mfa_available
              ? session.mfa_enabled
                ? 'Enabled. Each code can be used once.'
                : 'Not enabled. Setup needs an authenticator app.'
              : 'Authenticator setup is currently unavailable. Contact your administrator.',
          )}
        </p>
        {session.mfa_available &&
          (session.mfa_enabled ? ['disable'] : ['setup', 'enable']).map((operation) => (
            <React.Fragment key={operation}>
              {form(
                '/auth/mfa/' + operation,
                {
                  setup: 'Start authenticator setup',
                  enable: 'Confirm authenticator setup',
                  disable: 'Disable authenticator',
                }[operation],
                confirmation(operation !== 'setup'),
              )}
            </React.Fragment>
          ))}
      </section>
      {session.passkeys && (
        <section>
          <h2>{t('Passkeys')}</h2>
          {keys.length === 0 && <p>{t('No passkeys enrolled.')}</p>}
          <ul>
            {keys.map((key) => (
              <li key={key.id}>
                <strong>{key.label}</strong>
                {form(
                  '/auth/passkeys/remove',
                  'Remove passkey',
                  <>
                    <input type="hidden" name="id" value={key.id} />
                    {confirmation()}
                  </>,
                )}
              </li>
            ))}
          </ul>
          <form data-passkey-enroll hidden={!window.PublicKeyCredential || !isSecureContext}>
            {token}
            <label>
              {t('Device label')}
              <input name="label" maxLength={120} required />
            </label>
            {confirmation()}
            <button>{t('Add passkey')}</button>
          </form>
        </section>
      )}
      <section>
        <h2>{t('Active sessions')}</h2>
        <p>
          {t(
            'Credential and role changes revoke all sessions. Revoking other sessions requires your current password and authenticator if enabled.',
          )}
        </p>
        <ul>
          {sessions.map((row) => (
            <li key={row.id}>
              {t(row.current ? 'This session' : 'Other session')} &middot;{' '}
              {t('Expires :time UTC', {
                time: new Date(row.expires * 1000).toISOString().slice(0, 19).replace('T', ' '),
              })}
              {form(
                '/auth/account/sessions/revoke',
                'Revoke session',
                <>
                  <input type="hidden" name="session" value={row.id} />
                  {confirmation()}
                </>,
              )}
            </li>
          ))}
        </ul>
      </section>
      {session.providers?.flatMap((provider) =>
        ['start', 'unlink'].map((operation) => (
          <section key={provider + operation}>
            <h2>{t((operation === 'start' ? 'Link' : 'Unlink') + ' :provider', { provider })}</h2>
            {form(
              '/auth/oauth/' + provider + '/' + operation,
              t((operation === 'start' ? 'Link' : 'Unlink') + ' :provider', { provider }),
              confirmation(),
            )}
          </section>
        )),
      )}
      {session.data_lifecycle && (
        <section>
          <h2>{t('Export account data')}</h2>
          {form('/auth/account/export', 'Export account data', confirmation(), true)}
        </section>
      )}
      <section>
        <h2>{t('Delete account')}</h2>
        <p>
          {t(
            session.data_lifecycle
              ? 'Account erasure is processed through the registered application data policies.'
              : 'This permanently removes the account and its authentication data. Application resources require your own deletion policy.',
          )}
        </p>
        {form(
          '/auth/account/delete',
          'Delete account',
          <>
            <label>
              {t('Type DELETE')}
              <input name="confirmation" required />
            </label>
            {confirmation()}
          </>,
        )}
      </section>
    </div>
  );
}
