/** Card gaps for #127/#161/#163/#164/#227/#143: static label guards. */
import fs from "fs";
import path from "path";

function read(p) {
  return fs.readFileSync(path.join(__dirname, "..", "..", p), "utf8");
}

describe("card gaps static labels", () => {
  test("buyer reviews empty message and heading", () => {
    const s = read("src/pages/Settings/BuyerReviewsPage.jsx");
    expect(s).toMatch("How Sellers Rated You");
    expect(s).toMatch("No seller ratings yet");
  });
  test("notifications clear-all and deleted-listing text", () => {
    const s = read("src/pages/Notification/NotificationPage.jsx");
    expect(s).toMatch("Clear All");
    expect(s).toMatch("This listing is no longer available.");
  });
  test("for-you tabs exist", () => {
    const s = read("src/pages/Home/components/HomeFeedTabs.jsx");
    expect(s).toMatch("For You");
    expect(s).toMatch("Explore More");
  });
  test("promotional frequency options", () => {
    const s = read("src/pages/Settings/UserPreferences.jsx");
    expect(s).toMatch("Promotional email frequency");
    expect(s).toMatch('value="weekly"');
  });
  test("safety page heading", () => {
    const s = read("src/pages/Legal/SafetySummaryPage.jsx");
    expect(s).toMatch("Safety at Dorm Mart");
  });
  test("about-us route and cards", () => {
    const layout = read("src/pages/Settings/SettingsLayout.jsx");
    const about = read("src/pages/Settings/AboutUs.jsx");
    expect(layout).toMatch("about-us");
    expect(about).toMatch("Sameer Jain");
  });
});
