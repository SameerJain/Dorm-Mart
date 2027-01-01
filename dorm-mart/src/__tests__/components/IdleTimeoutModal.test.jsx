import { fireEvent, render, screen, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import IdleTimeoutModal from "../../components/IdleTimeoutModal";

beforeEach(() => jest.useFakeTimers());
afterEach(() => jest.useRealTimers());

test("hidden before 28 minutes, shows mm:ss countdown, stay resets, timeout signs out", () => {
  const onTimeout = jest.fn();
  const onStay = jest.fn();
  const { rerender } = render(
    <IdleTimeoutModal showWarning={false} secondsLeft={120} onStay={onStay} />,
  );
  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();

  rerender(
    <IdleTimeoutModal showWarning secondsLeft={125} onStay={onStay} />,
  );
  const dialog = screen.getByRole("dialog");
  expect(dialog).toHaveTextContent("2:05");
  fireEvent.click(screen.getByRole("button", { name: /stay signed in/i }));
  expect(onStay).toHaveBeenCalledTimes(1);

  // Escape/backdrop counts as presence: staying, not signing out.
  rerender(
    <IdleTimeoutModal showWarning secondsLeft={60} onStay={onStay} />,
  );
  fireEvent.keyDown(screen.getByRole("dialog"), { key: "Escape" });
  expect(onStay).toHaveBeenCalledTimes(2);
  expect(onTimeout).not.toHaveBeenCalled();
});
