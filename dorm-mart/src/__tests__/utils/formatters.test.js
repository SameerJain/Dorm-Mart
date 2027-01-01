import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import path from "node:path";
import * as fc from "fast-check";
import {
  coerceBoolean,
  coerceNumber,
  compareDateAsc,
  compareDateDesc,
  dateTimestamp,
  formatCurrency,
  formatDate,
  formatDateTime,
  humanizeStatus,
  parseDateValue,
  parseListField,
} from "../../utils/formatters";

describe("parseListField", () => {
  test("arrays and JSON arrays are kept, minus empty entries", () => {
    expect(parseListField(["a", "", null, "b", 0, undefined])).toEqual(["a", "b"]);
    expect(parseListField('["a","",null,"b"]')).toEqual(["a", "b"]);
    expect(parseListField("[]")).toEqual([]);
  });

  test("anything else that is a string is split on commas, trimmed, without blanks", () => {
    expect(parseListField("a, b ,, c ")).toEqual(["a", "b", "c"]);
    expect(parseListField("solo")).toEqual(["solo"]);
    expect(parseListField("")).toEqual([]);
    expect(parseListField(" , ")).toEqual([]);
    // JSON that is not a list is text, not data.
    expect(parseListField('{"a":1}')).toEqual(['{"a":1}']);
    expect(parseListField("123")).toEqual(["123"]);
    expect(parseListField("[bad, json")).toEqual(["[bad", "json"]);
  });

  test("non-strings that are not arrays give an empty list", () => {
    for (const value of [null, undefined, 5, {}, true]) {
      expect(parseListField(value)).toEqual([]);
    }
  });
});

describe("coerceNumber", () => {
  test.each([
    [12, 12],
    [0, 0],
    [-3.5, -3.5],
    ["12", 12],
    ["0", 0],
    ["+12", 12],
    ["-12.5", -12.5],
    ["$12", 12],
    ["-$12", -12],
    ["$1,234.50", 1234.5],
    ["1,234,567", 1234567],
    ["  7  ", 7],
    [".5", 0.5],
    ["12.", null],
  ])("%p becomes %p", (input, expected) => {
    expect(coerceNumber(input)).toBe(expected);
  });

  test.each([
    null,
    undefined,
    "",
    "   ",
    "abc",
    "12abc",
    "abc12",
    "$",
    "1,23",
    "12,34",
    "1,2345",
    "1e3",
    "1 2",
    "--5",
    "$$5",
    "12 dollars",
    NaN,
    Infinity,
    -Infinity,
    true,
    {},
    [],
  ])("%p is rejected", (input) => {
    expect(coerceNumber(input)).toBeNull();
  });

  test("a huge digit string that overflows is rejected", () => {
    expect(coerceNumber("9".repeat(400))).toBeNull();
  });
});

describe("coerceBoolean", () => {
  test.each([true, "1", "true", "TRUE", " yes ", "Y", "completed", "success", "Successful", 1, 2, -1])(
    "%p is true",
    (value) => {
      expect(coerceBoolean(value)).toBe(true);
    },
  );

  test.each([false, "0", "false", "No", "n", "FAILED", 0])("%p is false", (value) => {
    expect(coerceBoolean(value)).toBe(false);
  });

  test.each(["", "   ", "maybe", "2", "truthy", null, undefined, {}, []])("%p is undecided (null)", (value) => {
    expect(coerceBoolean(value)).toBeNull();
  });
});

describe("parseDateValue", () => {
  test("passes a valid Date through and rejects an invalid one", () => {
    const date = new Date(2026, 0, 15);
    expect(parseDateValue(date)).toBe(date);
    expect(parseDateValue(new Date("bad"))).toBeNull();
  });

  test("numbers are milliseconds, including zero", () => {
    expect(parseDateValue(1700000000000).getTime()).toBe(1700000000000);
    expect(parseDateValue(0).getTime()).toBe(0);
    expect(parseDateValue(NaN)).toBeNull();
    expect(parseDateValue(Infinity)).toBeNull();
    expect(parseDateValue(8.64e15 + 1)).toBeNull();
  });

  test("strings: ISO, space-separated, and zone-less forms", () => {
    expect(parseDateValue("2026-01-15T12:00:00Z").getTime()).toBe(Date.UTC(2026, 0, 15, 12));
    expect(parseDateValue(" 2026-01-15T12:00:00Z ").getTime()).toBe(Date.UTC(2026, 0, 15, 12));
    // A space between date and time is how MySQL writes one, and the database is in UTC.
    expect(parseDateValue("2026-01-15 12:30:00").getTime()).toBe(Date.UTC(2026, 0, 15, 12, 30));
    expect(parseDateValue("2026-01-15 12:30:00.5").getTime()).toBe(Date.UTC(2026, 0, 15, 12, 30, 0, 500));
    expect(parseDateValue("2026-01-15T12:30:00").getTime()).toBe(new Date(2026, 0, 15, 12, 30).getTime());
  });

  test("a day with no time stays on that day in every time zone", () => {
    expect(parseDateValue("2026-01-15").getTime()).toBe(new Date(2026, 0, 15).getTime());
  });

  test("only the first space becomes a T", () => {
    expect(parseDateValue("2026-01-15 12:30:00 extra")).toBeNull();
  });

  test("everything else is null", () => {
    for (const value of ["", "   ", "not-a-date", null, undefined, false, {}, []]) {
      expect(parseDateValue(value)).toBeNull();
    }
  });
});

