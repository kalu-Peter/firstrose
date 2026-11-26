import type { ReactNode } from "react";
import type { BookingStatus } from "@/lib/api";

// ── Dates (local time — never toISOString(), which shifts days in UTC+3) ─────

export function ymd(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}
export function parseYmd(s: string): Date {
  const [y, m, d] = s.split("-").map(Number);
  return new Date(y, m - 1, d);
}
export function addDays(s: string, n: number): string {
  const d = parseYmd(s);
  d.setDate(d.getDate() + n);
  return ymd(d);
}
export const today = () => ymd(new Date());

export function monthKey(d: Date) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
}
export function shiftMonth(key: string, n: number) {
  const [y, m] = key.split("-").map(Number);
  return monthKey(new Date(y, m - 1 + n, 1));
}
export function monthLabel(key: string) {
  const [y, m] = key.split("-").map(Number);
  return new Date(y, m - 1, 1).toLocaleDateString("en-GB", { month: "long", year: "numeric" });
}

export function fmtDate(s: string) {
  return parseYmd(s).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });
}
export function fmtShort(s: string) {
  return parseYmd(s).toLocaleDateString("en-GB", { day: "numeric", month: "short" });
}
export function fmtDateTime(s: string | null) {
  if (!s) return "—";
  return new Date(s.replace(" ", "T")).toLocaleString("en-GB", { dateStyle: "medium", timeStyle: "short" });
}

export function money(n: number | null | undefined, currency = "KSH") {
  if (n === null || n === undefined) return "—";
  return `${currency} ${Math.round(n).toLocaleString("en-KE")}`;
}
export function compactMoney(n: number) {
  return n >= 1000 ? `${+(n / 1000).toFixed(1)}k` : String(Math.round(n));
}

export function errMsg(e: unknown) {
  return e instanceof Error ? e.message : "Something went wrong";
}

// ── UI bits ───────────────────────────────────────────────────────────────────

export const STATUS_STYLE: Record<BookingStatus, string> = {
  pending: "bg-amber-100 text-amber-800 ring-amber-200",
  confirmed: "bg-emerald-100 text-emerald-800 ring-emerald-200",
  cancelled: "bg-zinc-100 text-zinc-600 ring-zinc-200",
};

export function StatusBadge({ status }: { status: BookingStatus }) {
  return (
    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ring-1 ring-inset ${STATUS_STYLE[status]}`}>
      {status}
    </span>
  );
}

export function Panel({ title, subtitle, actions, children, className = "" }: {
  title?: ReactNode; subtitle?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string;
}) {
  return (
    <section className={`overflow-hidden rounded-2xl border border-border bg-card shadow-sm ${className}`}>
      {(title || actions) && (
        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
          <div>
            {title && <h2 className="font-serif text-lg text-foreground">{title}</h2>}
            {subtitle && <p className="mt-0.5 text-xs text-muted-foreground">{subtitle}</p>}
          </div>
          {actions}
        </header>
      )}
      {children}
    </section>
  );
}

export const inputCls =
  "w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/15 disabled:opacity-50";

export function Field({ label, hint, children, className = "" }: { label: string; hint?: string; children: ReactNode; className?: string }) {
  return (
    <label className={`block ${className}`}>
      <span className="mb-1 block text-xs font-medium text-muted-foreground">
        {label} {hint && <span className="font-normal text-muted-foreground/70">({hint})</span>}
      </span>
      {children}
    </label>
  );
}

type BtnVariant = "primary" | "outline" | "danger" | "success" | "ghost";
const BTN: Record<BtnVariant, string> = {
  primary: "bg-primary text-primary-foreground hover:bg-primary/90",
  outline: "border border-border bg-background text-foreground hover:border-primary/50",
  danger: "border border-red-200 bg-background text-red-600 hover:bg-red-50",
  success: "bg-emerald-600 text-white hover:bg-emerald-700",
  ghost: "text-muted-foreground hover:bg-secondary hover:text-foreground",
};

export function Btn({ variant = "primary", size = "md", className = "", ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: BtnVariant; size?: "sm" | "md";
}) {
  const sz = size === "sm" ? "px-3 py-1 text-xs" : "px-4 py-2 text-sm";
  return (
    <button
      type="button"
      {...props}
      className={`inline-flex items-center justify-center gap-1.5 rounded-full font-medium transition disabled:cursor-not-allowed disabled:opacity-50 ${sz} ${BTN[variant]} ${className}`}
    />
  );
}

export function VillaSelect({ value, onChange, villas, className = "" }: {
  value: string; onChange: (v: string) => void; villas: { id: string; name: string }[]; className?: string;
}) {
  return (
    <select value={value} onChange={(e) => onChange(e.target.value)} className={`${inputCls} ${className}`}>
      {villas.map((v) => (
        <option key={v.id} value={v.id}>{v.name}</option>
      ))}
    </select>
  );
}

export function RoomSelect({ value, onChange, count, allLabel = "All rooms / whole floor" }: {
  value: number; onChange: (v: number) => void; count: number; allLabel?: string;
}) {
  return (
    <select value={value} onChange={(e) => onChange(Number(e.target.value))} className={inputCls}>
      <option value={0}>{allLabel}</option>
      {Array.from({ length: count }, (_, i) => (
        <option key={i + 1} value={i + 1}>Room {i + 1}</option>
      ))}
    </select>
  );
}

export function MonthNav({ month, onChange }: { month: string; onChange: (m: string) => void }) {
  return (
    <div className="flex items-center gap-2">
      <Btn variant="outline" size="sm" onClick={() => onChange(shiftMonth(month, -1))} aria-label="Previous month">‹</Btn>
      <span className="min-w-36 text-center font-serif text-base text-foreground">{monthLabel(month)}</span>
      <Btn variant="outline" size="sm" onClick={() => onChange(shiftMonth(month, 1))} aria-label="Next month">›</Btn>
      <Btn variant="ghost" size="sm" onClick={() => onChange(monthKey(new Date()))}>Today</Btn>
    </div>
  );
}

export function Legend({ items }: { items: { cls: string; label: string }[] }) {
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-muted-foreground">
      {items.map((i) => (
        <span key={i.label} className="flex items-center gap-1.5">
          <span className={`inline-block h-3 w-3 rounded ${i.cls}`} />
          {i.label}
        </span>
      ))}
    </div>
  );
}

export function ErrorNote({ children }: { children: ReactNode }) {
  if (!children) return null;
  return (
    <p className="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">{children}</p>
  );
}
