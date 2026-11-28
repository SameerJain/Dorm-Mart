import { useCallback, useEffect, useRef, useState } from "react";

// Realistic session-hygiene timings for a student marketplace: a full
// half hour of no interaction before anything happens (long enough that a
// buyer reading a long chat or comparing listings is never interrupted),
// then a 2-minute visible countdown so an active-but-quiet user can stay.
export const IDLE_WARNING_AFTER_MS = 28 * 60 * 1000;
export const IDLE_SIGNOUT_AFTER_MS = 30 * 60 * 1000;

const ACTIVITY_KEY = "dm_last_activity";

const ACTIVITY_EVENTS = [
  "mousedown",
  "mousemove",
  "keydown",
  "touchstart",
  "scroll",
  "click",
];

/**
 * Tracks user inactivity. `showWarning` flips true after
 * IDLE_WARNING_AFTER_MS with `secondsLeft` counting down each second;
 * `onTimeout` fires once at IDLE_SIGNOUT_AFTER_MS. Any user interaction
 * (or `staySignedIn()`) restarts the clock.
 */
export function useIdleTimer({ onTimeout }) {
  const [showWarning, setShowWarning] = useState(false);
  const [secondsLeft, setSecondsLeft] = useState(0);
  const timers = useRef({ warn: null, out: null, tick: null });
  const handler = useRef(onTimeout);
  handler.current = onTimeout;

  const clear = useCallback(() => {
    const t = timers.current;
    if (t.warn) clearTimeout(t.warn);
    if (t.out) clearTimeout(t.out);
    if (t.tick) clearInterval(t.tick);
    t.warn = t.out = t.tick = null;
  }, []);

  const arm = useCallback(() => {
    clear();
    setShowWarning(false);
    const totalSeconds = Math.round(
      (IDLE_SIGNOUT_AFTER_MS - IDLE_WARNING_AFTER_MS) / 1000,
    );
    timers.current.warn = setTimeout(() => {
      setShowWarning(true);
      setSecondsLeft(totalSeconds);
      timers.current.tick = setInterval(() => {
        setSecondsLeft((s) => (s > 0 ? s - 1 : 0));
      }, 1000);
    }, IDLE_WARNING_AFTER_MS);
    timers.current.out = setTimeout(() => {
      clear();
      handler.current?.();
    }, IDLE_SIGNOUT_AFTER_MS);
  }, [clear]);

  const staySignedIn = useCallback(() => {
    arm();
  }, [arm]);

  useEffect(() => {
    arm();
    // Tabs share one session, so activity in any tab keeps them all alive.
    let lastShared = 0;
    const onActivity = () => {
      arm();
      const now = Date.now();
      if (now - lastShared < 5000) return;
      lastShared = now;
      try {
        localStorage.setItem(ACTIVITY_KEY, String(now));
      } catch {}
    };
    const onStorage = (e) => {
      if (e.key === ACTIVITY_KEY) arm();
    };
    ACTIVITY_EVENTS.forEach((name) =>
      window.addEventListener(name, onActivity, { passive: true }),
    );
    window.addEventListener("storage", onStorage);
    return () => {
      clear();
      ACTIVITY_EVENTS.forEach((name) =>
        window.removeEventListener(name, onActivity),
      );
      window.removeEventListener("storage", onStorage);
    };
  }, [arm, clear]);

  return { showWarning, secondsLeft, staySignedIn };
}
