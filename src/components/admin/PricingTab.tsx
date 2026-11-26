import { useCallback, useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { getPricingMonth, resetPrices, setPrices, updateVillaSettings, type PricingDay } from "@/lib/api";
import { useSession } from "./session";
import { MonthCalendar, rangeLabel, type Range } from "./MonthCalendar";
import {
  Btn, ErrorNote, Field, Legend, MonthNav, Panel, RoomSelect, VillaSelect,
  compactMoney, errMsg, fmtShort, inputCls, money, monthKey,
} from "./shared";

const LABELS = ["Peak season", "Holiday", "Weekend", "Low season", "Special offer"];
const WEEKDAYS = [
  { v: 1, l: "Mon" }, { v: 2, l: "Tue" }, { v: 3, l: "Wed" }, { v: 4, l: "Thu" },
  { v: 5, l: "Fri" }, { v: 6, l: "Sat" }, { v: 0, l: "Sun" },
];

export function PricingTab() {
  const { token, villas, reloadVillas } = useSession();
  const [villaId, setVillaId] = useState(villas[0]?.id ?? "");
  const [room, setRoom] = useState(0);
  const [month, setMonth] = useState(() => monthKey(new Date()));
  const [days, setDays] = useState<PricingDay[]>([]);
  const [error, setError] = useState("");
  const [range, setRange] = useState<Range | null>(null);
  const [price, setPrice] = useState("");
  const [label, setLabel] = useState("");
  const [weekdays, setWeekdays] = useState<number[]>(WEEKDAYS.map((w) => w.v));
  const [saving, setSaving] = useState(false);

  const villa = villas.find((v) => v.id === villaId);
  const roomCount = villa?.room_count ?? 1;
  const currency = villa?.currency ?? "KSH";

  // Base-price form mirrors the villa settings
  const [base, setBase] = useState({ price: "", minStay: "" });
  useEffect(() => {
    if (villa) setBase({ price: String(villa.base_price), minStay: String(villa.min_stay) });
  }, [villa]);

  const load = useCallback(async () => {
    setError("");
    try {
      setDays((await getPricingMonth(token, villaId, month, room)).days);
    } catch (e) {
      setError(errMsg(e));
    }
  }, [token, villaId, month, room]);

  useEffect(() => { load(); }, [load]);
  useEffect(() => { setRoom(0); setRange(null); }, [villaId]);

  const byDate = useMemo(() => Object.fromEntries(days.map((d) => [d.date, d])), [days]);
  const sel = rangeLabel(range);
  const selDays = sel ? days.filter((d) => d.date >= sel.lo && d.date <= sel.hi) : [];
  const allWeekdays = weekdays.length === 7;

  async function apply() {
    if (!sel || !price) return;
    setSaving(true);
    try {
      const r = await setPrices(token, {
        villa_id: villaId, room_number: room, start_date: sel.lo, end_date: sel.hi, price: Number(price),
        label: label || undefined, weekdays: allWeekdays ? undefined : weekdays,
      });
      toast.success(`Price set on ${r.updated} night(s)`);
      setRange(null);
      setPrice("");
      load();
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setSaving(false);
    }
  }

  async function reset() {
    if (!sel) return;
    setSaving(true);
    try {
      const r = await resetPrices(token, { villa_id: villaId, room_number: room, start_date: sel.lo, end_date: sel.hi });
      toast.success(r.reset ? `${r.reset} night(s) reset to base price` : "Nothing to reset — these nights already use the base price");
      setRange(null);
      load();
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setSaving(false);
    }
  }

  async function saveBase() {
    try {
      await updateVillaSettings(token, villaId, { base_price: Number(base.price), min_stay: Number(base.minStay) });
      toast.success("Villa defaults saved");
      reloadVillas();
      load();
    } catch (e) {
      toast.error(errMsg(e));
    }
  }

  const perUnit = roomCount > 1 ? "per room / night" : "per night";

  return (
    <div className="space-y-6">
      <Panel
        title="Pricing calendar"
        subtitle={`Prices are ${perUnit}. Select a range on the calendar to set a custom price or reset it.`}
        actions={<MonthNav month={month} onChange={(m) => { setMonth(m); setRange(null); }} />}
      >
        <div className="flex flex-wrap items-end gap-3 border-b border-border/60 px-5 py-3">
          <Field label="Villa" className="min-w-64"><VillaSelect value={villaId} onChange={setVillaId} villas={villas} /></Field>
          {roomCount > 1 && (
            <Field label="Applies to" className="min-w-48">
              <RoomSelect value={room} onChange={(v) => { setRoom(v); setRange(null); }} count={roomCount} allLabel="All rooms" />
            </Field>
          )}
          <div className="ml-auto">
            <Legend items={[
              { cls: "border border-border bg-background", label: "Base price" },
              { cls: "border border-violet-300 bg-violet-100", label: "Custom price" },
              ...(room ? [{ cls: "border border-violet-200 bg-violet-50", label: "From “All rooms”" }] : []),
            ]} />
          </div>
        </div>

        <div className="grid gap-6 p-5 xl:grid-cols-[1fr_320px]">
          <div>
            {error && <div className="mb-3"><ErrorNote>{error}</ErrorNote></div>}
            <MonthCalendar
              month={month}
              range={range}
              onRangeChange={setRange}
              dayClass={(d) => {
                const p = byDate[d];
                if (p?.custom) return "border-violet-300 bg-violet-100 hover:bg-violet-200 text-violet-950";
                if (p?.inherited) return "border-violet-200 bg-violet-50 hover:bg-violet-100";
                return "border-border bg-background hover:bg-secondary";
              }}
              renderDay={(d) => {
                const p = byDate[d];
                if (!p) return null;
                return (
                  <>
                    {p.room_overrides > 0 && (
                      <span className="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full bg-violet-500" title={`${p.room_overrides} room(s) have their own price`} />
                    )}
                    <span className="block text-[12px] font-semibold tabular-nums">{compactMoney(p.price)}</span>
                    {p.label && <span className="block truncate text-[10px] leading-tight opacity-70">{p.label}</span>}
                  </>
                );
              }}
            />
            {roomCount > 1 && !room && (
              <p className="mt-3 text-xs text-muted-foreground">
                A small dot means one or more rooms have their own price that day — pick the room above to see it.
              </p>
            )}
          </div>

          <aside className="space-y-4 rounded-xl border border-border/60 bg-secondary/25 p-4">
            {!sel ? (
              <p className="text-sm text-muted-foreground">Click a start date, then an end date.</p>
            ) : (
              <>
                <div>
                  <p className="text-xs uppercase tracking-wider text-muted-foreground">Selected {room ? `· Room ${room}` : roomCount > 1 ? "· All rooms" : ""}</p>
                  <p className="font-serif text-lg text-foreground">
                    {sel.lo === sel.hi ? fmtShort(sel.lo) : `${fmtShort(sel.lo)} → ${fmtShort(sel.hi)}`}
                  </p>
                  {selDays.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                      {selDays.length} night(s) · now {money(Math.min(...selDays.map((d) => d.price)), currency)}
                      {Math.min(...selDays.map((d) => d.price)) !== Math.max(...selDays.map((d) => d.price)) &&
                        ` – ${money(Math.max(...selDays.map((d) => d.price)), currency)}`}
                    </p>
                  )}
                </div>
                <Field label={`New price (${currency})`}>
                  <input type="number" min={1} value={price} onChange={(e) => setPrice(e.target.value)} placeholder={String(villa?.base_price ?? "")} className={inputCls} autoFocus />
                </Field>
                <Field label="Label" hint="optional">
                  <input list="price-labels" value={label} onChange={(e) => setLabel(e.target.value)} className={inputCls} />
                  <datalist id="price-labels">{LABELS.map((l) => <option key={l} value={l} />)}</datalist>
                </Field>
                {sel.lo !== sel.hi && (
                  <div>
                    <p className="mb-1 text-xs font-medium text-muted-foreground">Apply on</p>
                    <div className="flex flex-wrap gap-1">
                      {WEEKDAYS.map((w) => {
                        const on = weekdays.includes(w.v);
                        return (
                          <button
                            key={w.v}
                            type="button"
                            onClick={() => setWeekdays((ws) => (on ? ws.filter((x) => x !== w.v) : [...ws, w.v]))}
                            className={`rounded-full px-2.5 py-1 text-xs font-medium transition ${on ? "bg-primary text-primary-foreground" : "bg-background text-muted-foreground ring-1 ring-border"}`}
                          >
                            {w.l}
                          </button>
                        );
                      })}
                    </div>
                    <div className="mt-1.5 flex gap-3 text-xs">
                      <button className="text-primary hover:underline" onClick={() => setWeekdays(WEEKDAYS.map((w) => w.v))}>Every day</button>
                      <button className="text-primary hover:underline" onClick={() => setWeekdays([5, 6])}>Fri + Sat</button>
                    </div>
                  </div>
                )}
                <Btn className="w-full" disabled={!price || saving || weekdays.length === 0} onClick={apply}>
                  {saving ? "Saving…" : "Set price"}
                </Btn>
                <div className="flex gap-2">
                  <Btn variant="outline" className="flex-1" disabled={saving || !selDays.some((d) => d.custom)} onClick={reset}>Reset to base</Btn>
                  <Btn variant="ghost" onClick={() => setRange(null)}>Clear</Btn>
                </div>
                {room > 0 && selDays.some((d) => d.inherited) && (
                  <p className="text-xs text-muted-foreground">Light-violet nights get their price from “All rooms”. Reset that layer to change them.</p>
                )}
              </>
            )}
          </aside>
        </div>
      </Panel>

      <Panel title="Villa defaults" subtitle="Used on any night without a custom price.">
        <div className="flex flex-wrap items-end gap-3 p-5">
          <Field label={`Base price (${currency}, ${perUnit})`} className="w-56">
            <input type="number" min={1} value={base.price} onChange={(e) => setBase((b) => ({ ...b, price: e.target.value }))} className={inputCls} />
          </Field>
          <Field label="Minimum stay (nights)" className="w-44">
            <input type="number" min={1} max={60} value={base.minStay} onChange={(e) => setBase((b) => ({ ...b, minStay: e.target.value }))} className={inputCls} />
          </Field>
          <Btn
            onClick={saveBase}
            disabled={!villa || (Number(base.price) === villa.base_price && Number(base.minStay) === villa.min_stay)}
          >
            Save defaults
          </Btn>
        </div>
      </Panel>
    </div>
  );
}

