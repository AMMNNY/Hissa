import { useId, useState } from 'react';

const words = {
  en: {
    checks: ['At least 8 characters', 'At least one uppercase letter', 'At least one lowercase letter',
      'At least one number', 'At least one special character', 'Password confirmation matches'],
    password: 'Password', confirm: 'Confirm password', show: 'Show password', hide: 'Hide password',
    strength: 'Password strength', empty: 'Not entered', invalid: 'Too long or invalid', strong: 'Strong', fair: 'Fair', weak: 'Weak',
    met: 'Met: ', unmet: 'Not yet met: ', tooLong: 'Use at most 72 bytes and avoid null characters.',
  },
  ar: {
    checks: ['ثمانية أحرف على الأقل', 'حرف كبير واحد على الأقل', 'حرف صغير واحد على الأقل',
      'رقم واحد على الأقل', 'رمز خاص واحد على الأقل', 'تأكيد كلمة المرور مطابق'],
    password: 'كلمة المرور', confirm: 'تأكيد كلمة المرور', show: 'إظهار كلمة المرور', hide: 'إخفاء كلمة المرور',
    strength: 'قوة كلمة المرور', empty: 'لم تُدخل بعد', invalid: 'طويلة أو غير صالحة', strong: 'قوية', fair: 'متوسطة', weak: 'ضعيفة',
    met: 'مستوفى: ', unmet: 'غير مستوفى بعد: ', tooLong: 'استخدم ٧٢ بايت على الأكثر وتجنّب المحارف الصفرية.',
  },
};

export function passwordRequirements(password, confirmation, language = 'en') {
  const checks = [
    Array.from(password).length >= 8,
    /\p{Lu}/u.test(password),
    /\p{Ll}/u.test(password),
    /\p{Nd}/u.test(password),
    /[\p{P}\p{S}]/u.test(password),
    password !== '' && password === confirmation,
  ];
  return words[language].checks.map((label, index) => ({ label, met: checks[index] }));
}

export function passwordSizeValid(password) {
  return new TextEncoder().encode(password).length <= 72 && !password.includes('\0');
}

export default function PasswordFields({ signup, password, confirmation, onPassword, onConfirmation, requirements, error, language = 'en' }) {
  const id = useId();
  const copy = words[language];
  const [visible, setVisible] = useState(false);
  const passed = requirements.slice(0, 5).filter(({ met }) => met).length;
  const sizeInvalid = signup && !passwordSizeValid(password);
  const strength = !password ? copy.empty : sizeInvalid ? copy.invalid : passed === 5 ? copy.strong : passed >= 3 ? copy.fair : copy.weak;
  const toggleLabel = visible ? copy.hide : copy.show;

  return (
    <div className="password-fields">
      <div className="field">
        <label className="field__label" htmlFor={id}>{copy.password}</label>
        <div className="password-input">
          <input id={id} name="password" className="input" type={visible ? 'text' : 'password'}
            value={password} onChange={(event) => onPassword(event.target.value)} required
            autoComplete={signup ? 'new-password' : 'current-password'}
            aria-describedby={signup ? id + '-requirements' : undefined}
            aria-invalid={error || sizeInvalid ? true : undefined} />
          <button type="button" className="password-visibility" aria-label={toggleLabel} title={toggleLabel}
            onClick={() => setVisible(!visible)} aria-controls={signup ? id + ' ' + id + '-confirm' : id}>
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z" />
              <circle cx="12" cy="12" r="2.5" />
              {visible && <path d="m4 4 16 16" />}
            </svg>
          </button>
        </div>
        {error && <span className="field__error">{error}</span>}
      </div>
      {signup && <>
        <div className="field">
          <label className="field__label" htmlFor={id + '-confirm'}>{copy.confirm}</label>
          <input id={id + '-confirm'} name="password_confirmation" className="input" type={visible ? 'text' : 'password'}
            value={confirmation} onChange={(event) => onConfirmation(event.target.value)} autoComplete="new-password"
            aria-invalid={confirmation && !requirements[5].met ? true : undefined} aria-describedby={id + '-requirements'} required />
        </div>
        <div className="password-checks" id={id + '-requirements'}>
          <div className="password-strength">
            <span>{copy.strength}: <strong>{strength}</strong></span>
            <meter min="0" max="5" low="2" high="4" optimum="5" value={sizeInvalid ? 0 : passed} aria-label={copy.strength} />
          </div>
          <ul>
            {requirements.map(({ label, met }) => <li key={label} className={met ? 'password-met' : undefined}>
              <span className="password-check-icon" aria-hidden="true">{met ? '✓' : '○'}</span>
              <span className="sr-only">{met ? copy.met : copy.unmet}</span>{label}
            </li>)}
          </ul>
          {sizeInvalid && <p className="field__error">{copy.tooLong}</p>}
        </div>
      </>}
    </div>
  );
}
