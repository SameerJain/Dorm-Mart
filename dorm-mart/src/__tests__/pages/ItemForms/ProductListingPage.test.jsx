import { act, fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import ProductListingPage from "../../../pages/ItemForms/ProductListingPage";
import { csrfFetch } from "../../../utils/csrfFetch";

jest.mock("react-router-dom", () => {
  global.TextEncoder ??= jest.requireActual("util").TextEncoder;
  return jest.requireActual("react-router-dom");
});
const { Link, MemoryRouter, Route, Routes } = require("react-router-dom");

jest.mock("../../../utils/csrfFetch", () => ({ csrfFetch: jest.fn() }));
jest.mock("../../../hooks/useCategories", () => () => ({ categories: [], error: null, loading: false }));

const realFetch = global.fetch;
beforeEach(() => {
  jest.useFakeTimers();
  jest.spyOn(window, "scrollTo").mockImplementation(() => {});
  csrfFetch.mockResolvedValue({ ok: true, json: async () => ({ success: true, data: [] }) });
});
afterEach(() => {
  jest.useRealTimers();
  jest.restoreAllMocks();
  global.fetch = realFetch;
});

// Same route shape and keys as App.jsx.
const openEditPage = () => act(async () => {
  render(
    <MemoryRouter initialEntries={["/app/product-listing/edit/7"]}>
      <Link to="/app/product-listing/new">New Listing</Link>
      <Routes>
        <Route path="/app/product-listing">
          <Route path="new" element={<ProductListingPage key="new" />} />
          <Route path="edit/:id" element={<ProductListingPage key="edit" />} />
        </Route>
        <Route path="/app/seller-dashboard" element={<p>Dashboard</p>} />
      </Routes>
    </MemoryRouter>,
  );
});
const goToNewListing = () => act(async () => {
  fireEvent.click(screen.getByRole("link", { name: "New Listing" }));
});

test("leaving a slow edit page for a new listing shows an empty, usable form", async () => {
  global.fetch = jest.fn(() => new Promise(() => {}));
  await openEditPage();
  await goToNewListing();

  expect(screen.getByLabelText(/title/i)).toHaveValue("");
  expect(screen.getByLabelText(/title/i)).toBeEnabled();
});

test("a sold listing's redirect does not pull the seller off a new listing", async () => {
  global.fetch = jest.fn().mockResolvedValue({
    ok: true, status: 200, json: async () => ({ product_id: 7, sold: true, item_status: "Sold" }),
  });
  await openEditPage();
  await goToNewListing();
  await act(async () => jest.advanceTimersByTime(3000));

  expect(screen.queryByText("Dashboard")).toBeNull();
  expect(screen.getByLabelText(/title/i)).toHaveValue("");
});
