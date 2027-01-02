import fmtTime, { parseChatMetadata } from "../utils/chatPageUtils";
import MessageCard from "./MessageCard";
import ScheduleMessageCard from "./ScheduleMessageCard";
import NextStepsMessageCard from "./NextStepsMessageCard";
import ConfirmMessageCard from "./ConfirmMessageCard";
import ReviewPromptMessageCard from "./ReviewPromptMessageCard";
import BuyerRatingPromptMessageCard from "./BuyerRatingPromptMessageCard";
import MessageActions from "./MessageActions";
import TypingIndicatorMessage from "./TypingIndicatorMessage";
import PaymentSystemMessageCard from "./PaymentSystemMessageCard";
import { API_BASE } from "../../../utils/apiConfig";
import { isVideoMediaUrl } from "../../../utils/imageFallback";
import { useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { useBodyScrollLock } from "../../../hooks/useBodyScrollLock";
import { useModalFocus } from "../../../hooks/useModalFocus";
import { withFirstFrame } from "../../../utils/videoSrc";
import { CHAT_MAX_LENGTH, chatCharCount } from "../utils/chatConstants";
import { formatDateTime } from "../../../utils/formatters";
import useMessageActionState from "../hooks/useMessageActionState";
import { WarningIcon } from "../../../components/Icons";

function DeletedMessage({ mine }) {
  return (
    <div
      className={
        "flex max-w-[80%] items-center gap-1.5 rounded-2xl border border-dashed px-4 py-2 text-sm italic " +
        (mine
          ? "border-indigo-300 text-indigo-500 dark:border-indigo-700 dark:text-indigo-300"
          : "border-gray-300 text-gray-500 dark:border-gray-600 dark:text-gray-400")
      }
    >
      <svg className="h-3.5 w-3.5 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M4 7h16M10 11v6m4-6v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4h6v3" />
      </svg>
      {mine ? "You deleted this message" : "This message was deleted"}
    </div>
  );
}

function MessageStatus({ status, isError, align }) {
  return (
    <p
      aria-live="polite"
      className={
        "min-h-0 text-[10px] " +
        (status ? "mt-1 " : "") +
        (align === "end" ? "text-right " : "") +
        (isError ? "text-red-600 dark:text-red-400" : "text-gray-500 dark:text-gray-400")
      }
    >
      {status}
    </p>
  );
}

function triggerDownload(url) {
  const link = document.createElement("a");
  link.href = url;
  link.rel = "noopener";
  document.body.appendChild(link);
  link.click();
  link.remove();
}

const charCount = chatCharCount;
const MAX_MESSAGE_CHARS = CHAT_MAX_LENGTH;

function TextMessage({ message, canEdit, onEdit, canDelete, onDelete }) {
  // The sender edits what they actually typed; message.content may have
  // profanity replaced with asterisks, and saving that would store the stars.
  const editableText = message.rawContent ?? message.content;
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(editableText);
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);
  const mine = message.sender === "me";
  const { reportAction, deleteAction, status, statusIsError, modal } = useMessageActionState(
    message.message_id,
    canDelete ? onDelete : null,
  );

  async function save() {
    const content = draft.trim();
    if (!content || charCount(content) > MAX_MESSAGE_CHARS || content === editableText) {
      if (content === editableText) setEditing(false);
      else setError(!content ? "Message cannot be empty." : "Message cannot exceed 500 characters.");
      return;
    }
    setSaving(true);
    setError("");
    try {
      await onEdit(message.message_id, content);
      setEditing(false);
    } catch (err) {
      setError(err.message || "Unable to edit message.");
    } finally {
      setSaving(false);
    }
  }

  const actions = editing
    ? []
    : [
        canEdit && {
          key: "edit",
          label: "Edit message",
          icon: "edit",
          quick: true,
          onSelect: () => { setDraft(editableText); setEditing(true); },
        },
        mine ? deleteAction : reportAction,
      ];

  return (
    <MessageActions actions={actions} align={mine ? "end" : "start"} preview={message.content}>
      <div className={"rounded-2xl px-4 py-2 text-sm shadow-sm " + (mine ? "bg-indigo-600 text-white" : "bg-gray-100 text-gray-900 dark:bg-gray-700 dark:text-gray-100")}>
        {editing ? (
          <div className="w-72 max-w-full animate-[fade-in_0.12s_ease-out] space-y-2">
            <div className="rounded-xl border border-white/40 bg-white/95 p-2.5 shadow-inner focus-within:border-white focus-within:ring-2 focus-within:ring-white/50">
              <textarea
                autoFocus
                value={draft}
                aria-label="Edit message"
                onFocus={(e) => e.target.select()}
                onChange={(e) => setDraft(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Escape") { setDraft(editableText); setEditing(false); setError(""); }
                  else if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); save(); }
                }}
                className="min-h-16 w-full resize-none rounded-md border-0 bg-transparent p-0 text-sm text-gray-900 outline-hidden placeholder:text-gray-400"
                placeholder="Edit your message..."
              />
              <div className="mt-1 flex items-center justify-between text-[10px] text-gray-400">
                <span>Enter to save · Esc to cancel</span>
                <span className={charCount(draft) > MAX_MESSAGE_CHARS ? "font-semibold text-red-500" : ""}>{charCount(draft)}/{MAX_MESSAGE_CHARS}</span>
              </div>
            </div>
            {error && (
              <p className="rounded-md bg-red-500/20 px-2 py-1 text-xs text-red-50" role="alert">
                {error}
              </p>
            )}
            <div className="flex justify-end gap-2">
              <button
                type="button"
                disabled={saving}
                onClick={() => { setDraft(editableText); setEditing(false); setError(""); }}
                className="rounded-lg px-3 py-1.5 text-xs font-medium text-indigo-100 transition-colors hover:bg-white/15 disabled:opacity-50"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={saving || !draft.trim() || draft.trim() === editableText}
                onClick={save}
                className="flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 shadow-xs transition-colors hover:bg-indigo-50 disabled:opacity-50 disabled:hover:bg-white"
              >
                {saving && (
                  <svg className="h-3 w-3 animate-spin text-indigo-700" viewBox="0 0 24 24" fill="none">
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Z" />
                  </svg>
                )}
                {saving ? "Saving..." : "Save"}
              </button>
            </div>
          </div>
        ) : (
          <>
            <p className="whitespace-pre-wrap wrap-break-word">{message.content}</p>
            <div className={"mt-1 text-[10px] " + (mine ? "text-indigo-100" : "text-gray-500 dark:text-gray-400")}>
              {fmtTime(message.ts)}
              {message.editedAt ? (
                <span title={`Edited ${formatDateTime(message.editedAt)}`}> · Edited</span>
              ) : null}
            </div>
          </>
        )}
      </div>
      <MessageStatus status={status} isError={statusIsError} align={mine ? "end" : "start"} />
      {modal}
    </MessageActions>
  );
}

