// @ts-check
import { useEffect, useMemo, useState } from "react";
import { API_BASE } from "../../../utils/apiConfig";
import { apiGetJson } from "../../../utils/apiClient";
import logger from "../../../utils/logger";
import {
  computeExploreLimit,
  getQuickFilterCategories,
  normalizeLandingItem,
  readStoredFeedTab,
  shuffleArray,
  writeStoredFeedTab,
} from "../utils/homeFeedUtils";

/** @typedef {ReturnType<typeof normalizeLandingItem>} FeedItem */
/** @typedef {{status: "loading" | "error"} | {status: "ready", items: FeedItem[], interests: string[]}} FeedState */
/** @type {FeedItem[]} */
const EMPTY_ITEMS = [];

export function useHomeFeed() {
  const [allCategories, setAllCategories] = useState(/** @type {string[]} */ ([]));
  const [activeTab, setActiveTab] = useState(() => readStoredFeedTab() ?? "forYou");
  const [exploreLimit, setExploreLimit] = useState(computeExploreLimit);
  const [reloadKey, setReloadKey] = useState(0);
  const [feed, setFeed] = useState(/** @type {FeedState} */ ({ status: "loading" }));

  useEffect(() => {
    const handler = () => setExploreLimit(computeExploreLimit());
    window.addEventListener("resize", handler);
    return () => window.removeEventListener("resize", handler);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    const { signal } = controller;

    async function loadFeed() {
      try {
        const data = await apiGetJson(`${API_BASE}/listings/landing_listings.php?feed=1`, { signal });
        if (signal.aborted) return;
        if (!Array.isArray(data?.items)) throw new Error("Invalid home feed");
        setFeed({
          status: "ready",
          items: data.items.map(normalizeLandingItem),
          interests: Array.isArray(data.interests) ? data.interests : [],
        });
      } catch (error) {
        if (signal.aborted) return;
        logger.error("listings/landing_listings.php failed:", error);
        setFeed({ status: "error" });
      }
    }

    async function loadCategories() {
      try {
        const data = await apiGetJson(`${API_BASE}/categories/get_active_categories.php`, {
          signal,
          credentials: "same-origin",
        });
        if (!signal.aborted && Array.isArray(data)) setAllCategories(data);
      } catch {
        // The feed's tags supply filters when the category request fails.
      }
    }

    loadFeed();
    loadCategories();
    return () => controller.abort();
  }, [reloadKey]);

  const items = feed.status === "ready" ? feed.items : EMPTY_ITEMS;
  const exploreOrder = useMemo(() => shuffleArray(items), [items]);
  const quickFilterCategories = useMemo(
    () => getQuickFilterCategories(allCategories, items),
    [allCategories, items],
  );

  return {
    activeTab,
    interests: feed.status === "ready" ? feed.interests : [],
    isLoading: feed.status === "loading",
    errorItems: feed.status === "error",
    retry() {
      setFeed({ status: "loading" });
      setReloadKey((key) => key + 1);
    },
    forYouItems: items,
    hasPersonalization: items.some((item) => item.personalized),
    exploreItems: exploreOrder.slice(0, exploreLimit),
    quickFilterCategories,
    /** @param {"forYou" | "explore"} tab */
    selectTab(tab) {
      setActiveTab(tab);
      writeStoredFeedTab(tab);
    },
  };
}
