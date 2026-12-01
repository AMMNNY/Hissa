import { useEffect, useRef } from 'react';
import { Navigate, Outlet, Route, Routes, useLocation } from 'react-router-dom';
import BackToTop from './components/BackToTop';
import Chatbot from './components/Chatbot';
import Footer from './components/Footer';
import Navbar from './components/Navbar';
import PageState from './components/PageState';
import { useAuth } from './context/AuthContext';
import { useLanguage } from './context/LanguageContext';
import { NotificationsPage, ProfilePage } from './pages/AccountPages';
import AdminPage, { AdminFinancePage, AdminPropertiesPage, AdminUsersPage, AdminVerificationPage } from './pages/AdminPage';
import AuthPage from './pages/AuthPage';
import BrowsePage from './pages/BrowsePage';
import LandingPage from './pages/LandingPage';
import OwnerPropertiesPage from './pages/OwnerPropertiesPage';
import OwnerPropertyPage from './pages/OwnerPropertyPage';
import PortfolioPage, { PortfolioDetailsPage } from './pages/PortfolioPage';
import PropertyDetailsPage from './pages/PropertyDetailsPage';
import PropertyFormPage from './pages/PropertyFormPage';
import ShareMarketplacePage, { ShareListingPage } from './pages/ShareMarketplacePage';
import WalletPage from './pages/WalletPage';
import { homeFor } from './utils/roles';

function SiteLayout({ children }) {
  const { hash, key, pathname, state } = useLocation();
  const previousPath = useRef(pathname);

  useEffect(() => {
    const changedPage = previousPath.current !== pathname;
    previousPath.current = pathname;
    if (pathname === '/' && hash) {
      const section = document.getElementById(hash.slice(1));
      if (section instanceof HTMLDetailsElement) section.open = true;
      section?.scrollIntoView();
    } else if (changedPage || state?.scrollToTop) {
      window.scrollTo({ top: 0 });
    }
  }, [hash, key, pathname, state]);

  return <div className="site-layout">{children}<BackToTop /><Footer /></div>;
}

function AppShell() {
  const { user } = useAuth();
  const { language, direction } = useLanguage();
  const chatDock = useRef(null);

  useEffect(() => {
    const dock = chatDock.current;
    if (!dock) return;

    const app = dock.parentElement;
    let footerStart;
    let viewportHeight;
    let lastSpace;

    // Use the cached footer position to avoid measuring layout on each scroll.
    function fitChat() {
      const available = Math.max(0, Math.min(viewportHeight, footerStart - window.scrollY));
      if (available === lastSpace) return;
      lastSpace = available;
      dock.style.setProperty('--chat-space', available + 'px');
    }

    function measureChatSpace() {
      footerStart = app.getBoundingClientRect().bottom + window.scrollY;
      viewportHeight = window.innerHeight;
      fitChat();
    }

    const observer = new ResizeObserver(measureChatSpace);
    observer.observe(app);
    window.addEventListener('scroll', fitChat, { passive: true });
    window.addEventListener('resize', measureChatSpace);
    measureChatSpace();
    return () => {
      observer.disconnect();
      window.removeEventListener('scroll', fitChat);
      window.removeEventListener('resize', measureChatSpace);
    };
  }, [user]);

  if (!user) return <Navigate to="/auth" replace />;

  return (
    <div className="app" dir={direction}>
      <a className="skip-link" href="#main-content">{language === 'ar' ? 'انتقل إلى المحتوى' : 'Skip to content'}</a>
      <Navbar />
      <Outlet />
      <div className="app-chat-dock" ref={chatDock}>
        <Chatbot key={user.id} user={user} />
      </div>
    </div>
  );
}

function RequireRole({ roles }) {
  const { user } = useAuth();
  return roles.includes(user.role) ? <Outlet /> : <Navigate to={homeFor(user.role)} replace />;
}

function Home() {
  const { user } = useAuth();
  return <Navigate to={user ? homeFor(user.role) : '/auth'} replace />;
}

function AppRoutes() {
  const { ready, sessionError, restore, forgetSession } = useAuth();
  const { pathname } = useLocation();
  if (pathname !== '/' && (!ready || sessionError)) return (
    <main className="content">
      <PageState loading={!ready} error={sessionError} retry={restore} />
      {sessionError && <button type="button" className="link-btn" onClick={forgetSession}>Return to log in</button>}
    </main>
  );

  return (
    <Routes>
      <Route path="/auth" element={<AuthPage />} />
      <Route path="/" element={<LandingPage />} />
      <Route element={<AppShell />}>
        <Route path="/notifications" element={<NotificationsPage />} />
        <Route path="/profile" element={<ProfilePage />} />
        <Route element={<RequireRole roles={['owner', 'investor']} />}>
          <Route path="/wallet" element={<WalletPage />} />
        </Route>
        <Route element={<RequireRole roles={['investor']} />}>
          <Route path="/properties" element={<BrowsePage />} />
          <Route path="/properties/:id" element={<PropertyDetailsPage key="marketplace" />} />
          <Route path="/portfolio" element={<PortfolioPage />} />
          <Route path="/portfolio/:id" element={<PortfolioDetailsPage />} />
          <Route path="/share-market" element={<ShareMarketplacePage />} />
          <Route path="/share-market/:id" element={<ShareListingPage />} />
        </Route>
        <Route element={<RequireRole roles={['owner']} />}>
          <Route path="/owner/properties" element={<OwnerPropertiesPage />} />
          <Route path="/owner/properties/new" element={<PropertyFormPage />} />
          <Route path="/owner/properties/:id" element={<OwnerPropertyPage />} />
          <Route path="/owner/properties/:id/edit" element={<PropertyFormPage />} />
        </Route>
        <Route element={<RequireRole roles={['admin']} />}>
          <Route path="/admin" element={<AdminPage />} />
          <Route path="/admin/verifications" element={<AdminVerificationPage />} />
          <Route path="/admin/properties" element={<AdminPropertiesPage />} />
          <Route path="/admin/finance" element={<AdminFinancePage />} />
          <Route path="/admin/users" element={<AdminUsersPage />} />
        </Route>
      </Route>
      <Route path="*" element={<Home />} />
    </Routes>
  );
}

export default function App() {
  return <SiteLayout><AppRoutes /></SiteLayout>;
}
