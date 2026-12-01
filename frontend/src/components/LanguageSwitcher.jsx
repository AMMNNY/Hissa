import { useLanguage } from '../context/LanguageContext';

export default function LanguageSwitcher() {
  const { language, setLanguage } = useLanguage();

  return (
    <div className="language-switch" role="group" aria-label={language === 'ar' ? 'لغة العرض' : 'Display language'} dir="ltr">
      <button type="button" lang="en" aria-label="English" aria-pressed={language === 'en'} onClick={() => setLanguage('en')}>EN</button>
      <button type="button" lang="ar" aria-label="العربية" aria-pressed={language === 'ar'} onClick={() => setLanguage('ar')}>العربية</button>
    </div>
  );
}
