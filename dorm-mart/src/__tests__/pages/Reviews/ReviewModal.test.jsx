import { act, fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import ReviewModal from "../../../pages/Reviews/ReviewModal";
import { csrfPostJson } from "../../../utils/apiClient";

jest.mock("../../../utils/apiClient", () => ({ csrfPostJson: jest.fn() }));

beforeEach(() => {
  jest.spyOn(window, "scrollTo").mockImplementation(() => {});
});
afterEach(() => jest.restoreAllMocks());

const click = (name) => act(async () => {
  fireEvent.click(screen.getByRole("button", { name }));
});

function openWithText(onClose = jest.fn()) {
  render(<ReviewModal isOpen productId={3} onClose={onClose} />);
  fireEvent.change(screen.getByRole("textbox"), { target: { value: "Great desk" } });
  return onClose;
}

test("closing a started review asks first and keeps the text on Cancel", async () => {
  const onClose = openWithText();

  await click("Close");
  expect(screen.getByRole("dialog", { name: "Discard Review?" })).toBeInTheDocument();
  expect(onClose).not.toHaveBeenCalled();

  fireEvent.keyDown(document, { key: "Escape" });
  expect(screen.queryByRole("dialog", { name: "Discard Review?" })).toBeNull();
  expect(screen.getByRole("textbox")).toHaveValue("Great desk");
  expect(onClose).not.toHaveBeenCalled();

  await click("Close");
  await click("Confirm");
  expect(onClose).toHaveBeenCalledTimes(1);
});

test("a failed submit keeps the review open with its text and the error", async () => {
  csrfPostJson.mockRejectedValue(new Error("Server is down"));
  const onClose = openWithText();
  for (const star of screen.getAllByRole("button", { name: "Rate 4 stars" })) fireEvent.click(star);

  await click("Complete");
  expect(screen.getByRole("dialog", { name: "Ready to Submit?" })).toBeInTheDocument();
  await click("Confirm");

  expect(csrfPostJson).toHaveBeenCalledTimes(1);
  expect(screen.getByText("Server is down")).toBeInTheDocument();
  expect(screen.getByRole("textbox")).toHaveValue("Great desk");
  expect(onClose).not.toHaveBeenCalled();
});
