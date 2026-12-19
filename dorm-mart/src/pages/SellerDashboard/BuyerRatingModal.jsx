import { useState, useEffect, useCallback, useRef } from "react";
import StarRating from "../Reviews/StarRating";
import EditableStarRating from "../Reviews/EditableStarRating";
import { useBodyScrollLock } from "../../hooks/useBodyScrollLock";
import { useModalFocus } from "../../hooks/useModalFocus";
import { API_BASE } from "../../utils/apiConfig";
import { apiGetJson, csrfPostJson } from "../../utils/apiClient";
import { formatDate } from "../../utils/formatters";
import logger from "../../utils/logger";
import { readRatingValue } from "./utils/sellerDashboardUtils";
import { ConfirmDialog } from "../../components/Dialog";
import ReviewTextArea from "../../components/forms/ReviewTextArea";
import { CloseIcon } from "../../components/Icons";

/**
 * BuyerRatingModal Component
 *
 * Modal for sellers to rate buyers (star rating only)
 *
 * @param {boolean} isOpen - Controls modal visibility
 * @param {function} onClose - Callback when modal is closed
 * @param {number} productId - ID of the product
 * @param {string} productTitle - Title of the product (for display)
 * @param {number} buyerId - ID of the buyer being rated
 * @param {function} onRatingSubmitted - Callback after successful rating submission
 */
