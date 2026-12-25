import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import ImageCropperModal from "../../../../pages/ItemForms/components/ImageCropperModal";

test("the crop popup takes focus and Escape cancels it", () => {
  const cancel = jest.fn();
  render(<ImageCropperModal showCropper selection={{ x: 0, y: 0, size: 10 }} handleCropCancel={cancel} />);

  expect(screen.getByRole("dialog", { name: "Crop Image" })).toContainElement(document.activeElement);
  fireEvent.keyDown(document.activeElement, { key: "Escape" });
  expect(cancel).toHaveBeenCalledTimes(1);
});

test.each(["x", "y"])("the crop slider moves along the image's %s axis", (axis) => {
  const move = jest.fn();
  render(
    <ImageCropperModal
      showCropper
      cropImageSrc="photo.jpg"
      previewBoxSize={300}
      selection={{ x: 60, y: 60, size: 180 }}
      cropAxis={axis}
      moveSelection={move}
    />,
  );
  const slider = screen.getByRole("slider", { name: /crop position/i });
  expect(slider).toHaveValue("60");
  expect(slider).toHaveAttribute("max", "120");
  fireEvent.change(slider, { target: { value: "120" } });
  expect(move).toHaveBeenCalledWith(axis === "x" ? 120 : 60, axis === "y" ? 120 : 60);
});