// Full-screen photo view sized to the screen, so phones don't need pinch-zoom.
function ImageViewer({ src, onClose }) {
  const panelRef = useRef(null);
  useBodyScrollLock(true);
  useModalFocus(panelRef, { onClose });

  return createPortal(
    <div
      className="fixed inset-0 z-80 flex items-center justify-center bg-black/90 p-2"
      role="presentation"
      onClick={(e) => e.target === e.currentTarget && onClose()}
    >
      <div ref={panelRef} role="dialog" aria-modal="true" aria-label="Chat photo" className="contents">
        <img src={src} alt="Chat attachment, full size" className="max-h-dvh max-w-full object-contain" />
        <button
          type="button"
          onClick={onClose}
          aria-label="Close"
          className="absolute right-3 top-3 rounded-full bg-black/60 p-2 text-white focus:outline-hidden focus:ring-2 focus:ring-white"
        >
          <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
            <path d="M18 6L6 18M6 6l12 12" />
          </svg>
        </button>
      </div>
    </div>,
    document.body,
  );
}

function MediaMessage({ message, canDelete, onDelete }) {
  const mine = message.sender === "me";
  const { reportAction, deleteAction, status, statusIsError, modal } = useMessageActionState(
    message.message_id,
    canDelete ? onDelete : null,
  );
  const mediaSrc = `${API_BASE}/chat/serve_chat_image.php?message_id=${message.message_id}`;
  const dlSrc = `${mediaSrc}&download=1`;
  const isVideo = isVideoMediaUrl(message.image_url);
  const [viewing, setViewing] = useState(false);

  const actions = [
    { key: "download", label: isVideo ? "Download video" : "Download image", icon: "download", quick: true, onSelect: () => triggerDownload(dlSrc) },
    mine ? deleteAction : reportAction,
  ];

  return (
    <MessageActions actions={actions} align={mine ? "end" : "start"} preview={message.content || (isVideo ? "Video" : "Photo")}>
      <div
        className={
          "rounded-2xl px-3 py-2 text-sm shadow-sm " +
          (mine ? "bg-indigo-600 text-white" : "bg-gray-100 text-gray-900 dark:bg-gray-700 dark:text-gray-100")
        }
      >
        {isVideo ? (
          <video
            src={withFirstFrame(mediaSrc)}
            controls
            playsInline
            disablePictureInPicture
            preload="metadata"
            aria-label="Chat video attachment"
            className={"max-h-72 w-full rounded-lg object-contain " + (mine ? "bg-white/10" : "bg-black/5")}
          />
        ) : (
          <button type="button" onClick={() => setViewing(true)} className="block w-full" aria-label="View full size">
            <img
              src={mediaSrc}
              alt="Chat attachment"
              className={"max-h-72 w-full object-contain rounded-lg " + (mine ? "bg-white/10" : "bg-black/5")}
              loading="lazy"
            />
          </button>
        )}
        {message.content && (
          <p className="mt-2 whitespace-pre-wrap wrap-break-word">{message.content}</p>
        )}
        <div className={"mt-1 text-[10px] " + (mine ? "text-indigo-100" : "text-gray-500 dark:text-gray-400")}>
          {fmtTime(message.ts)}
        </div>
      </div>
      <MessageStatus status={status} isError={statusIsError} align={mine ? "end" : "start"} />
      {modal}
      {viewing && <ImageViewer src={mediaSrc} onClose={() => setViewing(false)} />}
    </MessageActions>
  );
}

