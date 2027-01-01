import { useEffect, useRef } from "react";

const FOCUSABLE =
  'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

// Open panels, oldest first. Only the last one answers Escape and Tab, so
// closing a photo viewer or confirm box leaves the modal under it open.
const openPanels = [];

/**
 * Keyboard and screen reader behavior for a modal panel: focus moves in when
 * it opens, Tab stays inside it, Escape calls `onClose`, and focus returns to
 * the opener when it closes.
 *
 * Leave `onClose` out for a modal that already handles Escape itself.
 * `dismissible={false}` (e.g. while a request is in flight) ignores Escape.
 */
export function useModalFocus(panelRef, { active = true, onClose, dismissible = true, initialFocusRef } = {}) {
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;
  const dismissibleRef = useRef(dismissible);
  dismissibleRef.current = dismissible;

  useEffect(() => {
    if (!active) return undefined;
    const previouslyFocused = document.activeElement;
    const panel = panelRef.current;
    const first = initialFocusRef?.current || panel?.querySelector(FOCUSABLE) || panel;
    first?.focus?.();
    openPanels.push(panelRef);

    function onKeyDown(event) {
      if (openPanels[openPanels.length - 1] !== panelRef) return;
      if (event.key === "Escape" && onCloseRef.current && dismissibleRef.current) {
        event.stopPropagation();
        onCloseRef.current();
        return;
      }
      if (event.key !== "Tab" || !panel) return;
      const focusable = Array.from(panel.querySelectorAll(FOCUSABLE));
      if (focusable.length === 0) {
        event.preventDefault();
        return;
      }
      const firstEl = focusable[0];
      const lastEl = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === firstEl) {
        event.preventDefault();
        lastEl.focus();
      } else if (!event.shiftKey && document.activeElement === lastEl) {
        event.preventDefault();
        firstEl.focus();
      }
    }

    // Tab order can still slip past the edges (e.g. an unchecked radio group is
    // entered at its last radio), so pull focus back if it lands outside every
    // open modal. Stacked modals are left alone.
    function onFocusIn(event) {
      if (panel && !panel.contains(event.target) && !event.target.closest?.('[aria-modal="true"]')) {
        (panel.querySelector(FOCUSABLE) || panel).focus();
      }
    }

    document.addEventListener("keydown", onKeyDown, true);
    document.addEventListener("focusin", onFocusIn);
    return () => {
      openPanels.splice(openPanels.indexOf(panelRef), 1);
      document.removeEventListener("keydown", onKeyDown, true);
      document.removeEventListener("focusin", onFocusIn);
      if (previouslyFocused && typeof previouslyFocused.focus === "function") {
        previouslyFocused.focus();
      }
    };
    // Focus handling runs once per open; later prop changes use the refs.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [active]);
}
