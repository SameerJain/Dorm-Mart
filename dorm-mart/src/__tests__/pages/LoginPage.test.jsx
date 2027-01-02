import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import LoginPage from "../../pages/LoginPage";

const mockNavigate = jest.fn();
let mockLocation = { state: null };
jest.mock("react-router-dom", () => ({
  useLocation: () => mockLocation,
  useNavigate: () => mockNavigate,
  useSearchParams: () => [new URLSearchParams()],
}));
jest.mock("../../hooks/useEmailPolicy", () => ({
  useEmailPolicy: () => ({ allowAllEmails: true, emailPolicyLoading: false }),
}));

test("does not replace the email field value with pasted text", () => {
  render(<LoginPage />);

  const emailInput = screen.getByRole("textbox");
  fireEvent.change(emailInput, { target: { value: "sameer" } });

  fireEvent.paste(emailInput, {
    clipboardData: { getData: () => "@buffalo.edu" },
  });

  expect(emailInput).toHaveProperty("value", "sameer");
});

test("labels the sign-in fields for assistive technology", () => {
  render(<LoginPage />);
  expect(screen.getByLabelText("University Email Address")).toHaveProperty("type", "email");
  expect(screen.getByLabelText("Password")).toHaveProperty("type", "password");
});

test("lets the user leave the verification-code step", async () => {
  jest.spyOn(global, "fetch").mockResolvedValue({
    ok: true,
    json: async () => ({ ok: true, requires_two_factor: true, email: "s***@buffalo.edu" }),
  });
  render(<LoginPage />);

  fireEvent.change(screen.getByLabelText("University Email Address"), {
    target: { value: "sameer@buffalo.edu" },
  });
  fireEvent.change(screen.getByLabelText("Password"), { target: { value: "Password1!" } });
  fireEvent.click(screen.getByRole("button", { name: "Login" }));

  expect(await screen.findByLabelText("Verification code")).toBeInTheDocument();
  fireEvent.click(screen.getByRole("button", { name: /sign in again or use a different account/i }));

  expect(screen.getByLabelText("University Email Address")).toBeInTheDocument();
  expect(screen.queryByLabelText("Verification code")).toBeNull();
  global.fetch.mockRestore();
});

test.each([
  ["the page the user was sent here from", "student", "/app/viewProduct/5", "/app/viewProduct/5"],
  ["home when there was no page", "student", undefined, "/app"],
  ["moderation when a moderator only opened the app", "moderator", "/app", "/app/moderation"],
])("login opens %s", async (_name, role, from, expected) => {
  mockLocation = { state: from ? { from } : null };
  jest.spyOn(global, "fetch").mockResolvedValue({ ok: true, json: async () => ({ ok: true, role }) });
  render(<LoginPage />);

  fireEvent.change(screen.getByLabelText("University Email Address"), {
    target: { value: "sameer@buffalo.edu" },
  });
  fireEvent.change(screen.getByLabelText("Password"), { target: { value: "Password1!" } });
  fireEvent.click(screen.getByRole("button", { name: "Login" }));

  await waitFor(() => expect(mockNavigate).toHaveBeenLastCalledWith(expected));
  global.fetch.mockRestore();
});
