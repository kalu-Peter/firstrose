import type { ReactNode } from "react";
import { today } from "./shared";

export interface Range {
  start: string;
  end: string; // inclusive
}

/**
 * Month grid (Monday first) with click-to-select ranges:
 * first click = start, second click = end, third click starts over.
 */
export function MonthCalendar({ month, range, onRangeChange, renderDay, dayClass }: {
  month: string; // YYYY-MM
  range: Range | null;
  onRangeChange: (r: Range | null) => void;
  renderDay: (date: string) => ReactNode;
  /** Background/border classes for an unselected day. */
  dayClass: (date: string) => string;
}) {
  const [y, m] = month.split("-").map(Number);
  const total = new Date(y, m, 0).getDate();
  const lead = (new Date(y, m - 1, 1).getDay() + 6) % 7; // Monday-first offset
  const t = today();

  // A single click (start === end) is still a valid 1-night range
  const lo = range ? (range.start < range.end ? range.start : range.end) : null;
  const hi = range ? (range.start < range.end ? range.end : range.start) : null;

  function click(date: string) {
    if (!range || range.start !== range.end) onRangeChange({ start: date, end: date });
    else onRangeChange(date < range.start ? { start: date, end: range.start } : { start: range.start, end: date });
  }

  return (
    <div>
      <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
        {["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"].map((d) => (
          <div key={d} className="pb-1 text-center text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
            {d}
          </div>
        ))}
        {Array.from({ length: lead }, (_, i) => <div key={`l${i}`} />)}
        {Array.from({ length: total }, (_, i) => {
          const date = `${month}-${String(i + 1).padStart(2, "0")}`;
          const selected = lo !== null && hi !== null && date >= lo && date <= hi;
          const edge = date === lo || date === hi;
          return (
            <button
              key={date}
              type="button"
              onClick={() => click(date)}
              className={[
                "relative flex min-h-14 flex-col items-start rounded-lg border p-1.5 text-left text-xs transition sm:min-h-[4.5rem] sm:p-2",
                selected
                  ? edge
                    ? "border-primary bg-primary text-primary-foreground shadow-sm"
                    : "border-primary/40 bg-primary/15 text-foreground"
                  : dayClass(date),
                date < t && !selected ? "opacity-55" : "",
                date === t ? "ring-2 ring-primary/60 ring-offset-1" : "",
              ].join(" ")}
            >
              <span className="text-[13px] font-semibold leading-none">{i + 1}</span>
              <div className="mt-auto w-full">{renderDay(date)}</div>
            </button>
          );
        })}
      </div>
    </div>
  );
}

export function rangeLabel(r: Range | null) {
  if (!r) return null;
  const lo = r.start < r.end ? r.start : r.end;
  const hi = r.start < r.end ? r.end : r.start;
  return { lo, hi };
}
