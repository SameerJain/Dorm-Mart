import { act, fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import BuyerRatingModal from "../../../pages/SellerDashboard/BuyerRatingModal";
import { apiGetJson } from "../../../utils/apiClient";

jest.mock("../../../utils/apiClient", () => ({ apiGetJson: jest.fn() }));

afterEach(() => jest.restoreAllMocks());

test("a slow lookup finding no prior rating preserves the seller's input", async () => {
  jest.spyOn(window, "scrollTo").mockImplementation(() => {});
  let finishLookup;
  apiGetJson.mockReturnValue(new Promise((resolve) => {
    finishLookup = resolve;
  }));
  render(<BuyerRatingModal productId={3} buyerId={9} onClose={jest.fn()} />);

  fireEvent.click(screen.getByRole("button", { name: "Rate 4 stars" }));
  fireEvent.change(screen.getByRole("textbox"), { target: { value: "On time" } });
  await act(async () => finishLookup({ success: true, has_rating: false }));

  expect(screen.getByRole("textbox")).toHaveValue("On time");
  expect(screen.getByRole("button", { name: "Submit Rating" })).toBeEnabled();
});
