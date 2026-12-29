import { useState, type FormEvent } from 'react';
import logoMark from '../assets/logo-mark.svg';
import { ApiError } from '../api/client';
import { useAuth } from '../state/auth';

export default function Login() {
  const { login } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [show, setShow] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await login(email.trim(), password);
    } catch (err) {
      const apiErr = err as ApiError;
      setError(apiErr.status === 429 ? 'Too many tries. Wait a minute and try again.' : apiErr.errors?.email?.[0] ?? apiErr.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="login">
      <aside className="login__brand" aria-hidden="true">
        <div className="login__mark">
          <img src={logoMark} alt="" />
          <span>Rawtech Sales</span>
        </div>
        <div className="login__pitch">
          <h2>Every chat, every brand, one desk.</h2>
          <p>Live chat and leads for the Rawtech sales team.</p>
        </div>
        <small>© {new Date().getFullYear()} Rawtech Digital</small>
      </aside>

      <main className="login__main">
        <form className="login__form" onSubmit={submit} noValidate>
          <img src="/favicon.svg" alt="" className="login__logo-sm" />
          <h1>Sign in</h1>
          <p className="login__sub">Use your work email and password.</p>

          <label htmlFor="login-email">Email</label>
          <input id="login-email" className="field" type="email" autoComplete="username" placeholder="name@company.com" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />

          <label htmlFor="login-password">Password</label>
          <div className="login__pw">
            <input id="login-password" className="field" type={show ? 'text' : 'password'} autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
            <button type="button" className="login__show" onClick={() => setShow((v) => !v)} aria-label={show ? 'Hide password' : 'Show password'}>{show ? 'Hide' : 'Show'}</button>
          </div>

          {error && <p className="login__error" role="alert">{error}</p>}
          <button type="submit" className="login__submit" disabled={busy || !email || !password}>{busy ? 'Signing in…' : 'Sign in'}</button>
          <p className="login__help">Forgot your password? Ask your admin to reset it.</p>
        </form>
      </main>
    </div>
  );
}
