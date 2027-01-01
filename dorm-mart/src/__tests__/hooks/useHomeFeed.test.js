import { act, renderHook, waitFor } from "@testing-library/react";
import { useHomeFeed } from "../../pages/Home/hooks/useHomeFeed";

const reply = (body) => Promise.resolve({
  ok: true,
  text: async () => JSON.stringify(body),
});

afterEach(() => jest.restoreAllMocks());

test("keeps the server order and the same Explore shuffle when the viewport changes", async () => {
  const items = Array.from({ length: 50 }, (_, id) => ({ id: id + 1, recommendation_score: id }));
  jest.spyOn(global, "fetch").mockImplementation((url) =>
    reply(url.includes("landing_listings.php") ? { items, interests: [] } : []),
  );
  const width = window.innerWidth;
  const resize = (value) => act(() => {
    window.innerWidth = value;
    window.dispatchEvent(new Event("resize"));
  });
  try {
    const { result } = renderHook(() => useHomeFeed());
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.forYouItems.map((item) => item.id)).toEqual(items.map((item) => item.id));
    resize(1600);
    const wide = result.current.exploreItems;
    expect(wide).toHaveLength(42);
    resize(320);
    expect(result.current.exploreItems).toEqual(wide.slice(0, 30));
  } finally {
    resize(width);
  }
});

test("a malformed feed offers a retry and an empty feed succeeds", async () => {
  let body = {};
  jest.spyOn(global, "fetch").mockImplementation(() => reply(body));
  const { result } = renderHook(() => useHomeFeed());
  await waitFor(() => expect(result.current.errorItems).toBe(true));
  body = { items: [], interests: ["Books"] };
  act(() => result.current.retry());
  await waitFor(() => expect(result.current.isLoading).toBe(false));
  expect(result.current.errorItems).toBe(false);
  expect(result.current.interests).toEqual(["Books"]);
  expect(result.current.forYouItems).toEqual([]);
});

test("both feeds show saved items while category filters are pending, with no user or wishlist fetch", async () => {
  const fetch = jest.spyOn(global, "fetch").mockImplementation((url) => {
    if (url.endsWith("get_active_categories.php")) return new Promise(() => {});
    return reply({ interests: ["Books"], items: [{ id: 7, title: "Desk", is_wishlisted: true }] });
  });
  const { result } = renderHook(() => useHomeFeed());

  await waitFor(() => expect(result.current.isLoading).toBe(false));
  expect(result.current.interests).toEqual(["Books"]);
  expect(result.current.forYouItems[0]).toMatchObject({ title: "Desk", isWishlisted: true });
  expect(result.current.exploreItems[0].isWishlisted).toBe(true);
  expect(fetch.mock.calls.map(([url]) => url.split("/").pop()).sort()).toEqual([
    "get_active_categories.php", "landing_listings.php?feed=1",
  ]);
});

test("retry ignores responses from the previous load", async () => {
  let resolveOldListings;
  let firstListings = true;
  jest.spyOn(global, "fetch").mockImplementation((url) => {
    if (url.includes("landing_listings.php")) {
      if (firstListings) {
        firstListings = false;
        return new Promise((resolve) => { resolveOldListings = resolve; });
      }
      return reply({ items: [{ id: 8, title: "Chair" }], interests: ["Books"] });
    }
    return reply({});
  });
  const { result } = renderHook(() => useHomeFeed());
  act(() => result.current.retry());
  await waitFor(() => expect(result.current.isLoading).toBe(false));
  await act(async () => resolveOldListings(await reply({ items: [{ id: 7, title: "Desk" }], interests: [] })));

  expect(result.current.exploreItems[0].title).toBe("Chair");
  expect(result.current.interests).toEqual(["Books"]);
});
