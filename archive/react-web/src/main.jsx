import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './style.css';

const panel = ['admin', 'client', 'lawyer'].includes(location.pathname.slice(1)) ? location.pathname.slice(1) : 'lawyer';
let csrf = '';
async function api(path, data) {
  const multipart = data instanceof FormData;
  const response = await fetch('/api/v1' + path, { credentials: 'same-origin', method: data ? 'POST' : 'GET',
    headers: { Accept: 'application/json', ...(!multipart && {'Content-Type': 'application/json'}), 'X-CSRF-TOKEN': csrf }, body: data ? (multipart ? data : JSON.stringify(data)) : undefined });
  const result = await response.json();
  if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Request failed.');
  return result;
}
function App() {
  const params = new URLSearchParams(location.search);
  const [mode, setMode] = useState(params.has('reset_token') ? 'reset' : 'login');
  const [state, setState] = useState(null);
  const [queue, setQueue] = useState([]);
  const [files, setFiles] = useState([]);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  async function refresh() {
    const session = await api('/session'); csrf = session.csrf_token; setState(session);
    if (session.user?.account_type === 'admin' && session.user.account_status === 'active') {
      const page = await api('/admin/applications');
      setQueue(await Promise.all(page.data.map(async item => ({...item, files:(await api('/applications/'+item.id+'/credentials')).data}))));
    }
    setFiles(session.application && session.user?.account_status === 'active' ? (await api('/applications/'+session.application.id+'/credentials')).data : []);
  }
  useEffect(() => { refresh().catch(e => setError(e.message)); }, []);
  async function run(action) {
    setBusy(true); setError(''); setMessage('');
    try { const result = await action(); setMessage(result?.message || 'Saved.'); await refresh(); }
    catch (e) { setError(e.message); } finally { setBusy(false); }
  }
  function authSubmit(e) {
    e.preventDefault(); const fields = Object.fromEntries(new FormData(e.currentTarget));
    const path = { login: '/login', register: '/register', forgot: '/forgot-password', reset: '/reset-password' }[mode];
    run(async () => { const result = await api(path, { ...fields, account_type: panel, token: params.get('reset_token') });
      if (mode === 'reset') { history.replaceState({}, '', '/' + panel); setMode('login'); }
      return result;
    });
  }
  const user = state?.user;
  const application = state?.application;
  return <div className="layout"><aside><a className="brand" href="/lawyer"><span className="mark">Ω</span> OM EPSILON</a><div className="aside-body"><p className="eyebrow">YOUR PRACTICE, CONNECTED</p><h1>More clarity.<br/>Better legal work.</h1><p>A dedicated workspace for your professional practice, documents and client relationships.</p><div className="aside-note"><span>01 / FOUNDATION</span><p>Account activation and professional review are separate steps.</p></div></div><footer>Private by design. Permission by purpose.</footer></aside>
    <main><nav>{['lawyer','client','admin'].map(p => <a key={p} href={'/'+p} aria-current={panel===p?'page':undefined}>{p === 'lawyer' ? 'Lawyer & Firm' : p === 'client' ? 'Client' : 'Administration'}</a>)}</nav>
      <section className="content"><p className="eyebrow">{panel.toUpperCase()} WORKSPACE</p>
      {error && <div className="notice error" role="alert">{error}</div>}{message && <div className="notice" role="status">{message}</div>}
      {!state ? <p>Loading your account…</p> : !user ? <><h2>{({login:'Welcome back',register:'Create your account',forgot:'Recover your account',reset:'Set a new password'})[mode]}</h2><p className="muted">{panel==='admin'?'Sign in with your individually provisioned administrative account.':'Your account is the first step. Your records stay private until you choose to share them.'}</p>
      <form onSubmit={authSubmit}>
        {mode==='register' && <><label>Full name<input name="name" autoComplete="name" required maxLength={150}/></label><label>Mobile number<input name="mobile" autoComplete="tel" required maxLength={30}/></label></>}
        <label>Email address<input name="email" type="email" defaultValue={params.get('email')||''} autoComplete="email" required/></label>
        {mode!=='forgot' && <label>Password<input name="password" type="password" autoComplete={mode==='login'?'current-password':'new-password'} minLength={mode==='login'?1:12} required/></label>}
        {['register','reset'].includes(mode) && <><label>Confirm password<input name="password_confirmation" type="password" autoComplete="new-password" minLength={12} required/></label><p className="hint">Use at least 12 characters, including letters and numbers.</p></>}
        <button disabled={busy}>{busy?'Please wait…':({login:'Sign in',register:'Create account',forgot:'Send recovery email',reset:'Reset password'})[mode]} <span>→</span></button>
      </form><div className="actions">{mode==='login'?<><button className="link" onClick={()=>setMode('forgot')}>Forgot password?</button>{panel!=='admin'&&<button className="link" onClick={()=>setMode('register')}>Create an account</button>}</>:<button className="link" onClick={()=>setMode('login')}>Back to sign in</button>}</div></>
      : <><div className="heading"><div><h2>Hello, {user.name}</h2><p className="muted">{user.public_id || 'Identity issued after email verification'}</p></div><button className="secondary" disabled={busy} onClick={()=>run(()=>api('/logout',{}))}>Sign out</button></div>
        {user.account_type!==panel && <div className="notice">You are signed in as {user.account_type}. <a href={'/'+user.account_type}>Open your account panel →</a></div>}
        <div className="status-grid"><article><span>ACCOUNT</span><strong>{user.account_status}</strong></article><article><span>EMAIL</span><strong>{user.email_verified_at?'Verified':'Awaiting verification'}</strong></article>{user.account_type==='lawyer'&&<article><span>PROFESSIONAL REVIEW</span><strong>{application?.status.replaceAll('_',' ') || 'Not submitted'}</strong></article>}</div>
        {!user.email_verified_at && <div className="card"><h3>Verify your email</h3><p>Open the verification email to activate your basic account. Mobile ownership is not verified by this email.</p><button disabled={busy} onClick={()=>run(()=>api('/verification/resend',{}))}>Resend verification</button><button className="link" onClick={()=>run(refresh)}>Refresh status</button></div>}
        {user.account_status==='active' && user.account_type==='lawyer' && <><div className="notice">Professional actions require approved credentials, active practice membership and an eligible plan. This foundation does not yet enable case management or paid services.</div>
          {application?.review_reason&&<div className="card"><h3>Review feedback</h3><p>{application.review_reason}</p><small>Application {application.reference}</small></div>}
          {application&&<div className="card"><h3>Supporting credentials</h3><p className="muted">PDF, JPEG or PNG. Development upload limit: 10 MB. Every file must pass safety scanning before it can be opened or approved.</p>{files.map(file=><p key={file.id}>{file.original_name} · revision {file.revision} · {file.scan_status.replaceAll('_',' ')} {file.scan_status==='clean'&&<a href={'/api/v1/credentials/'+file.id+'/download'}>Download</a>}</p>)}{['submitted','more_information'].includes(application.status)&&<form onSubmit={e=>{e.preventDefault();const data=new FormData(e.currentTarget);run(()=>api('/lawyer/credentials',data));}}><label>Credential file<input type="file" name="credential" accept=".pdf,.jpg,.jpeg,.png" required/></label><button disabled={busy}>Upload for safety scan →</button></form>}<button className="link" onClick={()=>run(refresh)}>Refresh scan status</button></div>}
          {(!application||application.status==='more_information')&&<div className="card"><h3>Professional details</h3><p className="muted">Submit your details, then upload supporting credentials for this revision.</p><form onSubmit={e=>{e.preventDefault();const values=Object.fromEntries(new FormData(e.currentTarget));run(()=>api('/lawyer/application',values));}}>
            {[['bar_council','Bar Council'],['enrolment_number','Enrolment number'],['practice_name','Practice / firm name'],['city','City']].map(([name,title])=><label key={name}>{title}<input name={name} required maxLength={255} defaultValue={application?.[name]||''}/></label>)}<button disabled={busy}>Submit professional details →</button>
          </form></div>}</>}
        {user.account_status==='active'&&user.account_type==='client'&&<div className="card"><h3>Your basic account is active</h3><p>No manual client approval is needed. Lawyer search, bookings and private document workflows will be added in their planned development phases.</p></div>}
        {user.account_status==='active'&&user.account_type==='admin'&&<div className="card"><h3>Lawyer review queue</h3><p className="muted">Review the current-revision credentials and record the extent of your verification. Approval requires all current files to pass safety scanning.</p>{!queue.length?<p>No applications submitted yet.</p>:queue.map(item=><article className="application" key={item.id}><h4>{item.name}</h4><p>{item.practice_name} · {item.city}</p><p>{item.bar_council} · {item.enrolment_number}</p><span className="badge">{item.status.replaceAll('_',' ')}</span>{item.files.map(file=><p key={file.id}>Revision {file.revision} · {file.original_name} · {file.scan_status.replaceAll('_',' ')} {file.scan_status==='clean'&&<a href={'/api/v1/credentials/'+file.id+'/download'}>Download for review</a>}</p>)}{item.status==='submitted'&&<form onSubmit={e=>{e.preventDefault();run(()=>api('/admin/applications/'+item.id+'/decision',{...Object.fromEntries(new FormData(e.currentTarget)),revision:item.revision}));}}><label>Decision<select name="decision"><option value="more_information">Request more information</option><option value="rejected">Reject</option><option value="approved">Approve reviewed credentials</option></select></label><label>Verification details / reason<textarea name="reason" required minLength={5} maxLength={2000}/></label><button disabled={busy}>Record decision →</button></form>}</article>)}</div>}
      </>}
      </section><div className="bottom">Om Epsilon · Development foundation · Payments and professional services are not enabled</div></main></div>;
}
createRoot(document.getElementById('root')).render(<App/>);
