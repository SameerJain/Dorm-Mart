import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import MessageList from "../../../../pages/Chat/components/MessageList";

jest.mock("react-router-dom", () => ({ useNavigate: () => jest.fn() }));

beforeEach(() => jest.spyOn(window, "scrollTo").mockImplementation(() => {}));
afterEach(() => jest.restoreAllMocks());

const message = { message_id: 9, sender: "me", content: "Is this still for sale?", ts: 1767300000000 };

const chat = (itemDeleted) => (
  <MessageList
    activeConvId={1}
    activeConversation={{ item_deleted: itemDeleted }}
    chatByConvError={{}}
    conversations={[{}]}
    filteredMessages={[message]}
    messages={[message]}
    messagesByConv={{ 1: [message] }}
    deleteMessage={jest.fn()}
  />
);

test.each([
  ["an open chat offers Edit and Delete on your last message", 0, 1],
  ["a closed chat offers neither", 1, 0],
])("%s", (_name, itemDeleted, offered) => {
  render(chat(itemDeleted));
  expect(screen.getByText(message.content)).toBeInTheDocument();
  fireEvent.contextMenu(screen.getByText(message.content));
  for (const name of [/edit/i, /delete/i]) {
    expect(screen.queryAllByRole("menuitem", { name })).toHaveLength(offered);
  }
});

test("the delete question closes if the chat closes while it is open", () => {
  const { rerender } = render(chat(0));
  fireEvent.contextMenu(screen.getByText(message.content));
  fireEvent.click(screen.getByRole("menuitem", { name: /delete/i }));
  expect(screen.getByText("Delete message?")).toBeInTheDocument();

  rerender(chat(1));
  expect(screen.queryByText("Delete message?")).not.toBeInTheDocument();
});
