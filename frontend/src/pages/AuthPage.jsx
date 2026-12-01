import { useState } from 'react';
import { Navigate, useSearchParams } from 'react-router-dom';
import Icon from '../components/Icon';
import LanguageSwitcher from '../components/LanguageSwitcher';
import Logo from '../components/Logo';
import PasswordFields, { passwordRequirements, passwordSizeValid } from '../components/PasswordFields';
import { Feedback, Field } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { homeFor } from '../utils/roles';

const COPY = {
  en: {
    pitch: 'Own a share of real estate.', detail: 'Explore rental and resale properties, buy shares, and track your earnings in one place.',
    note: 'Hissa · Simulated investing', create: 'Create your account', welcome: 'Welcome back',
    choose: 'Choose how you want to use Hissa.', workspace: 'Log in to open your workspace.',
    options: 'Authentication options', login: 'Log in', signup: 'Sign up', type: 'Account type',
    investor: ['Investor', 'Buy property shares'], owner: ['Property owner', 'List your property'],
    name: 'Full name', phone: 'Phone (optional)', email: 'Email', submit: 'Create account', loading: 'Please wait…',
  },
  ar: {
    pitch: 'امتلك حصة من العقارات.', detail: 'استكشف عقارات الإيجار وإعادة البيع، واشترِ حصصًا وتابع أرباحك في مكان واحد.',
    note: 'حصة · استثمار محاكى', create: 'أنشئ حسابك', welcome: 'أهلًا بعودتك',
    choose: 'اختر كيف تريد استخدام حصة.', workspace: 'سجّل الدخول لفتح مساحة عملك.',
    options: 'خيارات تسجيل الدخول', login: 'تسجيل الدخول', signup: 'التسجيل', type: 'نوع الحساب',
    investor: ['مستثمر', 'شراء حصص عقارية'], owner: ['مالك عقار', 'إدراج عقارك'],
    name: 'الاسم الكامل', phone: 'رقم الهاتف (اختياري)', email: 'البريد الإلكتروني', submit: 'إنشاء حساب', loading: 'يرجى الانتظار…',
  },
};

const roles = { investor: 'trend-green-22', owner: 'building-gray-22' };

function arabicError(error) {
  if (!error) return null;
  if (error.status === 401) return { message: 'البريد الإلكتروني أو كلمة المرور غير صحيحة.' };
  if (error.status === 429) return { message: 'عدد المحاولات كبير. انتظر قليلًا ثم حاول مجددًا.' };
  if (error.status === 403) return { message: 'الحساب موقوف.' };
  if (error.errors?.email?.some((item) => item.includes('already been taken'))) return { message: 'البريد الإلكتروني مستخدم بالفعل.' };
  if (error.status === 422) return { message: 'تحقق من البيانات المدخلة ثم حاول مجددًا.' };
  return { message: 'تعذر إكمال الطلب. حاول مجددًا.' };
}

export default function AuthPage() {
  const { language, direction } = useLanguage();
  const copy = COPY[language];
  const { user, login, register, notice } = useAuth();
  const [params, setParams] = useSearchParams();
  const mode = params.get('mode');
  const signup = mode === 'signup' || (mode !== 'login' && !notice);
  const role = params.get('role') === 'owner' ? 'owner' : 'investor';
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const requirements = passwordRequirements(password, confirmation, language);
  const passwordValid = passwordSizeValid(password) && requirements.every(({ met }) => met);
  const action = useAction();

  if (user) {
    const next = params.get('next') || '';
    const destination = user.role === 'investor' && /^\/properties(?:\/[1-9]\d*)?$/.test(next) ? next : homeFor(user.role);
    return <Navigate to={destination} replace />;
  }

  function setMode(value) {
    const next = new URLSearchParams(params);
    next.set('mode', value);
    setParams(next, { replace: true });
  }

  function setRole(value) {
    const next = new URLSearchParams(params);
    if (value === 'owner') next.set('role', value);
    else next.delete('role');
    setParams(next, { replace: true, preventScrollReset: true });
  }

  function submit(event) {
    event.preventDefault();
    if (signup && !passwordValid) return;
    const data = Object.fromEntries(new FormData(event.currentTarget));
    action.run(async () => {
      if (signup) await register({ ...data, role });
      else await login(data.email, data.password);
    });
  }

  const errors = language === 'en' ? action.error?.errors || {} : {};
  const sessionNotice = language === 'ar' && notice
    ? notice.includes('suspended') ? 'الحساب موقوف.' : 'انتهت جلستك. سجّل الدخول من جديد.'
    : notice;

  return (
    <div className="auth" lang={language} dir={direction}>
      <aside className="auth__brand">
        <Logo light />
        <div className="auth__pitch">
          <Icon name="house-green-52" />
          <h1>{copy.pitch}</h1><p>{copy.detail}</p>
        </div>
        <p className="auth__footer">{copy.note}</p>
      </aside>

      <main className="auth__form">
        <form className="auth-card" onSubmit={submit}>
          <div className="auth-language"><div className="auth-mobile-logo"><Logo /></div><LanguageSwitcher /></div>
          <div>
            <h2>{signup ? copy.create : copy.welcome}</h2>
            <p className="auth-card__sub">{signup ? copy.choose : copy.workspace}</p>
          </div>
          <div className="tabs" aria-label={copy.options}>
            <button type="button" aria-pressed={!signup} disabled={action.busy} className={'tab' + (!signup ? ' tab--active' : '')} onClick={() => setMode('login')}>{copy.login}</button>
            <button type="button" aria-pressed={signup} disabled={action.busy} className={'tab' + (signup ? ' tab--active' : '')} onClick={() => setMode('signup')}>{copy.signup}</button>
          </div>

          {signup && <>
            <fieldset className="role-fieldset">
              <legend className="field__label">{copy.type}</legend>
              <div className="roles">
                {Object.entries(roles).map(([value, icon]) => (
                  <button type="button" key={value} aria-pressed={role === value} className={'role' + (role === value ? ' role--active' : '')} onClick={() => setRole(value)}>
                    <Icon name={icon} /><span className="role__title">{copy[value][0]}</span><span className="role__sub">{copy[value][1]}</span>
                  </button>
                ))}
              </div>
            </fieldset>
            <div className="form-row form-row--2">
              <Field label={copy.name} name="name" autoComplete="name" required maxLength={255} error={errors.name?.[0]} />
              <Field label={copy.phone} name="phone" type="tel" dir="ltr" autoComplete="tel" maxLength={255} error={errors.phone?.[0]} />
            </div>
          </>}
          <Field label={copy.email} name="email" type="email" dir="ltr" autoComplete="email" required maxLength={254} error={errors.email?.[0]} />
          <PasswordFields key={mode} signup={signup} password={password} confirmation={confirmation} language={language}
            onPassword={setPassword} onConfirmation={setConfirmation} requirements={requirements} error={errors.password?.[0]} />
          {sessionNotice && <p className="alert alert--error" role="status">{sessionNotice}</p>}
          <Feedback error={language === 'ar' ? arabicError(action.error) : action.error} />
          <button type="submit" className="btn btn--primary btn--block btn--lg" disabled={action.busy || (signup && !passwordValid)}>
            {action.busy ? copy.loading : signup ? copy.submit : copy.login}
          </button>
        </form>
      </main>
    </div>
  );
}
