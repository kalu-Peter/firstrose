import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { AlertTriangle, ArrowDownToLine, ArrowUpFromLine, Check, Copy, Pause, Play, RefreshCw, Trash2 } from "lucide-react";
import {
  addCalendarFeed, deleteCalendarFeed, getCalendarSync, getExportLink, syncCalendarFeed, updateCalendarFeed,
  type CalendarExport, type CalendarFeed, type SyncResult, type VillaSettings,
} from "@/lib/api";
import { useSession } from "./session";
import { Btn, ErrorNote, Panel, errMsg, fmtShort, inputCls } from "./shared";

const SOURCES = ["Airbnb", "Booking.com", "Vrbo", "Other"];

function ago(ts: string | null) {
  if (!ts) return "never";
  const mins = Math.round((Date.now() - new Date(ts.replace(" ", "T")).getTime()) / 60000);
  if (mins < 1) return "just now";
  if (mins < 60) return `${mins} min ago`;
  if (mins < 48 * 60) return `${Math.round(mins / 60)} h ago`;
  return `${Math.round(mins / 1440)} days ago`;
}

const targetLabel = (room: number | null, multi: boolean) => (room ? `Room ${room}` : multi ? "Whole floor" : "Whole property");

function reportResult(r: SyncResult, label: string) {
  if (!r.ok) return toast.error(`${label}: ${r.error}`);
  toast.success(`${label}: ${r.events} reservation${r.events === 1 ? "" : "s"} synced`, {
    description: r.added || r.removed ? `${r.added} new, ${r.removed} removed` : "No changes",
  });
  if (r.conflicts.length) {
    toast.warning(`${r.conflicts.length} overlap${r.conflicts.length > 1 ? "s" : ""} with direct bookings`, {
      description: r.conflicts.map((c) => `#${c.booking_id} ${c.guest_name}: ${fmtShort(c.check_in)}–${fmtShort(c.check_out)}`).join(" · "),
      duration: 12000,
    });
  }
}

