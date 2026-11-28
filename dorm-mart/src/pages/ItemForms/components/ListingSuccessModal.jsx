import PageBackButton from "../../../components/PageBackButton";
import { useRef } from "react";
import { useBodyScrollLock } from "../../../hooks/useBodyScrollLock";
import { useModalFocus } from "../../../hooks/useModalFocus";

export default function ListingSuccessModal({
  isEdit,
  location,
  navigate,
  setShowSuccess,
  showSuccess,
}) {
  const panelRef = useRef(null);
  useBodyScrollLock(showSuccess && !isEdit);
  useModalFocus(panelRef, { active: showSuccess && !isEdit, onClose: () => setShowSuccess(false) });

  if (!showSuccess || isEdit) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      ref={panelRef}
      role="dialog"
      aria-modal="true"
      aria-labelledby="success-title"
    >
      <div className="w-full max-w-md max-h-[90dvh] overflow-y-auto bg-white dark:bg-gray-900 rounded-lg shadow-xl border border-gray-200 dark:border-gray-700">
        <div className="px-6 pt-6">
          <h2
            id="success-title"
            className="text-2xl font-bold text-green-700 dark:text-green-400"
          >
            Success
          </h2>
          <p className="mt-2 text-gray-700 dark:text-gray-200">
            Your product posting is now visible to prospective buyers.
          </p>
          <p className="mt-1 text-gray-900 dark:text-gray-100 font-semibold">
            Congrats!
          </p>
        </div>
        <div className="px-6 py-4 flex flex-wrap justify-end gap-3">
          <button
            type="button"
            onClick={() => setShowSuccess(false)}
            className="px-4 py-2 coarse:min-h-[44px] rounded-lg border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800/50"
          >
            Post another product
          </button>
          <PageBackButton
            onClick={() => {
              window.scrollTo(0, 0);
              navigate("/app/seller-dashboard");
            }}
          >
            {location.state?.fromDashboard === true
              ? "Go back to Dashboard"
              : "View Dashboard"}
          </PageBackButton>
        </div>
      </div>
    </div>
  );
}
