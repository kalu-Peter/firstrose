import { useEffect, useState } from "react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import {
  ApiError, calculatePrice, createBooking, deleteBooking, editBooking,
  type Booking, type BookingInput, type BookingStatus,
} from "@/lib/api";
import { useSession } from "./session";
import { Btn, ErrorNote, Field, StatusBadge, addDays, errMsg, fmtDateTime, inputCls, money, today } from "./shared";

const SOURCES = ["website", "phone", "whatsapp", "walk-in", "airbnb", "booking.com", "manual"];

export type BookingFormDefaults = Partial<Form>;

type Form = {
  villa_id: string; room_number: number; guest_name: string; email: string; phone: string;
  check_in: string; check_out: string; guests: number; total_price: string; source: string;
  status: BookingStatus; deposit_paid: boolean; notify_guest: boolean; message: string; admin_notes: string;
};

function toForm(b: Booking | null, villaId: string, defaults?: Partial<Form>): Form {
  if (b) {
    return {
      villa_id: b.villa_id, room_number: b.room_number ?? 0, guest_name: b.guest_name, email: b.email,
      phone: b.phone ?? "", check_in: b.check_in, check_out: b.check_out, guests: b.guests,
      total_price: b.total_price?.toString() ?? "", source: b.source, status: b.status,
      deposit_paid: b.deposit_paid, notify_guest: false, message: b.message ?? "", admin_notes: b.admin_notes ?? "",
    };
  }
  const ci = today();
  return {
    villa_id: villaId, room_number: 0, guest_name: "", email: "", phone: "", check_in: ci,
    check_out: addDays(ci, 1), guests: 2, total_price: "", source: "phone", status: "confirmed",
    deposit_paid: false, notify_guest: true, message: "", admin_notes: "", ...defaults,
  };
}

