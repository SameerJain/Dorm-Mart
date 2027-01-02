import { Navigate, Outlet, useNavigate, useLocation } from "react-router-dom";
import { useEffect, useState, useContext, createContext } from "react";
import MainNav from "../components/MainNav/MainNav";
import RouteAnnouncer, { MAIN_CONTENT_ID, SkipToContent } from "../components/RouteAnnouncer";
import { fetchMe, SESSION_LOST_EVENT } from "../utils/handleAuth.js";
import { loadUserTheme } from "../utils/loadTheme.js";
import { ChatContext } from "../context/ChatContext.jsx";
import FAQModal from "./FAQ/FAQModal.jsx";
import IdleTimeoutWatcher from "../components/IdleTimeoutWatcher.jsx";
import { getTabForPath } from "./FAQ/faqUtils.js";
import { AuthContext } from "../context/AuthContext.jsx";

export const RootLayoutContext = createContext(false);

function RootLayout() {
  const navigate = useNavigate();
  const location = useLocation();
  const [isAuthenticated, setIsAuthenticated] = useState(false);
  const [currentUser, setCurrentUser] = useState(null);
  const [isChecking, setIsChecking] = useState(true);
  const isChatPage = location.pathname.startsWith("/app/chat");
  const chatContext = useContext(ChatContext);
  const isViewingConversation = chatContext?.activeConvId != null;

  const [isFAQModalOpen, setIsFAQModalOpen] = useState(false);
  const [faqActiveView, setFaqActiveView] = useState("home");
  const [faqPath, setFaqPath] = useState(null);

  const handleFAQClick = () => {
    if (location.pathname !== faqPath) {
      setFaqActiveView(getTabForPath(location.pathname));
      setFaqPath(location.pathname);
    }
    setIsFAQModalOpen(true);
  };

  const handleCloseFAQ = () => {
    setIsFAQModalOpen(false);
  };

  useEffect(() => {
    const controller = new AbortController();

    const checkAuth = async () => {
      try {
        const user = await fetchMe(controller.signal);
        setCurrentUser(user);
        setIsAuthenticated(true);
        setIsChecking(false);
        loadUserTheme(user?.user_id);
      } catch (error) {
        if (error.name === "AbortError") {
          return;
        }
        setIsChecking(false);
      }
    };

    checkAuth();

    return () => {
      controller.abort();
    };
  }, []);

  // A password change or ban elsewhere ends this session while the app is open.
  // Only a real 401 signs out, so a dropped connection leaves the page alone.
  useEffect(() => {
    if (!isAuthenticated) return undefined;
    const controller = new AbortController();
    const recheck = () =>
      fetchMe(controller.signal).catch((error) => {
        if (error.status === 401) navigate("/login", { replace: true });
      });

    recheck();
    window.addEventListener(SESSION_LOST_EVENT, recheck);
    return () => {
      controller.abort();
      window.removeEventListener(SESSION_LOST_EVENT, recheck);
    };
  }, [isAuthenticated, location.pathname, navigate]);

  useEffect(() => {
    window.scrollTo(0, 0);
  }, [location.pathname]);

  if (isChecking) {
    return (
      <div role="status" className="flex items-center justify-center min-h-screen">
        <div className="text-center">
          <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
          <p className="text-gray-600 dark:text-gray-400">Loading...</p>
        </div>
      </div>
    );
  }

  // Remember the page, so a link from an email opens it after login.
  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />;
  }

  return (
    <RootLayoutContext.Provider value={true}>
      <AuthContext.Provider value={currentUser}>
        <SkipToContent />
        <RouteAnnouncer />
        {/* Show navbar on mobile for chat list, hide for individual conversations. */}
        <div
          className={isChatPage && isViewingConversation ? "hidden md:block" : ""}
        >
          <MainNav />
        </div>
        {/* Keep content clear of the notch / camera cutout in landscape. */}
        <main
          id={MAIN_CONTENT_ID}
          tabIndex={-1}
          className="pl-[env(safe-area-inset-left,0px)] pr-[env(safe-area-inset-right,0px)] outline-hidden"
        >
          <Outlet />
        </main>

      {/* FAQ button + modal on md and larger, hidden on the FAQ page itself.
          Phones in landscape reach FAQ from the menu instead, since a floating
          button covers too much of a ~400px-tall screen. In an open chat it
          sits higher so it doesn't cover Send. */}
        {location.pathname !== "/app/faq" && (
          <div className="hidden md:block short:!hidden">
          <button
            type="button"
            onClick={handleFAQClick}
            className={`
              fixed z-50
              ${isChatPage && isViewingConversation ? "bottom-28" : "bottom-[max(1.75rem,env(safe-area-inset-bottom))]"}
              right-[max(1.75rem,env(safe-area-inset-right))]
              h-12 w-12 flex items-center justify-center
              rounded-full shadow-lg
              bg-blue-600 text-white
              hover:bg-blue-700
              dark:bg-blue-500 dark:hover:bg-blue-900
              focus:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-blue-500
              qna-bounce-z
              transition-transform
            `}
            aria-label="FAQ"
          >
            <span
              className="text-3xl font-semibold leading-none select-none"
              aria-hidden
            >
              ?
            </span>
          </button>

          <FAQModal
            isOpen={isFAQModalOpen}
            onClose={handleCloseFAQ}
            activeView={faqActiveView}
            onTabChange={setFaqActiveView}
          />
          </div>
        )}
        {/* Idle sign-out: warns after 28 quiet minutes, signs out at 30. */}
        <IdleTimeoutWatcher />
      </AuthContext.Provider>
    </RootLayoutContext.Provider>
  );
}

export default RootLayout;
