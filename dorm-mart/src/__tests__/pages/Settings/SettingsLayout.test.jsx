import { fireEvent, render, screen } from "@testing-library/react";
import SettingsLayout from "../../../pages/Settings/SettingsLayout";

jest.mock("react-router-dom", () => ({
  NavLink: ({ to, children }) => <a href={to}>{children}</a>,
  useNavigate: () => jest.fn(),
}));

test("the phone settings menu cannot take focus while it is closed", () => {
  window.scrollTo = jest.fn();
  render(<SettingsLayout />);
  const close = screen.getByLabelText("Close settings menu");
  expect(close.closest("[inert]")).not.toBeNull();

  fireEvent.click(screen.getByRole("button", { name: "Settings", expanded: false }));
  expect(close.closest("[inert]")).toBeNull();

  fireEvent.click(close);
  expect(close.closest("[inert]")).not.toBeNull();
});