/** Import Airbnb (etc.) calendars and give Airbnb our calendar, for one rental. */
export function CalendarSyncPanel({ villa, onChanged }: { villa: VillaSettings; onChanged: () => void }) {
  const { token } = useSession();
  const multi = villa.room_count > 1;
  const targets: (number | null)[] = [null, ...(multi ? Array.from({ length: villa.room_count }, (_, i) => i + 1) : [])];

  const [feeds, setFeeds] = useState<CalendarFeed[]>([]);
  const [exports, setExports] = useState<CalendarExport[]>([]);
  const [lastAuto, setLastAuto] = useState<string | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState<number | "add" | null>(null);
  const [form, setForm] = useState({ room: "", source: "Airbnb", url: "" });
  const [copied, setCopied] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const r = await getCalendarSync(token, villa.id);
      setFeeds(r.feeds);
      setExports(r.exports.filter((x) => x.platform === "Airbnb"));
      setLastAuto(r.last_auto_sync);
      setError("");
    } catch (e) {
      setError(errMsg(e));
    }
  }, [token, villa.id]);

  useEffect(() => { load(); setForm((f) => ({ ...f, room: "", url: "" })); }, [load]);

  async function add(e: React.FormEvent) {
    e.preventDefault();
    setBusy("add");
    try {
      const { feed, result } = await addCalendarFeed(token, { villa_id: villa.id, room_number: form.room ? Number(form.room) : null, source: form.source, url: form.url });
      reportResult(result, `${feed.source} · ${targetLabel(feed.room_number, multi)}`);
      setForm((f) => ({ ...f, url: "" }));
      await load();
      onChanged();
    } catch (err) {
      toast.error(errMsg(err));
    } finally {
      setBusy(null);
    }
  }

  async function act(feed: CalendarFeed, what: "sync" | "toggle" | "delete") {
    if (what === "delete" && !confirm(`Remove this ${feed.source} calendar? Its reservations will stop blocking dates here.`)) return;
    setBusy(feed.id);
    try {
      if (what === "sync") reportResult((await syncCalendarFeed(token, feed.id)).result, `${feed.source} · ${targetLabel(feed.room_number, multi)}`);
      if (what === "toggle") { await updateCalendarFeed(token, feed.id, { is_active: !feed.is_active }); toast.success(feed.is_active ? "Calendar paused" : "Calendar resumed"); }
      if (what === "delete") { await deleteCalendarFeed(token, feed.id); toast.success("Calendar removed"); }
      await load();
      onChanged();
    } catch (err) {
      toast.error(errMsg(err));
    } finally {
      setBusy(null);
    }
  }

  async function exportLink(room: number | null) {
    try {
      const x = await getExportLink(token, villa.id, room);
      setExports((prev) => [...prev.filter((p) => p.room_number !== x.room_number), x]);
      await copy(x.url);
    } catch (err) {
      toast.error(errMsg(err));
    }
  }

  async function copy(url: string) {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(url);
      toast.success("Link copied");
      setTimeout(() => setCopied((c) => (c === url ? null : c)), 2500);
    } catch {
      toast.message("Select the link and copy it manually");
    }
  }

  return (
    <Panel
      title="Calendar sync"
      subtitle={`Keep Airbnb and this website in step for ${villa.name}, in both directions.`}
      actions={<span className="text-xs text-muted-foreground">Last automatic sync: {ago(lastAuto)}</span>}
    >
      {error && <div className="px-5 pt-4"><ErrorNote>{error}</ErrorNote></div>}
      <div className="grid gap-6 p-5 lg:grid-cols-2">
        {/* ── Import ── */}
        <section className="space-y-3">
          <h3 className="flex items-center gap-2 text-sm font-medium text-foreground"><ArrowDownToLine className="h-4 w-4" /> Import from Airbnb</h3>
          <p className="text-xs text-muted-foreground">
            Airbnb reservations block those nights here. In Airbnb: <b>Calendar → Availability → Connect calendars → Export calendar</b>, copy the link, paste it below.
          </p>

          {feeds.length === 0 ? (
            <p className="rounded-lg border border-dashed border-border px-3 py-4 text-center text-sm text-muted-foreground">No calendars imported yet.</p>
          ) : (
            <ul className="space-y-2">
              {feeds.map((f) => (
                <li key={f.id} className={`rounded-lg border px-3 py-2.5 text-sm ${f.last_status === "error" && f.is_active ? "border-red-200 bg-red-50/60" : "border-border bg-background"} ${f.is_active ? "" : "opacity-60"}`}>
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="font-medium text-foreground">{f.source} <span className="font-normal text-muted-foreground">→ {targetLabel(f.room_number, multi)}</span></p>
                      <p className="truncate text-xs text-muted-foreground" title={f.url}>{f.url}</p>
                      <p className={`mt-1 text-xs ${f.last_status === "error" ? "text-red-700" : "text-emerald-700"}`}>
                        {!f.is_active ? "Paused" : f.last_status === "error"
                          ? <span className="inline-flex items-start gap-1"><AlertTriangle className="mt-0.5 h-3 w-3 shrink-0" /> {f.last_error} (previous reservations kept)</span>
                          : `✓ Synced ${ago(f.last_synced_at)} · ${f.last_event_count} upcoming reservation${f.last_event_count === 1 ? "" : "s"}`}
                      </p>
                    </div>
                    <div className="flex shrink-0 gap-1">
                      <IconBtn label="Sync now" disabled={busy === f.id || !f.is_active} onClick={() => act(f, "sync")}><RefreshCw className={`h-3.5 w-3.5 ${busy === f.id ? "animate-spin" : ""}`} /></IconBtn>
                      <IconBtn label={f.is_active ? "Pause" : "Resume"} disabled={busy === f.id} onClick={() => act(f, "toggle")}>{f.is_active ? <Pause className="h-3.5 w-3.5" /> : <Play className="h-3.5 w-3.5" />}</IconBtn>
                      <IconBtn label="Remove" disabled={busy === f.id} onClick={() => act(f, "delete")}><Trash2 className="h-3.5 w-3.5" /></IconBtn>
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          )}

          <form onSubmit={add} className="space-y-2 rounded-lg bg-secondary/40 p-3">
            <div className="flex gap-2">
              {multi && (
                <select value={form.room} onChange={(e) => setForm((f) => ({ ...f, room: e.target.value }))} className={inputCls} aria-label="Applies to">
                  {targets.map((t) => <option key={t ?? 0} value={t ?? ""}>{targetLabel(t, multi)}</option>)}
                </select>
              )}
              <select value={form.source} onChange={(e) => setForm((f) => ({ ...f, source: e.target.value }))} className={inputCls} aria-label="Platform">
                {SOURCES.map((s) => <option key={s}>{s}</option>)}
              </select>
            </div>
            <input
              required type="url" value={form.url} onChange={(e) => setForm((f) => ({ ...f, url: e.target.value }))}
              placeholder="https://www.airbnb.com/calendar/ical/….ics?s=…" className={inputCls}
            />
            <Btn type="submit" size="sm" disabled={busy === "add"}>{busy === "add" ? "Checking link…" : "Add calendar"}</Btn>
          </form>
        </section>

        {/* ── Export ── */}
        <section className="space-y-3">
          <h3 className="flex items-center gap-2 text-sm font-medium text-foreground"><ArrowUpFromLine className="h-4 w-4" /> Export to Airbnb</h3>
          <p className="text-xs text-muted-foreground">
            Your direct bookings and blocked dates block those nights on Airbnb. In Airbnb: <b>Calendar → Availability → Connect calendars → Import calendar</b>, paste the link and name it “Firstrose”.
            {multi && " Use the link that matches each Airbnb listing."}
          </p>
          <ul className="space-y-2">
            {targets.map((t) => {
              const x = exports.find((e) => e.room_number === t);
              return (
                <li key={t ?? 0} className="rounded-lg border border-border bg-background px-3 py-2.5">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-sm font-medium text-foreground">{targetLabel(t, multi)}</span>
                    {x ? (
                      <Btn variant="outline" size="sm" onClick={() => copy(x.url)}>
                        {copied === x.url ? <><Check className="h-3.5 w-3.5" /> Copied</> : <><Copy className="h-3.5 w-3.5" /> Copy link</>}
                      </Btn>
                    ) : (
                      <Btn variant="outline" size="sm" onClick={() => exportLink(t)}>Create link</Btn>
                    )}
                  </div>
                  {x && <input readOnly value={x.url} onFocus={(e) => e.currentTarget.select()} className={`${inputCls} mt-2 font-mono !text-xs`} />}
                </li>
              );
            })}
          </ul>
          <p className="text-xs text-muted-foreground">
            Keep these links private: anyone with a link can see which dates are taken (no guest details are included). Airbnb re-reads imported calendars on its own schedule, usually every few hours.
          </p>
        </section>
      </div>
    </Panel>
  );
}

function IconBtn({ label, children, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { label: string }) {
  return (
    <button type="button" aria-label={label} title={label} {...props} className="rounded-full p-1.5 text-muted-foreground transition hover:bg-secondary hover:text-foreground disabled:opacity-40">
      {children}
    </button>
  );
}
