import { useEffect, useState } from 'react';
import { M1Client, bootstrapCsrf, describeProblem, isProblemError } from './transport';

const client = new M1Client();
export function LocalFirstLogin() {
  const [roles, setRoles] = useState<{ role: string; alias: string }[]>([]);
  const [alias, setAlias] = useState('');
  const [temporary, setTemporary] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [status, setStatus] = useState('');
  useEffect(() => {
    let active = true;
    void client.get<{ roles: { role: string; alias: string }[] }>('/local-test/config')
      .then(data => { if (active) { setRoles(data.roles); setAlias(data.roles[0]?.alias ?? ''); } }).catch(() => {});
    return () => { active = false; };
  }, []);
  if (!roles.length) return null;
  return <section className="m1-panel"><h3>Local test accounts - first password setup</h3>
    <p>These developer-controlled accounts have no university authority. Prepare a temporary password in the local terminal first.
      Replace it here before normal login. Admin and coordinator accounts must then enroll TOTP.</p>
    <form onSubmit={event => {
      event.preventDefault(); setBusy(true); setStatus('');
      void (async () => {
        try {
          await bootstrapCsrf();
          await client.post('/local-test/first-password', { alias, temporaryPassword: temporary, password, password_confirmation: confirmation });
          setStatus('Password setup complete. Sign in below with the new password. Staff must enroll and confirm TOTP before privileged access.');
        } catch (error) {
          setStatus(isProblemError(error) ? describeProblem(error) : 'Setup response unavailable. No automatic retry. Try signing in with the new password before repeating setup.');
        } finally { setTemporary(''); setPassword(''); setConfirmation(''); setBusy(false); }
      })();
    }}>
      <label htmlFor="local-test-alias">Local test account</label><select id="local-test-alias" disabled={busy} value={alias} onChange={event => setAlias(event.target.value)}>
        {roles.map(role => <option value={role.alias} key={role.role}>{role.role}: {role.alias}</option>)}
      </select>
      <label htmlFor="local-temporary">Temporary password</label><input id="local-temporary" type="password" autoComplete="off" value={temporary} onChange={event => setTemporary(event.target.value)} minLength={16} maxLength={72} required disabled={busy}/>
      <label htmlFor="local-new">New permanent password</label><input id="local-new" type="password" autoComplete="new-password" value={password} onChange={event => setPassword(event.target.value)} minLength={16} maxLength={72} required disabled={busy}/>
      <label htmlFor="local-confirm">Confirm new password</label><input id="local-confirm" type="password" autoComplete="new-password" value={confirmation} onChange={event => setConfirmation(event.target.value)} minLength={16} maxLength={72} required disabled={busy}/>
      <button disabled={busy}>{busy ? 'Completing setup...' : 'Complete first password setup'}</button>
    </form>{status && <p role="status">{status}</p>}
    <p>Setup expires after 24 hours. Existing configured accounts are never reset by this screen. No email is sent to .test aliases.</p>
  </section>;
}
