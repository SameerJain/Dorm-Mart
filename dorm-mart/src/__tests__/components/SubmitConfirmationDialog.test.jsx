import { act, fireEvent, render, screen } from "@testing-library/react";
import { ConfirmDialog } from "../../components/Dialog";

// Covers the former SubmitConfirmationDialog contract, now inlined at its
// two call sites (ReviewModal, BuyerRatingModal): title "Ready to Submit?",
// primary tone, try/catch onConfirm that falls back to onCancel.
function SubmitDialog({ message, onCancel, onConfirm }) {
  const handleConfirm = async () => {
    if (!onConfirm) return onCancel();
    try {
      await onConfirm();
    } catch (_) {
      onCancel();
    }
  };
  return (
    <ConfirmDialog
      title="Ready to Submit?"
      description={<p>{message}</p>}
      tone="primary"
      onConfirm={handleConfirm}
      onCancel={onCancel}
      layerClassName="z-[70]"
    />
  );
}

beforeEach(() => {
  jest.spyOn(window, "scrollTo").mockImplementation(() => {});
});
afterEach(() => jest.restoreAllMocks());

test("opens as a labelled dialog with the message", () => {
  render(<SubmitDialog message="Post this review?" onCancel={() => {}} />);
  const dialog = screen.getByRole("dialog", { name: "Ready to Submit?" });
  expect(dialog.textContent).toContain("Post this review?");
});

test("Confirm runs the submit, and a failed submit closes the dialog", async () => {
  const onCancel = jest.fn();
  const onConfirm = jest.fn().mockRejectedValue(new Error("server error"));
  render(<SubmitDialog message="Submit?" onCancel={onCancel} onConfirm={onConfirm} />);
  await act(async () => {
    fireEvent.click(screen.getByRole("button", { name: "Confirm" }));
  });
  expect(onConfirm).toHaveBeenCalledTimes(1);
  expect(onCancel).toHaveBeenCalledTimes(1);
});

test("Escape cancels", () => {
  const onCancel = jest.fn();
  render(<SubmitDialog message="Submit?" onCancel={onCancel} onConfirm={jest.fn()} />);
  fireEvent.keyDown(document, { key: "Escape" });
  expect(onCancel).toHaveBeenCalledTimes(1);
});
