import { act, renderHook } from "@testing-library/react";
import {
  useIdleTimer,
  IDLE_WARNING_AFTER_MS,
  IDLE_SIGNOUT_AFTER_MS,
} from "../../hooks/useIdleTimer";

// Card #276 (add an idle timer).
beforeEach(() => jest.useFakeTimers());
afterEach(() => jest.useRealTimers());

const MIN = 60 * 1000;

test("no warning before 28 minutes; warning with 2:00 countdown at 28", () => {
  const onTimeout = jest.fn();
  const { result } = renderHook(() => useIdleTimer({ onTimeout }));
  act(() => jest.advanceTimersByTime(IDLE_WARNING_AFTER_MS - 1));
  expect(result.current.showWarning).toBe(false);
  act(() => jest.advanceTimersByTime(1));
  expect(result.current.showWarning).toBe(true);
  expect(result.current.secondsLeft).toBe(120);
  act(() => jest.advanceTimersByTime(5000));
  expect(result.current.secondsLeft).toBe(115);
  expect(onTimeout).not.toHaveBeenCalled();
});

test("signs out exactly once at 30 minutes of inactivity", () => {
  const onTimeout = jest.fn();
  renderHook(() => useIdleTimer({ onTimeout }));
  act(() => jest.advanceTimersByTime(IDLE_SIGNOUT_AFTER_MS - 1));
  expect(onTimeout).not.toHaveBeenCalled();
  act(() => jest.advanceTimersByTime(1));
  expect(onTimeout).toHaveBeenCalledTimes(1);
  act(() => jest.advanceTimersByTime(60 * MIN));
  expect(onTimeout).toHaveBeenCalledTimes(1);
});

test("user activity restarts the 30-minute clock", () => {
  const onTimeout = jest.fn();
  const { result } = renderHook(() => useIdleTimer({ onTimeout }));
  act(() => jest.advanceTimersByTime(20 * MIN));
  act(() => {
    window.dispatchEvent(new Event("keydown"));
  });
  act(() => jest.advanceTimersByTime(20 * MIN));
  expect(result.current.showWarning).toBe(false);
  expect(onTimeout).not.toHaveBeenCalled();
  act(() => jest.advanceTimersByTime(10 * MIN));
  expect(onTimeout).toHaveBeenCalledTimes(1);
});

test("Stay signed in hides the warning and restarts the clock", () => {
  const onTimeout = jest.fn();
  const { result } = renderHook(() => useIdleTimer({ onTimeout }));
  act(() => jest.advanceTimersByTime(29 * MIN));
  expect(result.current.showWarning).toBe(true);
  act(() => result.current.staySignedIn());
  expect(result.current.showWarning).toBe(false);
  act(() => jest.advanceTimersByTime(29 * MIN));
  expect(onTimeout).not.toHaveBeenCalled();
});

test("activity in another tab restarts this tab's clock", () => {
  const onTimeout = jest.fn();
  renderHook(() => useIdleTimer({ onTimeout }));
  act(() => jest.advanceTimersByTime(25 * MIN));
  act(() => {
    window.dispatchEvent(
      new StorageEvent("storage", { key: "dm_last_activity", newValue: "1" }),
    );
  });
  act(() => jest.advanceTimersByTime(25 * MIN));
  expect(onTimeout).not.toHaveBeenCalled();
});

test("activity here is shared with other tabs", () => {
  localStorage.removeItem("dm_last_activity");
  renderHook(() => useIdleTimer({ onTimeout: jest.fn() }));
  act(() => {
    window.dispatchEvent(new Event("click"));
  });
  expect(localStorage.getItem("dm_last_activity")).not.toBeNull();
});

test("unmounting (e.g. after logout) stops all timers", () => {
  const onTimeout = jest.fn();
  const { unmount } = renderHook(() => useIdleTimer({ onTimeout }));
  unmount();
  act(() => jest.advanceTimersByTime(IDLE_SIGNOUT_AFTER_MS * 2));
  expect(onTimeout).not.toHaveBeenCalled();
});