export default function MessageList({
  activeConvId,
  activeConversation,
  activeReceiverId,
  chatByConvError,
  checkActiveScheduledPurchase,
  checkConfirmStatus,
  checkPaymentStatus,
  conversations,
  fetchConversation,
  filteredMessages,
  isOtherPersonTyping,
  messages,
  messagesByConv,
  editMessage,
  deleteMessage,
  scrollRef,
  typingUserName,
}) {
  const isChatClosed = Boolean(activeConversation?.item_deleted);
  const { lastEditableId, lastDeletableId } = useMemo(() => {
    if (isChatClosed) return { lastEditableId: null, lastDeletableId: null };
    const live = [...filteredMessages]
      .reverse()
      .filter((message) => message.sender === "me" && !message.deletedAt && Number(message.message_id) > 0);
    const editable = live.find((message) => !message.image_url && !message.metadata);
    // delete_message.php accepts your newest non-card message (system cards are
    // ignored). Match it against the full list so hidden cards can't shift it.
    const deletable = [...(messages || [])]
      .reverse()
      .find(
        (message) =>
          message.sender === "me" &&
          !message.deletedAt &&
          !message.metadata &&
          Number(message.message_id) > 0,
      );
    return {
      lastEditableId: editable ? Number(editable.message_id) : null,
      lastDeletableId: deletable ? Number(deletable.message_id) : null,
    };
  }, [filteredMessages, isChatClosed, messages]);
  // An open chat never re-reads the original card, so a later message closes it.
  const closedRequestIds = useMemo(
    () =>
      new Set(
        (messages || [])
          .map((m) => m.parsedMetadata || parseChatMetadata(m.metadata))
          .filter((meta) => ["schedule_cancelled", "schedule_expired"].includes(meta?.type))
          .map((meta) => Number(meta.request_id)),
      ),
    [messages],
  );
  return (
    <div
      ref={scrollRef}
      className="flex-1 min-w-0 overflow-y-auto overflow-x-hidden space-y-2 px-4 py-4"
      role="log"
      aria-live="polite"
      aria-relevant="additions"
    >
      {!activeConvId ? (
        <div className="flex h-full items-center justify-center px-4">
          {conversations.length === 0 ? (
            <p className="text-sm md:text-base text-gray-500 dark:text-gray-400 text-center font-medium">
              Any chats with users will be displayed here
            </p>
          ) : (
            <p className="text-sm md:text-base text-gray-500 dark:text-gray-400 text-center">
              Select a chat to view messages.
            </p>
          )}
        </div>
      ) : chatByConvError[activeConvId] === true ? (
        <div className="text-center">
          <p className="text-sm text-red-600 dark:text-red-400">
            Something went wrong, please try again later
          </p>
          <button
            type="button"
            onClick={() => fetchConversation(activeConvId)}
            className="mt-3 rounded-lg border border-gray-300 px-4 py-2 coarse:min-h-[44px] text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-gray-400 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
          >
            Try again
          </button>
        </div>
      ) : messagesByConv[activeConvId] === undefined ? (
        <div className="flex h-full items-center justify-center">
          <p role="status" className="text-sm text-gray-500 dark:text-gray-400">
            Loading messages...
          </p>
        </div>
      ) : messages.length === 0 ? (
        <p className="text-center text-sm text-gray-500 dark:text-gray-400">
          No messages yet.
        </p>
      ) : (
        filteredMessages.map((m) => {
          const metadata = m.parsedMetadata || parseChatMetadata(m.metadata);
          const messageType = metadata?.type;
          const isScheduleMessage =
            messageType === "schedule_request" ||
            messageType === "schedule_accepted" ||
            messageType === "schedule_denied" ||
            messageType === "schedule_cancelled" ||
            messageType === "schedule_expired";
          const isConfirmMessageType =
            messageType === "confirm_request" ||
            messageType === "confirm_accepted" ||
            messageType === "confirm_denied" ||
            messageType === "confirm_auto_accepted";

          const confirmRequestId = metadata?.confirm_request_id;
          const isClosed =
            isChatClosed ||
            closedRequestIds.has(Number(metadata?.scheduled_request_id ?? metadata?.request_id));
          const wouldConfirmCardReturnNull =
            !messageType ||
            (messageType === "confirm_request" && !confirmRequestId);
          const isConfirmMessage =
            isConfirmMessageType && !wouldConfirmCardReturnNull;
          const isNextStepsMessage = messageType === "next_steps";
          const isReviewPrompt = messageType === "review_prompt";
          const isBuyerRatingPrompt = messageType === "buyer_rating_prompt";
          const isPaymentMessage = ["payment_completed", "payment_fallback", "payment_refunded"].includes(messageType);
          const isItemDeletedMessage =
            messageType === "item_deleted" || messageType === "account_deleted";
          const messageWithMetadata = {
            ...m,
            metadata: metadata || m.metadata,
          };

          if (isConfirmMessageType && wouldConfirmCardReturnNull) {
            return null;
          }

          if (isReviewPrompt) {
            return (
              <div key={m.message_id}>
                <ReviewPromptMessageCard
                  productId={activeConversation?.productId}
                  productTitle={activeConversation?.productTitle}
                />
              </div>
            );
          }

          if (isBuyerRatingPrompt) {
            return (
              <div key={m.message_id}>
                <BuyerRatingPromptMessageCard
                  productId={activeConversation?.productId}
                  productTitle={activeConversation?.productTitle}
                  buyerId={activeReceiverId}
                />
              </div>
            );
          }

          if (isPaymentMessage) {
            return <PaymentSystemMessageCard key={m.message_id} message={messageWithMetadata} />;
          }

          return (
            <div key={m.message_id}>
              {isNextStepsMessage ? (
                <NextStepsMessageCard message={messageWithMetadata} />
              ) : isItemDeletedMessage ? (
                <div className="flex justify-center my-2">
                  <div className="max-w-[85%] rounded-2xl border-2 border-red-400 dark:border-red-600 bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-300 overflow-hidden">
                    <div className="p-4">
                      <div className="flex items-start gap-2">
                        <WarningIcon className="w-5 h-5 text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
                        <div className="flex-1">
                          <p className="text-sm font-semibold text-red-800 dark:text-red-200 mb-1">
                            {messageType === "account_deleted" ? "Account Deleted" : "Item Removed"}
                          </p>
                          <p className="text-sm text-red-700 dark:text-red-300">
                            {messageType === "account_deleted"
                              ? "This user's account has been deleted. This chat has been closed."
                              : "This chat has been closed."}
                          </p>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              ) : (
                <div
                  className={
                    m.sender === "me"
                      ? "flex justify-end"
                      : "flex justify-start"
                  }
                >
                  {messageType === "listing_intro" ? (
                    <MessageCard
                      message={messageWithMetadata}
                      listingUnavailable={
                        activeConversation?.productStatus === "Draft"
                      }
                    />
                  ) : isScheduleMessage ? (
                    <ScheduleMessageCard
                      message={messageWithMetadata}
                      isMine={m.sender === "me"}
                      isClosed={isClosed}
                      onRespond={async () => {
                        if (activeConvId) {
                          await fetchConversation(activeConvId);
                          const controller = new AbortController();
                          await checkActiveScheduledPurchase(controller.signal);
                          await checkConfirmStatus(controller.signal);
                          await checkPaymentStatus(controller.signal);
                        }
                      }}
                    />
                  ) : isConfirmMessage ? (
                    <ConfirmMessageCard
                      message={messageWithMetadata}
                      isMine={m.sender === "me"}
                      isClosed={isClosed}
                      onRespond={async () => {
                        if (activeConvId) {
                          await fetchConversation(activeConvId);
                          const controller = new AbortController();
                          await checkConfirmStatus(controller.signal);
                        }
                      }}
                    />
                  ) : m.deletedAt ? (
                    <DeletedMessage mine={m.sender === "me"} />
                  ) : messageWithMetadata.image_url ? (
                    <MediaMessage
                      message={messageWithMetadata}
                      canDelete={Number(m.message_id) === lastDeletableId}
                      onDelete={deleteMessage}
                    />
                  ) : (
                    <TextMessage
                      message={m}
                      canEdit={Number(m.message_id) === lastEditableId}
                      onEdit={editMessage}
                      canDelete={Number(m.message_id) === lastDeletableId}
                      onDelete={deleteMessage}
                    />
                  )}
                </div>
              )}
            </div>
          );
        })
      )}
      {isOtherPersonTyping && activeConvId && (
        <TypingIndicatorMessage firstName={typingUserName} />
      )}
    </div>
  );
}
