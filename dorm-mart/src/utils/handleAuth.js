import {
  applyThemeToDOM,
  THEME_CACHE_KEY,
  THEME_PENDING_KEY,
} from "./loadTheme.js";
import logger from "./logger";
import { API_BASE } from "./apiConfig";
import { clearCsrfToken, csrfFetch } from "./csrfFetch";

export async function logout() {
  try {
    let userId = null;
    try {
      const meJson = await fetchMe();
      userId = meJson.user_id;
    } catch (e) {
    }

    const response = await csrfFetch(`${API_BASE}/auth/logout.php`, {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
      },
    });

    applyThemeToDOM("light");
    try {
      localStorage.removeItem(THEME_PENDING_KEY);
    } catch (_) {}
    if (userId) {
      const userThemeKey = `userTheme_${userId}`;
      try {
        localStorage.removeItem(userThemeKey);
      } catch (_) {}
    }
    try {
      localStorage.removeItem(THEME_CACHE_KEY);
    } catch (_) {}

    try {
      sessionStorage.removeItem("dm_home_feed_tab");
    } catch (_) {}

    // The session that issued the cached CSRF token is gone.
    clearCsrfToken();
    return response.ok;
  } catch (error) {
    logger.error("Logout error:", error);
    return false;
  }
}

// Sent when a background request finds the session gone; RootLayout rechecks.
export const SESSION_LOST_EVENT = "dm-session-lost";

let inFlightMe = null;

// Concurrent callers share one request. With no live PHP session (e.g. after a
// browser restart) me.php signs the user back in from the remember-me cookie and
// rotates it; a second simultaneous call would still carry the old token, get a
// 401, and bounce a remembered user to the login page.
export function fetchMe(signal) {
  if (!inFlightMe) {
    inFlightMe = (async () => {
      const r = await fetch(`${API_BASE}/auth/me.php`, {
        method: "GET",
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (!r.ok) {
        throw Object.assign(new Error(`not authenticated`), { status: r.status });
      }
      return r.json();
    })().finally(() => {
      inFlightMe = null;
    });
  }
  if (!signal) return inFlightMe;

  // Aborting abandons only this caller's wait; the shared request keeps going.
  return new Promise((resolve, reject) => {
    const onAbort = () =>
      reject(new DOMException("The operation was aborted.", "AbortError"));
    if (signal.aborted) return onAbort();
    signal.addEventListener("abort", onAbort, { once: true });
    inFlightMe.then(resolve, reject).finally(() =>
      signal.removeEventListener("abort", onAbort),
    );
  });
}
