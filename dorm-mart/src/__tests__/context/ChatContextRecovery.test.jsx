import { useContext } from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { ChatContext, ChatProvider } from "../../context/ChatContext";
import { fetchConversations, fetchMe } from "../../context/chatContextUtils";

jest.mock("react-router-dom", () => ({
  useLocation: () => ({ pathname: "/app/listings", search: "", state: null }),
}));
jest.mock("../../context/chatContextUtils", () => ({
  ...jest.requireActual("../../context/chatContextUtils"),
  fetchConversations: jest.fn(),
  fetchMe: jest.fn(),
  envBool: () => false,
}));

function ConversationList() {
  const { convError, conversations, refreshConversations } = useContext(ChatContext);
  return (
    <>
      {convError ? <p role="alert">Unable to load chats</p> : conversations.map((conversation) => (
        <p key={conversation.conv_id}>{conversation.receiverName}</p>
      ))}
      <button type="button" onClick={refreshConversations}>Try again</button>
    </>
  );
}

beforeEach(() => jest.clearAllMocks());

test("retry recovers the signed-in user when the first profile request failed", async () => {
  fetchMe.mockRejectedValueOnce(new Error("offline")).mockResolvedValueOnce({ user_id: 2 });
  fetchConversations.mockResolvedValueOnce({
    success: true,
    conversations: [{ conv_id: 8, user1_id: 1, user2_id: 2, user1_fname: "Buyer" }],
  });

  render(<ChatProvider><ConversationList /></ChatProvider>);
  expect(await screen.findByRole("alert")).toBeInTheDocument();
  fireEvent.click(screen.getByRole("button", { name: "Try again" }));
  expect(await screen.findByText("Buyer")).toBeInTheDocument();
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  expect(fetchMe).toHaveBeenCalledTimes(2);
});

test("a successful retry replaces the conversation error with the loaded list", async () => {
  fetchMe.mockResolvedValue({ user_id: 1 });
  fetchConversations
    .mockRejectedValueOnce(new Error("offline"))
    .mockRejectedValueOnce(new Error("still offline"))
    .mockResolvedValueOnce({
      success: true,
      conversations: [{ conv_id: 3, user1_id: 1, user2_id: 2, user2_fname: "Seller" }],
    });

  render(<ChatProvider><ConversationList /></ChatProvider>);
  expect(await screen.findByRole("alert")).toHaveTextContent("Unable to load chats");
  fireEvent.click(screen.getByRole("button", { name: "Try again" }));
  await waitFor(() => expect(fetchConversations).toHaveBeenCalledTimes(2));
  expect(screen.getByRole("alert")).toBeInTheDocument();
  fireEvent.click(screen.getByRole("button", { name: "Try again" }));
  expect(await screen.findByText("Seller")).toBeInTheDocument();
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
});
