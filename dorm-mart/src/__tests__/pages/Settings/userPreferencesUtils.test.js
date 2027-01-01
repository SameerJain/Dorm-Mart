import * as fc from "fast-check";
import { preferenceChanges } from "../../../pages/Settings/userPreferencesUtils";

describe("preferenceChanges", () => {
  const saved = {
    promoFrequency: "weekly",
    interests: ["Books", "Electronics"],
  };

  it("returns null when nothing changed", () => {
    expect(preferenceChanges(saved, { ...saved, interests: ["Books", "Electronics"] })).toBeNull();
  });

  it("sends the page's fields once any of them changed", () => {
    expect(preferenceChanges(saved, { ...saved, promoFrequency: "daily" })).toEqual({
      promoFrequency: "daily",
      promoEmails: true,
      interests: ["Books", "Electronics"],
    });
  });

  it("sends a change to interests alone, including a reorder", () => {
    expect(preferenceChanges(saved, { ...saved, interests: ["Books"] })).toMatchObject({
      interests: ["Books"],
    });
    expect(
      preferenceChanges(saved, { ...saved, interests: ["Electronics", "Books"] }),
    ).toMatchObject({ interests: ["Electronics", "Books"] });
    // Same length and first item, different second item.
    expect(
      preferenceChanges(saved, { ...saved, interests: ["Books", "Furniture"] }),
    ).toMatchObject({ interests: ["Books", "Furniture"] });
  });

  it("never includes theme, which the theme hook saves on its own", () => {
    const changes = preferenceChanges(saved, { ...saved, promoFrequency: "off", theme: "dark" });
    expect(changes).not.toHaveProperty("theme");
    expect(changes).toMatchObject({ promoFrequency: "off", promoEmails: false });
  });

  it("returns null before preferences have loaded", () => {
    expect(preferenceChanges(null, saved)).toBeNull();
  });
});

// The page once wrote the theme along with its own fields, and the endpoint
// saved whatever it received. These hold for every pair of preference records.
describe("preferenceChanges properties", () => {
  const preferences = fc.record({
    promoFrequency: fc.constantFrom("off", "daily", "weekly"),
    interests: fc.array(fc.string()),
  });

  it("never sends theme, whatever the saved and current themes are", async () => {
    await fc.assert(
      fc.property(
        preferences,
        preferences,
        fc.string(),
        fc.string(),
        (saved, current, savedTheme, currentTheme) => {
          const changes = preferenceChanges(
            { ...saved, theme: savedTheme },
            { ...current, theme: currentTheme },
          );
          if (changes !== null) {
            expect(changes).not.toHaveProperty("theme");
            expect(changes.promoEmails).toBe(changes.promoFrequency !== "off");
            expect(changes.interests).toEqual(current.interests);
          }
        },
      ),
    );
  });

  it("is null exactly when neither owned field changed, including a reorder", async () => {
    await fc.assert(
      fc.property(preferences, preferences, (saved, current) => {
        const unchanged =
          saved.promoFrequency === current.promoFrequency &&
          saved.interests.length === current.interests.length &&
          saved.interests.every((item, index) => item === current.interests[index]);
        expect(preferenceChanges(saved, current) === null).toBe(unchanged);
      }),
    );
  });
});
