import { useEffect, useId, useRef, useState } from 'react';
import { http } from '../api/http';

const MAX_LENGTH = 500;
const HISTORY_LIMIT = 24;
const STORAGE_PREFIX = 'hissa-chat:';
const SUGGESTIONS = {
  investor: ['How do I buy shares?', 'When do rental earnings start?'],
  owner: ['How do I verify my property?', 'How do I submit a final sale?'],
  admin: ['How do I approve a withdrawal?', 'What does the admin dashboard show?'],
};

export function clearChatHistory() {
  for (const key of Object.keys(sessionStorage)) {
    if (key.startsWith(STORAGE_PREFIX)) sessionStorage.removeItem(key);
  }
}

function readHistory(key) {
  try {
    const value = JSON.parse(sessionStorage.getItem(key));
    return Array.isArray(value) ? value.slice(-HISTORY_LIMIT) : [];
  } catch {
    return [];
  }
}

export default function Chatbot({ user }) {
  const id = useId();
  const storageKey = STORAGE_PREFIX + user.id;
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState(() => readHistory(storageKey));
  const [draft, setDraft] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [pending, setPending] = useState('');
  const sending = useRef(false);
  const trigger = useRef(null);
  const title = useRef(null);
  const list = useRef(null);

  useEffect(() => {
    sessionStorage.setItem(storageKey, JSON.stringify(messages));
  }, [messages, storageKey]);

  useEffect(() => {
    if (open) title.current?.focus({ preventScroll: true });
  }, [open]);

  useEffect(() => {
    if (list.current) list.current.scrollTop = list.current.scrollHeight;
  }, [messages, pending, open]);

  function close() {
    setOpen(false);
    trigger.current?.focus({ preventScroll: true });
  }

  function toggle() {
    if (open) {
      close();
      return;
    }

    // When the footer enters the viewport, leave room above the launcher.
    const start = trigger.current.getBoundingClientRect().bottom;
    const room = Math.min(320, window.innerHeight - 16);
    if (start < room) window.scrollBy({ top: start - room });
    setOpen(true);
  }

  async function send(question) {
    const message = question.trim();
    if (!message || Array.from(message).length > MAX_LENGTH || sending.current) return;

    sending.current = true;
    setBusy(true);
    setError('');
    setDraft('');
    setPending(message);
    try {
      const { reply } = await http.post('/chatbot', { message });
      setMessages((history) => [...history, { speaker: 'You', text: message }, { speaker: 'Hissa Assistant', text: reply }].slice(-HISTORY_LIMIT));
    } catch (problem) {
      const arabic = /\p{Script=Arabic}/u.test(message);
      setDraft((current) => current || message);
      setError(problem.status === 503
        ? arabic ? 'مساعد حصة غير متاح الآن. تأكد من تشغيل Ollama، ثم حاول مجددًا.' : 'Hissa Assistant is unavailable. Make sure Ollama is running, then try again.'
        : problem.message);
    } finally {
      setPending('');
      setBusy(false);
      sending.current = false;
    }
  }

  return (
    <div className="hissa-chat">
      {open && <section className="chat-window" id={id} role="dialog" aria-labelledby={id + '-title'} onKeyDown={(event) => {
        if (event.key === 'Escape') close();
      }}>
        <header className="chat-header">
          <div><h2 id={id + '-title'} ref={title} tabIndex={-1}>Hissa Assistant</h2><p>Ask how Hissa works</p></div>
          <button className="chat-close" type="button" onClick={close} aria-label="Close Hissa Assistant">×</button>
        </header>
        <div className="chat-history" ref={list} role="log" aria-label="Conversation" aria-live="polite">
          {!messages.length && <p className="chat-intro">Ask in English or Arabic. Keep passwords and personal account details out of the chat.</p>}
          {[...messages, ...(pending ? [{ speaker: 'You', text: pending }] : [])].map(({ speaker, text }, index) => (
            <div key={index} className={'chat-message' + (speaker === 'You' ? ' chat-message--user' : '')}>
              <span>{speaker}</span><p dir="auto">{text}</p>
            </div>
          ))}
          {busy && <p className="chat-wait" role="status">Hissa Assistant is responding…</p>}
        </div>
        {!messages.length && !pending && <div className="chat-suggestions" aria-label="Suggested questions">
          {[...(SUGGESTIONS[user.role] || []), 'كيف أطلب السحب؟'].map((question) => (
            <button type="button" className="btn btn--secondary btn--sm" key={question} dir="auto" onClick={() => send(question)} disabled={busy}>{question}</button>
          ))}
        </div>}
        {error && <p className="alert alert--error chat-error" role="alert" dir="auto">{error}</p>}
        <form className="chat-form" onSubmit={(event) => { event.preventDefault(); send(draft); }}>
          <label className="sr-only" htmlFor={id + '-message'}>Message Hissa Assistant</label>
          <textarea id={id + '-message'} className="input" rows="2" dir="auto" placeholder="Ask about Hissa…"
            value={draft} onChange={(event) => setDraft(Array.from(event.target.value).slice(0, MAX_LENGTH).join(''))} />
          <button className="btn btn--primary" disabled={busy || !draft.trim()}>Send</button>
        </form>
      </section>}
      <button ref={trigger} className="btn btn--primary chat-launch" type="button" aria-expanded={open} aria-controls={open ? id : undefined}
        onClick={toggle}>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
          <path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H5l1.6-3.2A7.5 7.5 0 1 1 20 11.5Z" />
          <path d="M9 11.5h7M9 14h4" strokeLinecap="round" />
        </svg>
        <span>Hissa Assistant</span>
      </button>
    </div>
  );
}
