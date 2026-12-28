import { useEffect, useState } from "react";
import { API_BASE } from "../../../utils/apiConfig";
import { apiGetJson } from "../../../utils/apiClient";
import logger from "../../../utils/logger";

const isSold = (listing) => String(listing.status || "").toLowerCase() === "sold";

/** Loads one entry per listing, keyed by listing id; `pick` returns nothing when there is no entry. */
async function fetchByListing(listings, endpoint, pick, signal) {
  const entries = await Promise.all(
    listings.map(async (listing) => {
      try {
        const result = await apiGetJson(
          `${API_BASE}/reviews/${endpoint}?product_id=${listing.id}`,
          { signal },
        );
        const entry = result?.success ? pick(result) : null;
        return entry ? [listing.id, entry] : null;
      } catch (error) {
        if (error.name !== "AbortError") {
          logger.error(`${endpoint} failed for product ${listing.id}:`, error);
        }
        return null;
      }
    }),
  );
  return Object.fromEntries(entries.filter(Boolean));
}

export function useSellerDashboardReviews(listings) {
  const [productReviews, setProductReviews] = useState({});
  const [buyerRatings, setBuyerRatings] = useState({});

  useEffect(() => {
    const controller = new AbortController();
    const { signal } = controller;
    const soldListings = listings.filter(isSold);

    fetchByListing(
      soldListings,
      "get_product_reviews.php",
      (result) => result.reviews?.[0],
      signal,
    ).then((entries) => {
      if (!signal.aborted) setProductReviews(entries);
    });
    fetchByListing(
      soldListings.filter((listing) => listing.buyer_user_id),
      "get_buyer_rating.php",
      (result) => result.has_rating && result.rating,
      signal,
    ).then((entries) => {
      if (!signal.aborted) setBuyerRatings(entries);
    });
    return () => controller.abort();
  }, [listings]);

  const updateBuyerRating = (productId, rating) => {
    setBuyerRatings((prev) => ({
      ...prev,
      [productId]: rating,
    }));
  };

  return { productReviews, buyerRatings, updateBuyerRating };
}
