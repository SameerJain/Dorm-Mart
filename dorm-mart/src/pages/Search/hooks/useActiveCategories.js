import { useEffect, useState } from "react";
import { apiGetJson } from "../../../utils/apiClient";
import { API_BASE } from "../../../utils/apiConfig";

export function useActiveCategories() {
  const [categories, setCategories] = useState(null);

  useEffect(() => {
    const controller = new AbortController();

    apiGetJson(`${API_BASE}/categories/get_active_categories.php`, {
      signal: controller.signal,
    })
      .then((data) => {
        if (!controller.signal.aborted) setCategories(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (!controller.signal.aborted) setCategories([]);
      });

    return () => controller.abort();
  }, []);

  return categories;
}
