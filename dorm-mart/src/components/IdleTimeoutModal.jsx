import Dialog from "./Dialog";

function formatCountdown(totalSeconds) {
  const s = Math.max(0, totalSeconds);
  const m = Math.floor(s / 60);
  const rest = s % 60;
  return `${m}:${String(rest).padStart(2, "0")}`;
}

/**
 * Idle sign-out warning. Any dismissal (Stay button, Escape, backdrop)
 * counts as presence and restarts the clock; the parent unmounts this
 * when the user stays, and signs out when the countdown reaches zero.
 */
export default function IdleTimeoutModal({ showWarning, secondsLeft, onStay }) {
  if (!showWarning) return null;
  return (
    <Dialog
      title="Still there?"
      description="You've been inactive for a while. For your security you'll be signed out soon."
      onClose={onStay}
      layerClassName="z-[60]"
    >
      <p
        aria-hidden="true"
        className="mb-4 text-center text-3xl font-bold tabular-nums text-gray-900 dark:text-gray-100"
      >
        {formatCountdown(secondsLeft)}
      </p>
      <p role="status" className="sr-only">
        You will be signed out in 2 minutes unless you stay signed in.
      </p>
      <button
        type="button"
        onClick={onStay}
        className="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-blue-800"
      >
        Stay signed in
      </button>
    </Dialog>
  );
}
