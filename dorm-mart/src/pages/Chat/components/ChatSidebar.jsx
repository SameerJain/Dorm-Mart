import {
  onProductImageError,
  resolveProductPhotoUrl,
} from "../../../utils/imageFallback";
import { API_BASE } from "../../../utils/apiConfig";

function ConversationItem({
  conversation,
  activeConvId,
  fetchConversation,
  handleDeleteClick,
  isMobileList,
  messages,
  sectionType,
  setIsMobileList,
  unreadMsgByConv,
}) {
  const c = conversation;
  const isActive = c.conv_id === activeConvId;
  const unread = unreadMsgByConv?.[c.conv_id] ?? 0;
  const isHighlighted = isActive && !isMobileList;

  const activeMessages = isActive ? messages : [];
  const hasListingIntro = activeMessages.some(
    (m) => m.metadata?.type === "listing_intro",
  );
  const listingIntroMsg = activeMessages.find(
    (m) => m.metadata?.type === "listing_intro",
  );
  const isBuyer = listingIntroMsg && listingIntroMsg.sender === "me";
  const isSeller = listingIntroMsg && listingIntroMsg.sender === "them";

  let buttonColorClass = "";
  if (isHighlighted) {
    if (hasListingIntro) {
      if (isBuyer) {
        buttonColorClass =
          "bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300";
      } else if (isSeller) {
        buttonColorClass =
          "bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300";
      } else {
        buttonColorClass =
          "bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300";
      }
    } else {
      buttonColorClass =
        "bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300";
    }
  }
  const hoverColor =
    sectionType === "buyers" ? "hover:bg-green-600" : "hover:bg-blue-600";

  const label = c.productTitle || (c.productId ? `Item #${c.productId}` : c.receiverName);

  return (
    <li className="relative group">
      <button
        type="button"
        onClick={() => {
          fetchConversation(c.conv_id);
          setIsMobileList(false);
        }}
        className={
          "flex w-full items-center justify-between gap-2 rounded-xl py-3 pl-3 pr-12 lg:pl-4 text-left transition coarse:pr-14 " +
          (buttonColorClass ||
            (isHighlighted ? "bg-indigo-50 text-indigo-700" : hoverColor))
        }
        aria-current={isHighlighted ? "true" : undefined}
      >
        <div className="flex flex-col min-w-0 flex-1">
          {(c.productTitle || c.productId) && (
            <span className="truncate font-semibold text-sm lg:text-base xl:text-lg" title={c.productTitle || `Item #${c.productId}`}>
              {c.productTitle || `Item #${c.productId}`}
            </span>
          )}
          <span className="truncate text-sm" title={c.receiverName}>{c.receiverName}</span>
        </div>
        <div className="flex items-center gap-2 shrink-0">
          {c.productImageUrl && (
            <div className="w-10 h-10 sm:w-12 sm:h-12 rounded-lg overflow-hidden flex-shrink-0 bg-gray-200 dark:bg-gray-700">
              <img
                src={resolveProductPhotoUrl(c.productImageUrl, {
                  apiBase: API_BASE,
                  proxyUnknown: true,
                })}
                alt=""
                onError={onProductImageError}
                className="w-full h-full object-cover"
                loading="lazy"
              />
            </div>
          )}
          {unread > 0 && (
            <span className="inline-flex items-center justify-center min-w-5 h-5 px-1 rounded-full bg-red-600 text-white text-xs leading-5">
              {unread > 99 ? "99+" : unread}
              <span className="sr-only"> unread</span>
            </span>
          )}
        </div>
      </button>
      {/* A sibling of the row button, not nested inside it: a button inside a
          button is invalid HTML and unreachable for keyboard and screen readers. */}
      <button
        type="button"
        onClick={(e) => handleDeleteClick(c.conv_id, e)}
        className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1.5 text-red-600 opacity-60 transition-opacity hover:bg-red-100 hover:opacity-100 focus:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 coarse:p-2.5 dark:text-red-400 dark:hover:bg-red-900/30"
        aria-label={`Remove conversation about ${label} from your list`}
        title="Remove from your chat list"
      >
        <svg
          className="w-4 h-4"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
          aria-hidden="true"
        >
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
          />
        </svg>
      </button>
    </li>
  );
}

