import { useEffect, useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useLanguage } from '../context/LanguageContext';
import './BackToTop.css';

export default function BackToTop() {
  const { language, direction } = useLanguage();
  const { pathname } = useLocation();
  const target = useRef(null);
  const [visible, setVisible] = useState(false);
  const label = language === 'ar' ? 'العودة إلى أعلى الصفحة' : 'Back to top';

  useEffect(() => {
    function update(event) {
      const source = event?.target;
      if (!source || source === document || source === window) {
        target.current = window;
      } else if (source instanceof HTMLElement && source.matches('.app, #main-content, [data-page-scroll]')) {
        target.current = source;
      } else {
        return;
      }

      const offset = window.scrollY || document.scrollingElement?.scrollTop || 0;
      setVisible((target.current === window ? offset : target.current.scrollTop) > 300);
    }

    // Capture scroll events from page containers as well as from the document.
    window.addEventListener('scroll', update, { passive: true, capture: true });
    update();
    return () => window.removeEventListener('scroll', update, true);
  }, [pathname]);

  function scrollToTop() {
    const scroller = target.current?.isConnected === false ? window : target.current || window;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    scroller.scrollTo({ top: 0, behavior: reducedMotion ? 'instant' : 'smooth' });
  }

  return <div className="back-to-top-dock" lang={language} dir={direction}>
    <button type="button" className="back-to-top" aria-label={label} aria-hidden={!visible}
      disabled={!visible} data-visible={visible} onClick={scrollToTop}>
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"
        strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M12 19V5m-6 6 6-6 6 6" />
      </svg>
    </button>
  </div>;
}
