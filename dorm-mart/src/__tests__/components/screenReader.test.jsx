import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import StarRating from "../../pages/Reviews/StarRating";
import ItemCardNew from "../../components/ItemCardNew";
import IdleTimeoutModal from "../../components/IdleTimeoutModal";

const mockNavigate = jest.fn();
jest.mock(
  "react-router-dom",
  () => ({ useNavigate: () => mockNavigate }),
  { virtual: true },
);

beforeEach(() => mockNavigate.mockClear());

test("read-only StarRating announces its value to screen readers", () => {
  render(<StarRating rating={4.5} readOnly />);
  expect(
    screen.getByRole("img", { name: /rated 4\.5 out of 5 stars/i }),
  ).toBeInTheDocument();
});

test("idle countdown is hidden from screen readers; one polite announcement instead", () => {
  render(
    <IdleTimeoutModal showWarning secondsLeft={125} onStay={() => {}} />,
  );
  // The ticking number must not be announced every second.
  expect(screen.getByText("2:05").closest("[aria-hidden]")).toHaveAttribute(
    "aria-hidden",
    "true",
  );
  // One static announcement, asserted exactly once.
  const announcements = screen.getAllByText(
    /you will be signed out in 2 minutes/i,
  );
  expect(announcements).toHaveLength(1);
});

test("listing card activates with Space as well as Enter", () => {
  render(<ItemCardNew id="42" title="Desk Lamp" price={18} />);
  const card = screen.getByRole("link");
  fireEvent.keyDown(card, { key: " " });
  expect(mockNavigate).toHaveBeenCalledWith("/app/viewProduct/42");
});
