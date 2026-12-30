import { useState } from "react";
import { fireEvent, render, screen } from "@testing-library/react";
import ScheduleDateTimeFields from "../../../pages/ScheduledPurchases/components/ScheduleDateTimeFields";

function Fields() {
  const [year, setYear] = useState("");
  const [month, setMonth] = useState("");
  const [day, setDay] = useState("");
  const noop = () => {};
  return (
    <ScheduleDateTimeFields
      meetingYear={year} meetingMonth={month} meetingDay={day}
      meetingHour="" meetingMinute="" meetingAmPm=""
      setMeetingYear={setYear} setMeetingMonth={setMonth} setMeetingDay={setDay}
      setMeetingHour={noop} setMeetingMinute={noop} setMeetingAmPm={noop} setDateTimeError={noop}
    />
  );
}

const options = (label) => [...screen.getByLabelText(label).options].map((option) => option.text);

describe("ScheduleDateTimeFields near the end of the year", () => {
  beforeEach(() => jest.useFakeTimers().setSystemTime(new Date(2026, 11, 30, 12)));
  afterEach(() => jest.useRealTimers());

  test("offers next year's months before a year is picked, and fills the year in", () => {
    render(<Fields />);
    expect(options("Month")).toEqual(["Month", "December", "January", "February", "March"]);

    fireEvent.change(screen.getByLabelText("Month"), { target: { value: "01" } });
    expect(screen.getByLabelText("Year").value).toBe("2027");
    expect(options("Day")).toHaveLength(32);
  });

  test("picking this year's month keeps this year and its remaining days", () => {
    render(<Fields />);
    fireEvent.change(screen.getByLabelText("Month"), { target: { value: "12" } });
    expect(screen.getByLabelText("Year").value).toBe("2026");
    expect(options("Day")).toEqual(["Day", "30", "31"]);
  });
});