function BuyerRatingModal({
  isOpen,
  onClose,
  productId,
  productTitle = "Product",
  buyerId,
  onRatingSubmitted = null,
}) {
  const [rating, setRating] = useState(0);
  const [reviewText, setReviewText] = useState("");
  const [charCount, setCharCount] = useState(0);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState(null);
  const [existingRating, setExistingRating] = useState(null);
  const [showConfirmModal, setShowConfirmModal] = useState(false);
  const panelRef = useRef(null);
  // The confirmation dialog traps focus itself while it is open.
  useModalFocus(panelRef, { active: isOpen && !showConfirmModal, onClose });
  const [confirmMessage, setConfirmMessage] = useState("");
  const [confirmCallback, setConfirmCallback] = useState(null);
  const [pendingSubmit, setPendingSubmit] = useState(false);

  const maxChars = 250;

  const resetConfirmation = () => {
    setShowConfirmModal(false);
    setConfirmMessage("");
    setConfirmCallback(null);
    setPendingSubmit(false);
  };

  const fetchExistingRating = useCallback(async () => {
    try {
      const result = await apiGetJson(
        `${API_BASE}/reviews/get_buyer_rating.php?product_id=${productId}`,
      );

      if (result?.success && result.has_rating) {
        const existing = result.rating || null;
        const existingReviewText = existing?.review_text || "";
        setExistingRating(existing);
        setRating(readRatingValue(existing) || 0);
        setReviewText(existingReviewText);
        setCharCount(existingReviewText.length);
      } else {
        setExistingRating(null);
        setRating(0);
        setReviewText("");
        setCharCount(0);
      }
    } catch (error) {
      logger.error("Error fetching buyer rating:", error);
      setExistingRating(null);
      setRating(0);
      setReviewText("");
      setCharCount(0);
    }
  }, [productId]);

  useEffect(() => {
    if (isOpen && productId && buyerId) {
      fetchExistingRating();
    } else if (!isOpen) {
      setExistingRating(null);
      setRating(0);
      setReviewText("");
      setCharCount(0);
      setError(null);
      setShowConfirmModal(false);
      setConfirmMessage("");
      setConfirmCallback(null);
      setPendingSubmit(false);
    }
  }, [isOpen, productId, buyerId, fetchExistingRating]);

  useEffect(() => {
    if (isOpen && !existingRating) {
      setRating(0);
      setReviewText("");
      setCharCount(0);
      setError(null);
    }
  }, [isOpen, existingRating]);

  const handleReviewTextChange = (e) => {
    const text = e.target.value;
    if (text.length <= maxChars) {
      setReviewText(text);
      setCharCount(text.length);
    }
  };

  useBodyScrollLock(isOpen);

  const handleSubmit = async (e) => {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }

    if (rating <= 0) {
      setError("Please select a rating");
      return;
    }

    if (isSubmitting || pendingSubmit) return;

    setPendingSubmit(true);

    const message =
      "Are you sure you want to submit this rating? Changes cannot be made.";
    setConfirmMessage(message);

    const callback = async () => {
      setShowConfirmModal(false);
      setConfirmMessage("");
      await proceedWithSubmit();
      setConfirmCallback(null);
      setPendingSubmit(false);
    };
    setConfirmCallback(() => callback);

    setShowConfirmModal(true);
    return;
  };

  const proceedWithSubmit = async () => {
    setIsSubmitting(true);
    setError(null);

    try {
      const result = await csrfPostJson(
        `${API_BASE}/reviews/submit_buyer_rating.php`,
        {
          product_id: productId,
          buyer_user_id: buyerId,
          rating: rating,
          review_text: reviewText.trim(),
        },
      );

      if (!result?.success) {
        throw new Error(result?.error || "Failed to submit rating");
      }

      if (onRatingSubmitted) {
        onRatingSubmitted(result);
      }
      onClose();
    } catch (err) {
      logger.error("Error submitting buyer rating:", err);
      setError(err.message || "Failed to submit rating. Please try again.");
    } finally {
      setIsSubmitting(false);
    }
  };

  const isFormValid = rating > 0;

  if (!isOpen) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4"
      role="presentation"
      onClick={(e) => {
        if (!showConfirmModal && e.target === e.currentTarget) {
          onClose();
        }
      }}
    >
      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby="buyer-rating-modal-title"
        tabIndex={-1}
        className="flex max-h-[90dvh] w-full max-w-md flex-col overflow-hidden rounded-lg bg-white shadow-xl outline-none dark:bg-gray-800"
      >
        <div className="flex-shrink-0 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-4 flex items-center justify-between">
          <h2 id="buyer-rating-modal-title" className="text-xl font-semibold text-gray-900 dark:text-gray-100">
            {existingRating ? "Buyer Rating" : "Rate Buyer"}
          </h2>
          <button
            onClick={onClose}
            className="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
            aria-label="Close"
          >
            <CloseIcon className="w-8 h-8" />
          </button>
        </div>

        <div className="min-h-0 flex-1 overflow-y-auto px-6 py-6">
          <div className="mb-4 min-w-0">
            <p className="flex min-w-0 items-baseline gap-1 text-sm text-gray-600 dark:text-gray-400">
              <span className="flex-none">Product:</span>
              <span
                className="min-w-0 flex-1 truncate font-medium text-gray-900 dark:text-gray-100"
                title={productTitle}
              >
                {productTitle}
              </span>
            </p>
          </div>

          {existingRating ? (
            <div>
              <div className="mb-6">
                <p className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">
                  Your Rating
                </p>
                <div className="flex items-center gap-4">
                  <StarRating rating={rating} readOnly={true} size={40} />
                  <span className="text-2xl font-semibold text-gray-900 dark:text-gray-100">
                    {rating.toFixed(1)} / 5.0
                  </span>
                </div>
              </div>
              {existingRating.review_text && (
                <div className="mb-6 min-w-0">
                  <p className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                    Review
                  </p>
                  <div
                    className="rounded-lg p-4 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 min-w-0 overflow-hidden"
                  >
                    <p
                      className="text-sm text-gray-800 dark:text-gray-200 whitespace-pre-wrap break-words"
                    >
                      {existingRating.review_text}
                    </p>
                  </div>
                </div>
              )}
              {existingRating.created_at && (
                <p className="text-xs text-gray-500 dark:text-gray-400 mb-4">
                  Rated on {formatDate(existingRating.created_at)}
                </p>
              )}
              <div className="flex justify-end">
                <button
                  onClick={onClose}
                  className="px-6 py-2 bg-blue-600 hover:bg-blue-700 dark:bg-blue-800 dark:hover:bg-blue-900 text-white rounded-lg font-medium"
                >
                  Close
                </button>
              </div>
            </div>
          ) : (
            <form onSubmit={handleSubmit}>
              <EditableStarRating
                label="Rate this Buyer"
                rating={rating}
                onChange={setRating}
              />

              <div className="mb-6">
                <ReviewTextArea
                  id="buyer-review-text"
                  label="Review"
                  optional
                  value={reviewText}
                  onChange={handleReviewTextChange}
                  placeholder="Share your experience with this buyer..."
                  maxChars={maxChars}
                  charCount={charCount}
                />
              </div>

              {error && (
                <div className="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                  <p className="text-sm text-red-600 dark:text-red-400">
                    {error}
                  </p>
                </div>
              )}

              <div className="flex gap-3 justify-end">
                <button
                  type="button"
                  onClick={onClose}
                  className="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 font-medium"
                  disabled={isSubmitting}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={!isFormValid || isSubmitting}
                  className="px-6 py-2 bg-blue-600 hover:bg-blue-700 dark:bg-blue-800 dark:hover:bg-blue-900 text-white rounded-lg font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  {isSubmitting ? "Submitting..." : "Submit Rating"}
                </button>
              </div>
            </form>
          )}
        </div>
      </div>

      {showConfirmModal && (
        <ConfirmDialog
          title="Ready to Submit?"
          description={<p className="break-words">{confirmMessage}</p>}
          tone="primary"
          onConfirm={async () => {
            if (!confirmCallback) return resetConfirmation();
            try {
              await confirmCallback();
            } catch (_) {
              resetConfirmation();
            }
          }}
          onCancel={resetConfirmation}
          layerClassName="z-[70]"
        />
      )}
    </div>
  );
}

export default BuyerRatingModal;
