import { act, fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import ForgotPasswordPage from "../../pages/ForgotPasswordPage";

jest.mock("react-router-dom", () => {
  global.TextEncoder ??= jest.requireActual("util").TextEncoder;
  return jest.requireActual("react-router-dom");
});
const { MemoryRouter, Route, Routes } = require("react-router-dom");
jest.mock("../../hooks/useEmailPolicy", () => ({
  useEmailPolicy: () => ({ allowAllEmails: false, emailPolicyLoading: false }),
}));

const realFetch = global.fetch;
afterEach(() => { global.fetch = realFetch; });

test.each([
  ["stays on the login page if the user left before the reply", true, "Login page"],
  ["shows the confirmation when the user waited", false, "Check your email"],
])("%s", async (_name, leaves, expected) => {
  let reply;
  global.fetch = jest.fn(() => new Promise((resolve) => { reply = resolve; }));
  render(
    <MemoryRouter initialEntries={["/forgot-password"]}>
      <Routes>
        <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        <Route path="/forgot-password/confirmation" element={<p>Check your email</p>} />
        <Route path="/login" element={<p>Login page</p>} />
      </Routes>
    </MemoryRouter>,
  );
  fireEvent.change(screen.getByLabelText(/email/i), { target: { value: "a@buffalo.edu" } });
  await act(async () => { fireEvent.click(screen.getByRole("button", { name: /send password reset/i })); });
  if (leaves) fireEvent.click(screen.getByRole("button", { name: /go to login/i }));
  await act(async () => reply({ ok: true, json: async () => ({ success: true }) }));

  expect(screen.getByText(expected)).toBeInTheDocument();
});

test("shows the wait time when there were too many requests", async () => {
  const error = "Too many reset requests. Please try again in 3 minutes.";
  global.fetch = jest.fn(async () => ({ ok: false, status: 429, json: async () => ({ success: false, error }) }));
  render(<MemoryRouter><ForgotPasswordPage /></MemoryRouter>);
  fireEvent.change(screen.getByLabelText(/email/i), { target: { value: "a@buffalo.edu" } });
  fireEvent.click(screen.getByRole("button", { name: /send password reset/i }));

  expect(await screen.findByText(error)).toBeInTheDocument();
});