describe("dateTimestamp and the comparators", () => {
  test("timestamp, or the fallback for anything unreadable", () => {
    expect(dateTimestamp("2026-01-15T12:00:00Z")).toBe(Date.UTC(2026, 0, 15, 12));
    expect(dateTimestamp("bad")).toBeNull();
    expect(dateTimestamp("bad", 7)).toBe(7);
    expect(dateTimestamp(0, 7)).toBe(0);
    expect(dateTimestamp(null, 0)).toBe(0);
  });

});

describe("formatDate and formatDateTime", () => {
  // Zone-less strings are read as local time, so these hold in any time zone.
  test("dates show the month, day and year written", () => {
    const text = formatDate("2026-01-15 12:00:00");
    expect(text).toContain("Jan");
    expect(text).toContain("15");
    expect(text).toContain("2026");
    expect(text).not.toMatch(/12|PM|AM/);
  });

  test("date-times add a 12-hour clock", () => {
    const text = formatDateTime("2026-01-15 13:05:00");
    expect(text).toContain("Jan");
    expect(text).toContain("15");
    expect(text).toContain("2026");
    expect(text).toMatch(/1:05\s?PM/i);
    expect(formatDateTime("2026-01-15 00:07:00")).toMatch(/12:07\s?AM/i);
  });

  test("unreadable values are shown as written, and an invalid Date as blank", () => {
    expect(formatDate("soon")).toBe("soon");
    expect(formatDateTime("soon")).toBe("soon");
    expect(formatDate(null)).toBe("null");
    expect(formatDate(undefined)).toBe("undefined");
    expect(formatDateTime("")).toBe("");
    expect(formatDate(new Date("bad"))).toBe("");
    expect(formatDateTime(new Date("bad"))).toBe("");
  });

  test("a formatting failure falls back to the raw value", () => {
    const spy = jest.spyOn(Date.prototype, "toLocaleDateString").mockImplementation(() => {
      throw new RangeError("bad locale");
    });
    const spyTime = jest.spyOn(Date.prototype, "toLocaleString").mockImplementation(() => {
      throw new RangeError("bad locale");
    });
    try {
      expect(formatDate("2026-01-15 12:00:00")).toBe("2026-01-15 12:00:00");
      expect(formatDateTime("2026-01-15 12:00:00")).toBe("2026-01-15 12:00:00");
    } finally {
      spy.mockRestore();
      spyTime.mockRestore();
    }
  });
});

describe("formatCurrency", () => {
  test("US dollars with two decimals and thousands separators", () => {
    expect(formatCurrency(12)).toBe("$12.00");
    expect(formatCurrency("12.5")).toBe("$12.50");
    expect(formatCurrency(0)).toBe("$0.00");
    expect(formatCurrency(1234567.891)).toBe("$1,234,567.89");
    expect(formatCurrency(-5)).toBe("-$5.00");
  });

  test("empty and non-numeric values give null", () => {
    for (const value of [null, undefined, "", "abc", NaN]) {
      expect(formatCurrency(value)).toBeNull();
    }
  });
});

describe("humanizeStatus", () => {
  test("underscores and hyphens become spaces and each word is capitalised", () => {
    expect(humanizeStatus("in_progress")).toBe("In Progress");
    expect(humanizeStatus("needs-response")).toBe("Needs Response");
    expect(humanizeStatus("a__b--c")).toBe("A B C");
    expect(humanizeStatus("  padded_value  ")).toBe("Padded Value");
    expect(humanizeStatus("ALREADY_UPPER")).toBe("ALREADY UPPER");
    expect(humanizeStatus("sold")).toBe("Sold");
  });

  test("zero is a value; other empty input gives an empty string", () => {
    expect(humanizeStatus(0)).toBe("0");
    expect(humanizeStatus(7)).toBe("7");
    for (const value of ["", "   ", "___", "-", null, undefined, false]) {
      expect(humanizeStatus(value)).toBe("");
    }
  });
});

