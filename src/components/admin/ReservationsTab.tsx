import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import {
  ApiError, bookingAction, getBookings, getStats,
  type AdminStats, type Booking, type BookingAction, type BookingStatus,
} from "@/lib/api";
import { useSession } from "./session";
import { BookingDialog } from "./BookingDialog";
import { Btn, ErrorNote, Panel, StatusBadge, errMsg, fmtShort, inputCls, money, today } from "./shared";

type Filter = BookingStatus | "all";

const CARDS: { key: Filter; label: string; accent: string }[] = [
  { key: "pending", label: "Pending", accent: "bg-amber-500" },
  { key: "confirmed", label: "Confirmed", accent: "bg-emerald-500" },
  { key: "cancelled", label: "Cancelled", accent: "bg-zinc-400" },
  { key: "all", label: "All reservations", accent: "bg-primary" },
];

export function ReservationsTab() {
  const { token, villas } = useSession();
  const [filter, setFilter] = useState<Filter>("pending");
  const [villaId, setVillaId] = useState("");
  const [q, setQ] = useState("");
  const [upcoming, setUpcoming] = useState(false);
  const [rows, setRows] = useState<Booking[]>([]);
  const [stats, setStats] = useState<AdminStats | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState<number | null>(null);
  const [dialog, setDialog] = useState<{ open: boolean; booking: Booking | null }>({ open: false, booking: null });

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const [list, s] = await Promise.all([
        getBookings(token, { status: filter, villa_id: villaId, q: q.trim(), from: upcoming ? today() : undefined }),
        getStats(token),
      ]);
      setRows(list);
      setStats(s);
    } catch (e) {
      setError(errMsg(e));
    } finally {
      setLoading(false);
    }
  }, [token, filter, villaId, q, upcoming]);

  useEffect(() => {
    const t = setTimeout(load, q ? 300 : 0); // debounce search typing
    return () => clearTimeout(t);
  }, [load, q]);

  async function act(b: Booking, action: BookingAction, force = false) {
    if (action === "cancel" && !force && !confirm(`Cancel booking #${b.id} for ${b.guest_name}? The guest will be emailed a cancellation notice.`)) return;
    setBusy(b.id);
    try {
      const updated = await bookingAction(token, b.id, action, { force });
      setRows((prev) =>
        prev.flatMap((r) => (r.id !== updated.id ? [r] : filter === "all" || filter === updated.status ? [updated] : [])),
      );
      getStats(token).then(setStats).catch(() => {});
      const verb = { confirm: "confirmed", cancel: "cancelled", pending: "moved to pending", toggle_deposit: "deposit updated" }[action];
      toast.success(`#${b.id} ${verb}`, {
        description: updated.guest_emailed ? `Email sent to ${updated.email}` : undefined,
      });
    } catch (e) {
      if (e instanceof ApiError && e.conflict && confirm(`${e.message}\n\nDo it anyway (double-booking)?`)) return act(b, action, true);
      toast.error(errMsg(e));
    } finally {
      setBusy(null);
    }
  }

  const villaName = (id: string) => villas.find((v) => v.id === id)?.name ?? id;
  const currency = stats?.currency ?? "KSH";

  return (
    <div className="space-y-6">
      {/* Status cards */}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {CARDS.map((c) => (
          <button
            key={c.key}
            onClick={() => setFilter(c.key)}
            className={`relative overflow-hidden rounded-2xl border bg-card p-4 text-left transition ${
              filter === c.key ? "border-primary shadow-sm" : "border-border hover:border-primary/40"
            }`}
          >
            <span className={`absolute inset-y-0 left-0 w-1 ${c.accent}`} />
            <p className="text-2xl font-semibold tabular-nums text-foreground">
              {stats ? (c.key === "all" ? stats.counts.total : stats.counts[c.key]) : "–"}
            </p>
            <p className="mt-0.5 text-xs text-muted-foreground">{c.label}</p>
          </button>
        ))}
      </div>
      {stats && (
        <div className="flex flex-wrap gap-x-6 gap-y-1 text-xs text-muted-foreground">
          <span><b className="text-foreground">{stats.in_house_today}</b> staying tonight</span>
          <span><b className="text-foreground">{stats.arrivals_next_7}</b> arrivals in the next 7 days</span>
          <span><b className="text-foreground">{money(stats.confirmed_revenue_this_month, currency)}</b> confirmed this month</span>
        </div>
      )}

      <Panel
        title={filter === "all" ? "All reservations" : `${filter[0].toUpperCase()}${filter.slice(1)} reservations`}
        actions={<Btn onClick={() => setDialog({ open: true, booking: null })}>+ New reservation</Btn>}
      >
        {/* Filters */}
        <div className="flex flex-wrap items-center gap-3 border-b border-border/60 px-5 py-3">
          <input
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Search name, email, phone or #id"
            className={`${inputCls} sm:!w-72`}
          />
          <select value={villaId} onChange={(e) => setVillaId(e.target.value)} className={`${inputCls} sm:!w-64`}>
            <option value="">All villas</option>
            {villas.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
          </select>
          <label className="flex items-center gap-2 text-sm text-muted-foreground">
            <input type="checkbox" checked={upcoming} onChange={(e) => setUpcoming(e.target.checked)} />
            Current &amp; upcoming only
          </label>
        </div>

        {error && <div className="px-5 pt-4"><ErrorNote>{error}</ErrorNote></div>}

        {loading && rows.length === 0 ? (
          <p className="px-5 py-14 text-center text-sm text-muted-foreground">Loading…</p>
        ) : rows.length === 0 ? (
          <p className="px-5 py-14 text-center text-sm text-muted-foreground">No reservations match.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[860px] text-sm">
              <thead className="bg-secondary/40 text-left text-[11px] uppercase tracking-wider text-muted-foreground">
                <tr>
                  {["#", "Guest", "Villa", "Stay", "Total", "Deposit", "Status", ""].map((h) => (
                    <th key={h} className="px-4 py-2.5 font-medium">{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody className={`divide-y divide-border/40 ${loading ? "opacity-60" : ""}`}>
                {rows.map((b) => (
                  <tr key={b.id} className="align-top transition-colors hover:bg-secondary/25">
                    <td className="px-4 py-3 text-muted-foreground">#{b.id}</td>
                    <td className="px-4 py-3">
                      <button onClick={() => setDialog({ open: true, booking: b })} className="text-left font-medium text-foreground hover:text-primary hover:underline">
                        {b.guest_name}
                      </button>
                      <p className="text-xs text-muted-foreground">{b.email}</p>
                      {b.phone && <p className="text-xs text-muted-foreground">{b.phone}</p>}
                    </td>
                    <td className="px-4 py-3">
                      <p className="max-w-52 truncate text-foreground" title={villaName(b.villa_id)}>{villaName(b.villa_id)}</p>
                      <p className="text-xs text-muted-foreground">
                        {b.room_number ? `Room ${b.room_number}` : "Whole property"} · {b.guests} guest{b.guests > 1 ? "s" : ""}
                      </p>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3">
                      <p className="text-foreground">{fmtShort(b.check_in)} → {fmtShort(b.check_out)}</p>
                      <p className="text-xs text-muted-foreground">{b.nights} night{b.nights > 1 ? "s" : ""} · {b.check_in.slice(0, 4)}</p>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 tabular-nums text-foreground">{money(b.total_price, currency)}</td>
                    <td className="px-4 py-3">
                      <button
                        disabled={busy === b.id}
                        onClick={() => act(b, "toggle_deposit")}
                        title="Toggle deposit received"
                        className={`rounded-full px-2.5 py-0.5 text-xs font-medium transition ${
                          b.deposit_paid ? "bg-emerald-100 text-emerald-800 hover:bg-emerald-200" : "bg-secondary text-muted-foreground hover:bg-secondary/70"
                        }`}
                      >
                        {b.deposit_paid ? "Paid ✓" : "Not paid"}
                      </button>
                    </td>
                    <td className="px-4 py-3"><StatusBadge status={b.status} /></td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-1.5">
                        {b.status !== "confirmed" && (
                          <Btn variant="success" size="sm" disabled={busy === b.id} onClick={() => act(b, "confirm")}>Confirm</Btn>
                        )}
                        {b.status !== "cancelled" && (
                          <Btn variant="danger" size="sm" disabled={busy === b.id} onClick={() => act(b, "cancel")}>Cancel</Btn>
                        )}
                        {b.status === "cancelled" && (
                          <Btn variant="outline" size="sm" disabled={busy === b.id} onClick={() => act(b, "pending")}>Reopen</Btn>
                        )}
                        <Btn variant="ghost" size="sm" onClick={() => setDialog({ open: true, booking: b })}>Edit</Btn>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      <BookingDialog
        open={dialog.open}
        booking={dialog.booking}
        onClose={() => setDialog({ open: false, booking: null })}
        onSaved={() => load()}
        onDeleted={() => load()}
      />
    </div>
  );
}
