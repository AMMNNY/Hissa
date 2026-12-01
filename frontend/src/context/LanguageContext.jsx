import { createContext, useContext, useState } from 'react';

const LanguageContext = createContext(null);
const STORAGE_KEY = 'hissa_language';

export function LanguageProvider({ children }) {
  const [language, updateLanguage] = useState(() => localStorage.getItem(STORAGE_KEY) === 'ar' ? 'ar' : 'en');

  function setLanguage(value) {
    localStorage.setItem(STORAGE_KEY, value);
    updateLanguage(value);
  }

  return <LanguageContext.Provider value={{ language, direction: language === 'ar' ? 'rtl' : 'ltr', setLanguage }}>
    {children}
  </LanguageContext.Provider>;
}

export function useLanguage() {
  return useContext(LanguageContext);
}
