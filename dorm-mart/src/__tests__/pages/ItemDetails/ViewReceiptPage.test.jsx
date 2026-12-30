import { render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { useLocation } from "react-router-dom";
import PaymentSystemMessageCard from "../../../pages/Chat/components/PaymentSystemMessageCard";
import ViewReceiptPage from "../../../pages/ItemDetails/ViewReceiptPage";

jest.mock("react-router-dom", () => ({
  useNavigate: () => () => {}, useParams: () => ({}), useLocation: jest.fn(),
}), { virtual: true });

test("View receipt in a payment message opens that purchase's receipt", async () => {
  const { unmount } = render(<PaymentSystemMessageCard message={{ metadata: {
    type: "payment_completed", confirm_request_id: 31, inventory_product_id: 7, payment_amount_cents: 500,
  } }} />);
  const href = screen.getByRole("link", { name: "View receipt" }).getAttribute("href");
  unmount();

  useLocation.mockReturnValue({ search: href.slice(href.indexOf("?")), state: null });
  global.fetch = jest.fn(async () => new Response(JSON.stringify({ success: true, data: {
    product: { product_id: 7, title: "Paid desk", listing_price: 5, seller_id: 1 }, receipt: { final_price: 5 },
  } }), { headers: { "Content-Type": "application/json" } }));
  render(<ViewReceiptPage />);

  expect((await screen.findAllByText("Paid desk")).length).toBeGreaterThan(0);
  const receiptUrl = fetch.mock.calls.map(([url]) => String(url)).find((url) => url.includes("view_receipt.php"));
  const query = new URLSearchParams(receiptUrl.split("?")[1]);
  expect(query.get("product_id")).toBe("7");
  // A listing can be sold again, so the receipt has to be this purchase's and not the newest one.
  expect(query.get("confirm_request_id")).toBe("31");
});