export default function ChatSidebar({
  activeConvId,
  convError,
  conversations,
  fetchConversation,
  handleDeleteClick,
  isMobileList,
  messages,
  myId,
  setIsMobileList,
  unreadMsgByConv,
  onRetryConversations,
}) {
  const messagesToSellers = [];
  const messagesToBuyers = [];
  conversations.forEach((c) => {
    const isSellerConversation =
      c.productId &&
      c.productSellerId &&
      myId &&
      Number(c.productSellerId) === Number(myId);
    if (isSellerConversation) messagesToBuyers.push(c);
    else messagesToSellers.push(c);
  });

  return (
    <aside
      className={
        `col-span-12 md:col-span-4 min-h-0 flex-col overflow-hidden rounded-2xl border-4 border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-sm ` +
        (isMobileList ? "flex" : "hidden") +
        " md:flex"
      }
    >
      <div className="shrink-0 border-b-4 border-gray-200 dark:border-gray-700 p-4 short:py-2">
        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">
          Chats
        </h2>
      </div>
      <ul
        className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2"
        aria-label="Conversation list"
      >
        {convError ? (
          <li>
            <div className="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
              Something went wrong, please try again later
              {onRetryConversations && (
                <button
                  type="button"
                  onClick={onRetryConversations}
                  className="mt-2 w-full rounded-lg border border-red-200 px-4 py-2 coarse:min-h-[44px] text-sm font-medium text-red-700 hover:bg-red-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
                >
                  Try again
                </button>
              )}
            </div>
          </li>
        ) : messagesToSellers.length === 0 && messagesToBuyers.length === 0 ? (
          <li className="px-4 py-8">
            <div className="text-center">
              <p className="text-sm md:text-base text-gray-500 dark:text-gray-400 font-medium">
                No chats to display
              </p>
              <p className="text-xs md:text-sm text-gray-500 dark:text-gray-400 mt-2">
                Start a conversation to see chats here
              </p>
              <a
                href="#/app/listings"
                className="mt-3 inline-block rounded-lg border border-gray-300 px-4 py-2 coarse:min-h-[44px] text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-400 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
              >
                Browse listings
              </a>
            </div>
          </li>
        ) : (
          <>
            {messagesToSellers.length > 0 && (
              <>
                <li className="px-2 py-2">
                  <h3 className="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wide">
                    Messages To Sellers
                  </h3>
                </li>
                {messagesToSellers.map((c) => (
                  <ConversationItem
                    key={c.conv_id}
                    conversation={c}
                    activeConvId={activeConvId}
                    fetchConversation={fetchConversation}
                    handleDeleteClick={handleDeleteClick}
                    isMobileList={isMobileList}
                    messages={messages}
                    sectionType="sellers"
                    setIsMobileList={setIsMobileList}
                    unreadMsgByConv={unreadMsgByConv}
                  />
                ))}
              </>
            )}
            {messagesToBuyers.length > 0 && (
              <>
                <li className="px-2 py-2 mt-4">
                  <h3 className="text-xs font-semibold text-green-600 dark:text-green-400 uppercase tracking-wide">
                    Messages to Buyers
                  </h3>
                </li>
                {messagesToBuyers.map((c) => (
                  <ConversationItem
                    key={c.conv_id}
                    conversation={c}
                    activeConvId={activeConvId}
                    fetchConversation={fetchConversation}
                    handleDeleteClick={handleDeleteClick}
                    isMobileList={isMobileList}
                    messages={messages}
                    sectionType="buyers"
                    setIsMobileList={setIsMobileList}
                    unreadMsgByConv={unreadMsgByConv}
                  />
                ))}
              </>
            )}
          </>
        )}
      </ul>
    </aside>
  );
}
