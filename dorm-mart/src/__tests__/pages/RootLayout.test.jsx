import { act, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { createMemoryRouter, RouterProvider } from "react-router-dom";
import RootLayout from "../../pages/RootLayout";
import { fetchConversations } from "../../context/chatContextUtils";

jest.mock("react-router-dom", () => {
  global.TextEncoder ??= jest.requireActual("util").TextEncoder;
  return jest.requireActual("react-router-dom");
});
jest.mock("../../components/MainNav/MainNav", () => () => null);
jest.mock("../../components/IdleTimeoutWatcher.jsx", () => () => null);
jest.mock("../../pages/FAQ/FAQModal.jsx", () => () => null);

const reply = (status, body = {}) => ({
  ok: status < 400,
  status,
  json: async () => body,
});

async function openApp() {
  const router = createMemoryRouter(
    [
      { path: "/login", element: <p>Login page</p> },
      {
        path: "/app",
        element: <RootLayout />,
        children: [
          { index: true, element: <p>Home page</p> },
          { path: "settings", element: <p>Settings page</p> },
        ],
      },
    ],
    { initialEntries: ["/app"] },
  );
  render(<RouterProvider router={router} />);
  await screen.findByText("Home page");
  return router;
}

describe("RootLayout after the session ends somewhere else", () => {
  beforeEach(() => {
    window.scrollTo = jest.fn();
    global.fetch = jest.fn(async () => reply(200, { user_id: 7 }));
  });

  test("opening another page goes to login", async () => {
    const router = await openApp();
    global.fetch.mockImplementation(async () => reply(401));
    await act(() => router.navigate("/app/settings"));
    expect(await screen.findByText("Login page")).toBeInTheDocument();
    expect(router.state.location.state).toEqual({ from: "/app/settings" });
  });

  test("a background check that gets a 401 goes to login", async () => {
    await openApp();
    global.fetch.mockImplementation(async () => reply(401));
    await act(async () => {
      await fetchConversations().catch(() => {});
    });
    expect(await screen.findByText("Login page")).toBeInTheDocument();
  });

  test("a remembered user stays when the server signs them back in", async () => {
    await openApp();
    global.fetch.mockImplementation(async (url) =>
      String(url).includes("me.php") ? reply(200, { user_id: 7 }) : reply(401),
    );
    await act(async () => {
      await fetchConversations().catch(() => {});
    });
    expect(screen.getByText("Home page")).toBeInTheDocument();
  });

  test.each([
    ["no connection", async () => { throw new TypeError("Failed to fetch"); }],
    ["a server error", async () => reply(500)],
  ])("%s leaves the page open", async (_name, answer) => {
    const router = await openApp();
    global.fetch.mockClear();
    global.fetch.mockImplementation(answer);
    await act(() => router.navigate("/app/settings"));
    await waitFor(() => expect(global.fetch).toHaveBeenCalled());
    expect(screen.getByText("Settings page")).toBeInTheDocument();
  });
});

test("a signed-out visitor goes to login, which remembers the page", async () => {
  global.fetch = jest.fn(async () => reply(401));
  const router = createMemoryRouter(
    [
      { path: "/login", element: <p>Login page</p> },
      { path: "/app/viewProduct/:id", element: <RootLayout /> },
    ],
    { initialEntries: ["/app/viewProduct/5?tab=photos"] },
  );
  render(<RouterProvider router={router} />);
  expect(await screen.findByText("Login page")).toBeInTheDocument();
  expect(router.state.location.state).toEqual({ from: "/app/viewProduct/5?tab=photos" });
});
