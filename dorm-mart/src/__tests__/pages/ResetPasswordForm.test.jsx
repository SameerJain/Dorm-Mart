import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import ResetPasswordForm from "../../pages/ResetPassword/ResetPasswordForm";

jest.mock("react-router-dom", () => {
  global.TextEncoder ??= jest.requireActual("util").TextEncoder;
  return jest.requireActual("react-router-dom");
});
const { HashRouter, Routes, Route } = require("react-router-dom");

afterEach(() => jest.restoreAllMocks());

test("the reset link leaves history but the form can still submit it once", async () => {
  const token = "a".repeat(64);
  const request = jest.spyOn(global, "fetch").mockResolvedValue({
    json: async () => ({ success: true, valid: true }),
  });
  window.history.replaceState(null, "", `#/reset-password?uid=3&token=${token}`);
  const entries = window.history.length;
  render(
    <HashRouter>
      <Routes>
        <Route path="/reset-password" element={<ResetPasswordForm />} />
        <Route path="/login" element={<p>Sign in</p>} />
      </Routes>
    </HashRouter>,
  );
  const submit = await screen.findByRole("button", { name: "Reset Password" });
  await waitFor(() => expect(submit).toBeEnabled());
  expect(window.location.hash).toBe("#/reset-password");
  expect(window.history.length).toBe(entries);
  expect(JSON.stringify(window.history.state)).not.toContain(token);
  for (const field of ["New Password", "Re-enter New Password"]) {
    fireEvent.change(screen.getByLabelText(field), { target: { value: "TestOnly42!" } });
  }
  fireEvent.click(submit);
  expect(await screen.findByText("Sign in")).toBeInTheDocument();
  expect(request).toHaveBeenCalledTimes(2);
  expect(JSON.parse(request.mock.calls[1][1].body)).toMatchObject({ uid: 3, token });
});
