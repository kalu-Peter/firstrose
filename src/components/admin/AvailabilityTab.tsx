import { useCallback, useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import {
  ApiError, addBlock, getAvailability, removeBlock,
  type AvailabilityDay, type AvailabilityMonth, type Booking, type DayStatus,
} from "@/lib/api";
import { useSession } from "./session";
import { BookingDialog, type BookingFormDefaults } from "./BookingDialog";
import { MonthCalendar, rangeLabel, type Range } from "./MonthCalendar";
import {
  Btn, ErrorNote, Field, Legend, MonthNav, Panel, RoomSelect, StatusBadge, VillaSelect,
  addDays, errMsg, fmtDate, fmtShort, inputCls, monthKey,
} from "./shared";

const STRIPES = "bg-[repeating-linear-gradient(135deg,transparent_0_6px,rgba(0,0,0,0.06)_6px_12px)]";

const DAY_STYLE: Record<DayStatus, string> = {
  available: "border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-950",
  partial: "border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-950",
  booked: "border-rose-300 bg-rose-100 hover:bg-rose-200 text-rose-950",
  blocked: `border-zinc-300 bg-zinc-200 hover:bg-zinc-300 text-zinc-700 ${STRIPES}`,
};

const BLOCK_SOURCES = ["Manual", "Owner use", "Maintenance", "Airbnb", "Booking.com", "Vrbo", "Other"];

/** Status of a day for one room (or the whole villa when room = 0). */
function statusFor(day: AvailabilityDay, room: number): DayStatus {
  if (!room) return day.status;
  const r = day.rooms.find((x) => x.room === room);
  return r ? (r.type === "booking" ? "booked" : "blocked") : "available";
}

export function AvailabilityTab() {
  const { token, villas } = useSession();
  const [villaId, setVillaId] = useState(villas[0]?.id ?? "");
  const [room, setRoom] = useState(0);
  const [month, setMonth] = useState(() => monthKey(new Date()));
  const [data, setData] = useState<AvailabilityMonth | null>(null);
  const [error, setError] = useState("");
  const [range, setRange] = useState<Range | null>(null);
  const [blockForm, setBlockForm] = useState({ room: 0, source: "Manual", note: "" });
  const [saving, setSaving] = useState(false);
  const [dialog, setDialog] = useState<{ open: boolean; booking: Booking | null; defaults?: BookingFormDefaults }>({ open: false, booking: null });

  const villa = villas.find((v) => v.id === villaId);
  const roomCount = villa?.room_count ?? 1;

  const load = useCallback(async () => {
    setError("");
    try {
      setData(await getAvailability(token, villaId, month));
    } catch (e) {
      setError(errMsg(e));
    }
  }, [token, villaId, month]);

  useEffect(() => { load(); }, [load]);
  useEffect(() => { setRoom(0); setRange(null); }, [villaId]);

  const byDate = useMemo(() => Object.fromEntries((data?.days ?? []).map((d) => [d.date, d])), [data]);
  const bookingById = useMemo(() => Object.fromEntries((data?.bookings ?? []).map((b) => [b.id, b])), [data]);
  const sel = rangeLabel(range);

  async function block(force = false) {
    if (!sel) return;
    setSaving(true);
    try {
      await addBlock(token, {
        villa_id: villaId,
        room_number: blockForm.room || null,
        check_in: sel.lo,
        check_out: addDays(sel.hi, 1),
        source: blockForm.source,
        note: blockForm.note,
        force,
      });
      toast.success(sel.lo === sel.hi ? `Blocked ${fmtShort(sel.lo)}` : `Blocked ${fmtShort(sel.lo)} – ${fmtShort(sel.hi)}`);
      setRange(null);
      setBlockForm((f) => ({ ...f, note: "" }));
      load();
    } catch (e) {
      if (e instanceof ApiError && e.conflict && confirm(`${e.message}\n\nBlock anyway?`)) return block(true);
      toast.error(errMsg(e));
    } finally {
      setSaving(false);
    }
  }

  async function unblock(id: number) {
    if (!confirm("Remove this block? Those nights become bookable again.")) return;
    try {
      await removeBlock(token, id);
      toast.success("Block removed");
      load();
    } catch (e) {
      toast.error(errMsg(e));
    }
  }

  const singleDay = sel && sel.lo === sel.hi ? byDate[sel.lo] : null;

  return (
    <div className="space-y-6">
      <Panel
        title="Availability calendar"
        subtitle="Click a day to see who's there. Click a second day to select a range, then block it or add a booking."
        actions={<MonthNav month={month} onChange={(m) => { setMonth(m); setRange(null); }} />}
      >
        <div className="flex flex-wrap items-end gap-3 border-b border-border/60 px-5 py-3">
          <Field label="Villa" className="min-w-64"><VillaSelect value={villaId} onChange={setVillaId} villas={villas} /></Field>
          {roomCount > 1 && (
            <Field label="Show" className="min-w-48"><RoomSelect value={room} onChange={setRoom} count={roomCount} allLabel="All rooms" /></Field>
          )}
          <div className="ml-auto">
            <Legend items={[
              { cls: "border border-emerald-200 bg-emerald-50", label: "Available" },
              ...(roomCount > 1 && !room ? [{ cls: "border border-amber-200 bg-amber-50", label: "Partly booked" }] : []),
              { cls: "border border-rose-300 bg-rose-100", label: "Booked" },
              { cls: `border border-zinc-300 bg-zinc-200 ${STRIPES}`, label: "Blocked" },
              { cls: "rounded-full bg-amber-500 !h-2 !w-2", label: "Pending request" },
            ]} />
          </div>
        </div>

        <div className="grid gap-6 p-5 xl:grid-cols-[1fr_320px]">
          <div>
            {error && <div className="mb-3"><ErrorNote>{error}</ErrorNote></div>}
            <MonthCalendar
              month={month}
              range={range}
              onRangeChange={(r) => {
                setRange(r);
                setBlockForm((f) => ({ ...f, room }));
              }}
              dayClass={(d) => (byDate[d] ? DAY_STYLE[statusFor(byDate[d], room)] : "border-border bg-background")}
              renderDay={(d) => {
                const day = byDate[d];
                if (!day) return null;
                const st = statusFor(day, room);
                const held = room ? day.rooms.filter((r) => r.room === room) : day.rooms;
                const label = held.length === 1 || (held.length && new Set(held.map((h) => h.id)).size === 1) ? held[0].label : null;
                return (
                  <>
                    {day.pending.length > 0 && <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-amber-500" title={`${day.pending.length} pending request(s)`} />}
                    <span className="block truncate text-[10px] leading-tight opacity-80">
                      {roomCount > 1 && !room && st !== "booked" && st !== "blocked"
                        ? `${day.free_rooms.length}/${roomCount} free`
                        : st === "available" ? "" : label ?? st}
                    </span>
                  </>
                );
              }}
            />
          </div>

          {/* Side panel */}
          <aside className="space-y-4 rounded-xl border border-border/60 bg-secondary/25 p-4">
            {!sel ? (
              <p className="text-sm text-muted-foreground">Select a day or a range on the calendar.</p>
            ) : (
              <>
                <div>
                  <p className="text-xs uppercase tracking-wider text-muted-foreground">Selected</p>
                  <p className="font-serif text-lg text-foreground">
                    {sel.lo === sel.hi ? fmtDate(sel.lo) : `${fmtShort(sel.lo)} → ${fmtShort(sel.hi)}`}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {Math.round((+new Date(sel.hi) - +new Date(sel.lo)) / 864e5) + 1} night(s) · check-out {fmtShort(addDays(sel.hi, 1))}
                  </p>
                </div>

                {singleDay && (
                  <div className="space-y-2">
                    {Array.from({ length: roomCount }, (_, i) => i + 1).map((r) => {
                      const h = singleDay.rooms.find((x) => x.room === r);
                      const b = h?.type === "booking" ? bookingById[h.id] : null;
                      return (
                        <div key={r} className="flex items-center justify-between gap-2 rounded-lg border border-border/60 bg-card px-3 py-2 text-sm">
                          <span className="text-muted-foreground">{roomCount > 1 ? `Room ${r}` : "Villa"}</span>
                          {!h ? (
                            <span className="text-emerald-700">Available</span>
                          ) : h.type === "booking" ? (
                            <button className="truncate text-rose-700 hover:underline" onClick={() => b && setDialog({ open: true, booking: b })}>
                              #{h.id} {h.label}
                            </button>
                          ) : (
                            <span className="truncate text-zinc-600" title={h.label}>Blocked · {h.label}</span>
                          )}
                        </div>
                      );
                    })}
                    {singleDay.pending.map((id) => bookingById[id] && (
                      <button key={id} onClick={() => setDialog({ open: true, booking: bookingById[id] })} className="flex w-full items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-left text-sm">
                        <span>#{id} {bookingById[id].guest_name}</span><StatusBadge status="pending" />
                      </button>
                    ))}
                  </div>
                )}

                <div className="space-y-2 border-t border-border/60 pt-4">
                  <p className="text-sm font-medium text-foreground">Block these nights</p>
                  {roomCount > 1 && <RoomSelect value={blockForm.room} onChange={(v) => setBlockForm((f) => ({ ...f, room: v }))} count={roomCount} />}
                  <select value={blockForm.source} onChange={(e) => setBlockForm((f) => ({ ...f, source: e.target.value }))} className={inputCls}>
                    {BLOCK_SOURCES.map((s) => <option key={s}>{s}</option>)}
                  </select>
                  <input placeholder="Note (e.g. Airbnb ref)" value={blockForm.note} onChange={(e) => setBlockForm((f) => ({ ...f, note: e.target.value }))} className={inputCls} />
                  <Btn className="w-full" disabled={saving} onClick={() => block()}>{saving ? "Blocking…" : "Block dates"}</Btn>
                </div>
                <div className="flex gap-2">
                  <Btn
                    variant="outline" className="flex-1"
                    onClick={() => setDialog({
                      open: true, booking: null,
                      defaults: { villa_id: villaId, room_number: blockForm.room, check_in: sel.lo, check_out: addDays(sel.hi, 1) },
                    })}
                  >
                    + Booking
                  </Btn>
                  <Btn variant="ghost" onClick={() => setRange(null)}>Clear</Btn>
                </div>
              </>
            )}
          </aside>
        </div>
      </Panel>

      {/* Month lists */}
      <div className="grid gap-6 lg:grid-cols-2">
        <Panel title="Blocked periods" subtitle="Touching this month">
          {!data?.blocks.length ? (
            <p className="px-5 py-8 text-center text-sm text-muted-foreground">No blocks this month.</p>
          ) : (
            <ul className="divide-y divide-border/40">
              {data.blocks.map((b) => (
                <li key={b.id} className="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                  <div>
                    <p className="text-foreground">{fmtShort(b.check_in)} → {fmtShort(addDays(b.check_out, -1))} <span className="text-muted-foreground">· {b.room_number ? `Room ${b.room_number}` : "All rooms"}</span></p>
                    <p className="text-xs text-muted-foreground">{b.source}{b.note ? ` · ${b.note}` : ""}</p>
                  </div>
                  <Btn variant="danger" size="sm" onClick={() => unblock(b.id)}>Remove</Btn>
                </li>
              ))}
            </ul>
          )}
        </Panel>
        <Panel title="Bookings" subtitle="Pending & confirmed, touching this month">
          {!data?.bookings.length ? (
            <p className="px-5 py-8 text-center text-sm text-muted-foreground">No bookings this month.</p>
          ) : (
            <ul className="divide-y divide-border/40">
              {data.bookings.map((b) => (
                <li key={b.id}>
                  <button onClick={() => setDialog({ open: true, booking: b })} className="flex w-full items-center justify-between gap-3 px-5 py-3 text-left text-sm hover:bg-secondary/30">
                    <div>
                      <p className="text-foreground">#{b.id} {b.guest_name}</p>
                      <p className="text-xs text-muted-foreground">{fmtShort(b.check_in)} → {fmtShort(b.check_out)} · {b.room_number ? `Room ${b.room_number}` : "Whole property"}</p>
                    </div>
                    <StatusBadge status={b.status} />
                  </button>
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>

      <BookingDialog
        open={dialog.open}
        booking={dialog.booking}
        defaults={dialog.defaults}
        onClose={() => setDialog({ open: false, booking: null })}
        onSaved={() => { setRange(null); load(); }}
        onDeleted={() => load()}
      />
    </div>
  );
}
