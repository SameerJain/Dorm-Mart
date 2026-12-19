import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import StarRating from "../../pages/Reviews/StarRating";

test.each([4.9, 4.2])("read-only rating %s preserves its fractional star fill", (rating) => {
  const { container } = render(<StarRating rating={rating} readOnly />);
  const fills = container.querySelectorAll(".overflow-hidden");
  expect(fills).toHaveLength(5);
  expect(fills[3].style.clipPath).toBe("none");
  const rightInset = Number(fills[4].style.clipPath.match(/inset\(0 ([\d.]+)%/)[1]);
  expect(rightInset).toBeCloseTo((5 - rating) * 100);
  expect(screen.queryByRole("button")).not.toBeInTheDocument();
});

test("editable ratings retain half-star selection and hover feedback", () => {
  const onRatingChange = jest.fn();
  const { container } = render(<StarRating rating={4} onRatingChange={onRatingChange} />);
  const halfStar = screen.getByRole("button", { name: "Rate 4.5 stars" });
  fireEvent.mouseEnter(halfStar);
  expect(container.querySelectorAll(".overflow-hidden")[4].style.clipPath).toBe("inset(0 50% 0 0)");
  fireEvent.click(halfStar);
  expect(onRatingChange).toHaveBeenCalledWith(4.5);
});