/** Create (booking = null) or view/edit a reservation. */
export function BookingDialog({ open, booking, defaults, onClose, onSaved, onDeleted }: {
  open: boolean;
  booking: Booking | null;
  defaults?: Partial<Form>;
  onClose: () => void;
  onSaved: (b: Booking) => void;
  onDeleted?: (id: number) => void;
}) {
  const { token, villas } = useSession();
  const [form, setForm] = useState<Form>(() => toForm(booking, villas[0]?.id ?? "", defaults));
  const [quote, setQuote] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (open) {
      setForm(toForm(booking, villas[0]?.id ?? "", defaults));
      setError("");
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, booking]);

  const villa = villas.find((v) => v.id === form.villa_id);
  const multiRoom = (villa?.room_count ?? 1) > 1;
  const set = <K extends keyof Form>(k: K, v: Form[K]) => setForm((f) => ({ ...f, [k]: v }));

  // Live quote from the pricing calendar
  useEffect(() => {
    if (!open || !form.check_in || !form.check_out || form.check_in >= form.check_out) return setQuote(null);
    const room = multiRoom ? form.room_number || null : null;
    let alive = true;
    calculatePrice(form.villa_id, form.check_in, form.check_out, room, multiRoom && room === null)
      .then((q) => alive && setQuote(q.total_price))
      .catch(() => alive && setQuote(null));
    return () => { alive = false; };
  }, [open, form.villa_id, form.room_number, form.check_in, form.check_out, multiRoom]);

  async function save(force = false) {
    setSaving(true);
    setError("");
    const payload: BookingInput = {
      villa_id: form.villa_id,
      room_number: multiRoom ? form.room_number || null : null,
      guest_name: form.guest_name, email: form.email, phone: form.phone,
      check_in: form.check_in, check_out: form.check_out, guests: form.guests,
      source: form.source, admin_notes: form.admin_notes, message: form.message,
      ...(form.total_price !== "" ? { total_price: form.total_price } : {}),
      ...(force ? { force: true } : {}),
    };
    try {
      const saved = booking
        ? await editBooking(token, booking.id, payload)
        : await createBooking(token, { ...payload, status: form.status, deposit_paid: form.deposit_paid, notify_guest: form.notify_guest });
      toast.success(booking ? `Booking #${saved.id} updated` : `Booking #${saved.id} created`, {
        description: "guest_emailed" in saved && saved.guest_emailed ? `Confirmation emailed to ${saved.email}` : undefined,
      });
      onSaved(saved);
      onClose();
    } catch (e) {
      if (e instanceof ApiError && e.conflict && confirm(`${e.message}\n\nSave anyway?`)) return save(true);
      setError(errMsg(e));
    } finally {
      setSaving(false);
    }
  }

  async function remove() {
    if (!booking || !confirm(`Permanently delete booking #${booking.id}? This can't be undone. (Cancelling keeps a record.)`)) return;
    try {
      await deleteBooking(token, booking.id);
      toast.success(`Booking #${booking.id} deleted`);
      onDeleted?.(booking.id);
      onClose();
    } catch (e) {
      setError(errMsg(e));
    }
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-3 font-serif text-xl">
            {booking ? <>Booking #{booking.id} <StatusBadge status={booking.status} /></> : "New reservation"}
          </DialogTitle>
          <DialogDescription>
            {booking
              ? `Received ${fmtDateTime(booking.created_at)} via ${booking.source}`
              : "Add a booking taken by phone, WhatsApp, or another platform."}
          </DialogDescription>
        </DialogHeader>

        <form
          onSubmit={(e) => { e.preventDefault(); save(); }}
          className="space-y-4"
        >
          <ErrorNote>{error}</ErrorNote>

          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Villa">
              <select value={form.villa_id} onChange={(e) => setForm((f) => ({ ...f, villa_id: e.target.value, room_number: 0 }))} className={inputCls}>
                {villas.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
              </select>
            </Field>
            {multiRoom && (
              <Field label="Room">
                <select value={form.room_number} onChange={(e) => set("room_number", Number(e.target.value))} className={inputCls}>
                  <option value={0}>Whole floor (all {villa?.room_count} rooms)</option>
                  {Array.from({ length: villa?.room_count ?? 0 }, (_, i) => <option key={i} value={i + 1}>Room {i + 1}</option>)}
                </select>
              </Field>
            )}
            <Field label="Check-in">
              <input type="date" required value={form.check_in} onChange={(e) => set("check_in", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Check-out">
              <input type="date" required min={form.check_in ? addDays(form.check_in, 1) : undefined} value={form.check_out} onChange={(e) => set("check_out", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Guest name">
              <input required value={form.guest_name} onChange={(e) => set("guest_name", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Email">
              <input type="email" required value={form.email} onChange={(e) => set("email", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Phone">
              <input value={form.phone} onChange={(e) => set("phone", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Guests">
              <input type="number" min={1} max={50} required value={form.guests} onChange={(e) => set("guests", Number(e.target.value))} className={inputCls} />
            </Field>
            <Field label="Total price" hint={quote !== null ? `calendar: ${money(quote)}` : "blank = from calendar"}>
              <input type="number" min={0} step="any" value={form.total_price} placeholder={quote?.toString() ?? ""} onChange={(e) => set("total_price", e.target.value)} className={inputCls} />
            </Field>
            <Field label="Source">
              <select value={form.source} onChange={(e) => set("source", e.target.value)} className={inputCls}>
                {[...new Set([...SOURCES, form.source])].map((s) => <option key={s} value={s}>{s}</option>)}
              </select>
            </Field>
            {!booking && (
              <>
                <Field label="Status">
                  <select value={form.status} onChange={(e) => set("status", e.target.value as BookingStatus)} className={inputCls}>
                    <option value="confirmed">Confirmed</option>
                    <option value="pending">Pending</option>
                  </select>
                </Field>
                <label className="flex items-center gap-2 self-end pb-2 text-sm">
                  <input type="checkbox" checked={form.deposit_paid} onChange={(e) => set("deposit_paid", e.target.checked)} />
                  Deposit paid
                </label>
                {form.status === "confirmed" && (
                  <label className="col-span-full flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.notify_guest} onChange={(e) => set("notify_guest", e.target.checked)} />
                    Email a booking confirmation to the guest
                  </label>
                )}
              </>
            )}
          </div>

          {booking?.message && (
            <Field label="Guest message">
              <p className="whitespace-pre-wrap rounded-lg bg-secondary/50 px-3 py-2 text-sm text-foreground">{booking.message}</p>
            </Field>
          )}
          <Field label="Internal notes" hint="only visible to staff">
            <textarea rows={3} value={form.admin_notes} onChange={(e) => set("admin_notes", e.target.value)} className={inputCls} />
          </Field>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-4">
            {booking ? <Btn variant="danger" size="sm" onClick={remove}>Delete booking</Btn> : <span />}
            <div className="flex gap-2">
              <Btn variant="outline" onClick={onClose}>Close</Btn>
              <Btn type="submit" disabled={saving}>{saving ? "Saving…" : booking ? "Save changes" : "Create booking"}</Btn>
            </div>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}
