import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import SearchFiltersSidebar from "../../../../pages/Search/components/SearchFiltersSidebar";

afterEach(() => localStorage.clear());

test("a completed empty category list does not leave the loading message up", () => {
  const query = new URLSearchParams();
  const { rerender } = render(<SearchFiltersSidebar categories={null} query={query} includeDescription={false} />);
  expect(screen.getByText("Loading…")).toBeInTheDocument();
  rerender(<SearchFiltersSidebar categories={[]} query={query} includeDescription={false} />);
  expect(screen.getByText("No categories available")).toBeInTheDocument();
  expect(screen.queryByText("Loading…")).not.toBeInTheDocument();
});

test("applies filter state through the existing listings URL", () => {
  const navigate = jest.fn();
  const onApplied = jest.fn();
  render(
    <SearchFiltersSidebar
      categories={["Decor", "Lighting"]}
      query={new URLSearchParams("q=lamp")}
      includeDescription={false}
      navigate={navigate}
      onApplied={onApplied}
    />,
  );

  fireEvent.click(screen.getByLabelText("Decor"));
  fireEvent.click(screen.getByLabelText("Newest → Oldest"));
  fireEvent.change(screen.getByPlaceholderText("Min"), {
    target: { value: "5" },
  });
  fireEvent.change(screen.getByPlaceholderText("Max"), {
    target: { value: "20" },
  });
  fireEvent.click(screen.getByLabelText("Price Negotiable"));
  fireEvent.click(screen.getByLabelText("Include description"));
  fireEvent.click(screen.getByRole("button", { name: "Apply" }));

  expect(navigate).toHaveBeenCalledWith(
    "/app/listings?search=lamp&categories=Decor&sort=new&minPrice=5" +
      "&maxPrice=20&priceNego=1&desc=1",
  );
  expect(onApplied).toHaveBeenCalledTimes(1);
});

test("clearing filters keeps the search text and removes invalid edits and saved options", () => {
  const navigate = jest.fn();
  const onApplied = jest.fn();
  localStorage.setItem("dm_include_desc", "1");
  render(
    <SearchFiltersSidebar
      categories={["Decor"]}
      query={new URLSearchParams("search=desk+lamp&category=Decor&sort=old&maxPrice=5&desc=1")}
      includeDescription
      navigate={navigate}
      onApplied={onApplied}
    />,
  );

  fireEvent.change(screen.getByLabelText("Minimum price"), { target: { value: "10" } });
  fireEvent.click(screen.getByRole("button", { name: "Apply" }));
  expect(screen.getByText(/minimum price cannot be greater/i)).toBeInTheDocument();
  expect(navigate).not.toHaveBeenCalled();

  fireEvent.click(screen.getByRole("button", { name: "Clear filters" }));
  expect(navigate).toHaveBeenCalledWith("/app/listings?search=desk+lamp");
  expect(screen.getByLabelText("Decor")).not.toBeChecked();
  expect(screen.getByLabelText("Oldest → Newest")).not.toBeChecked();
  expect(screen.getByLabelText("Include description")).not.toBeChecked();
  expect(screen.getByLabelText("Minimum price")).toHaveValue("");
  expect(screen.getByLabelText("Maximum price")).toHaveValue("");
  expect(screen.queryByText(/minimum price cannot be greater/i)).not.toBeInTheDocument();
  expect(localStorage.getItem("dm_include_desc")).toBe("0");
  expect(onApplied).toHaveBeenCalledTimes(1);
});