// Property checks for the coercion bugs that shipped: prose was mined for
// digits, and an overflowing digit string became Infinity. These hold over
// every input, not just the examples above.
describe("coerceNumber properties", () => {
  test("a finite number passes through unchanged", async () => {
    await fc.assert(
      fc.property(fc.double({ noNaN: true, noDefaultInfinity: true }), (value) => {
        expect(coerceNumber(value)).toBe(value);
      }),
    );
  });

  test("a money-shaped value followed by a currency word is never mined for digits", async () => {
    const money = fc.constantFrom("", "0", "12", "1,234.50", "$9.99", "-3.25");
    await fc.assert(
      fc.property(fc.string(), money, (surrounding, amount) => {
        expect(coerceNumber(`${surrounding}${amount} dollars`)).toBeNull();
        expect(coerceNumber(`about ${amount}${surrounding}`)).toBeNull();
      }),
    );
  });

  test("a digit string too large for a double is rejected instead of becoming Infinity", async () => {
    await fc.assert(
      fc.property(fc.integer({ min: 309, max: 2000 }), (length) => {
        expect(coerceNumber("9".repeat(length))).toBeNull();
      }),
    );
  });

  test("grouping commas and a leading $ never change the value", async () => {
    await fc.assert(
      fc.property(
        fc.integer({ min: 0, max: 9_999_999 }),
        fc.integer({ min: 0, max: 99 }),
        (whole, cents) => {
          const decimals = String(cents).padStart(2, "0");
          const grouped = `${whole.toLocaleString("en-US")}.${decimals}`;
          const plain = `${whole}.${decimals}`;
          expect(coerceNumber(grouped)).toBe(Number(plain));
          expect(coerceNumber(`$${grouped}`)).toBe(Number(plain));
        },
      ),
    );
  });
});

describe("parseDateValue properties", () => {
  test("never returns an Invalid Date, whatever it is given", async () => {
    await fc.assert(
      fc.property(fc.anything(), (value) => {
        const parsed = parseDateValue(value);
        if (parsed !== null) {
          expect(parsed).toBeInstanceOf(Date);
          expect(Number.isFinite(parsed.getTime())).toBe(true);
        }
      }),
    );
  });

  test("a timestamp is either a real point in time or the caller's fallback", async () => {
    await fc.assert(
      fc.property(fc.oneof(fc.string(), fc.double({ noNaN: true })), (value) => {
        const timestamp = dateTimestamp(value);
        const parsed = parseDateValue(value);
        if (timestamp === null) {
          expect(parsed).toBeNull();
        } else {
          expect(parsed).not.toBeNull();
          expect(timestamp).toBe(parsed.getTime());
        }
      }),
    );
  });
});

describe("parseListField properties", () => {
  test("an array keeps its order and drops only empty entries", async () => {
    await fc.assert(
      fc.property(fc.array(fc.string()), (items) => {
        expect(parseListField(items)).toEqual(items.filter(Boolean));
      }),
    );
  });

  test("a comma-separated line splits into the same trimmed, non-empty entries", async () => {
    // Brackets and quotes are left out so the text cannot also be JSON.
    const entry = fc.string({ minLength: 1 }).filter((text) => !/[,[\]"]/.test(text));
    await fc.assert(
      fc.property(fc.array(entry), (items) => {
        const expected = items.map((item) => item.trim()).filter(Boolean);
        expect(parseListField(items.join(","))).toEqual(expected);
      }),
    );
  });
});

test.each(["America/New_York", "UTC", "Asia/Tokyo"])("a date without a time shows as that same day in %s", (zone) => {
  // Jest pins its own time zone, so this runs the module in a process that has another one.
  const source = readFileSync(path.join(__dirname, "../../utils/formatters.js"), "utf8");
  const day = execFileSync(process.execPath, ["--input-type=module"], {
    input: `${source}\nconsole.log(parseDateValue("2026-12-28").toDateString());`,
    env: { ...process.env, TZ: zone },
    encoding: "utf8",
  });
  expect(day.trim()).toBe("Mon Dec 28 2026");
});
