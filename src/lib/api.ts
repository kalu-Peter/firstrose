export const API_BASE =
  (import.meta.env.VITE_API_URL as string | undefined) ?? "http://localhost/firstrose/backend";

// ── Errors ────────────────────────────────────────────────────────────────────

export class ApiError extends Error {
  status: number;
  conflict: boolean;
  constructor(message: string, status: number, conflict = false) {
    super(message);
    this.status = status;
    this.conflict = conflict;
  }
}

/** Called whenever an admin request comes back 401 (expired / revoked session). */
let onUnauthorized: (() => void) | null = null;
export function setUnauthorizedHandler(fn: (() => void) | null) {
  onUnauthorized = fn;
}

async function request<T>(path: string, options: RequestInit = {}, token?: string): Promise<T> {
  const headers: Record<string, string> = { ...(options.headers as Record<string, string>) };
  if (options.body && !(options.body instanceof FormData)) headers["Content-Type"] = "application/json";
  if (token) headers.Authorization = `Bearer ${token}`;

  let res: Response;
  try {
    res = await fetch(`${API_BASE}${path}`, { ...options, headers });
  } catch {
    throw new ApiError("Can't reach the server. Is the API running?", 0);
  }
  const body = (await res.json().catch(() => ({}))) as Record<string, unknown>;
  if (!res.ok) {
    if (res.status === 401 && token) onUnauthorized?.();
    throw new ApiError(String(body.error ?? `Request failed (${res.status})`), res.status, !!body.conflict);
  }
  return body as T;
}

const json = (method: string, data?: unknown): RequestInit => ({
  method,
  body: data === undefined ? undefined : JSON.stringify(data),
});

const qs = (params: Record<string, string | number | null | undefined>) => {
  const p = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== "") p.set(k, String(v));
  const s = p.toString();
  return s ? `?${s}` : "";
};

// ── Shared types ──────────────────────────────────────────────────────────────

export type BookingStatus = "pending" | "confirmed" | "cancelled";

export interface VillaSettings {
  id: string;
  name: string;
  base_price: number;
  room_count: number;
  min_stay: number;
  currency: string;
  is_published?: boolean;
}

export interface Booking {
  id: number;
  villa_id: string;
  villa_name: string;
  guest_name: string;
  email: string;
  phone: string | null;
  check_in: string;
  check_out: string;
  nights: number;
  guests: number;
  total_price: number | null;
  message: string | null;
  admin_notes: string | null;
  room_number: number | null;
  status: BookingStatus;
  deposit_paid: boolean;
  source: string;
  created_at: string;
  updated_at: string;
}

export interface BlockedDate {
  id: number;
  villa_id: string;
  room_number: number | null;
  check_in: string;
  check_out: string;
  source: string;
  note: string | null;
  created_at: string;
}

/** Legacy shape still returned by the public /api/pricing.php (one row per night). */
export interface PricingRule {
  id?: number;
  villa_id: string;
  room_number: number | null;
  start_date: string;
  end_date: string;
  price: number;
  label: string | null;
  priority: number;
}

// ── Public ────────────────────────────────────────────────────────────────────

export interface BookingPayload {
  villa_id: string;
  villa_name?: string;
  guest_name: string;
  email: string;
  phone?: string;
  check_in: string;
  check_out: string;
  guests: number;
  message?: string;
  room_number?: number | null;
}

export interface Availability {
  villa_id: string;
  total_rooms: number;
  available_rooms: number[];
  booked_rooms: number[];
  available_count: number;
  fully_blocked: boolean;
}

export interface PriceDay {
  date: string;
  price: number;
  label: string | null;
}

export interface PricingResult {
  villa_id: string;
  room_number: number | null;
  nights: number;
  total_price: number;
  daily_prices: PriceDay[];
  currency: string;
}

export function submitBooking(payload: BookingPayload) {
  return request<{ success: boolean; booking_id: number; total_price: number; nights: number }>(
    "/api/book.php",
    json("POST", payload),
  );
}

export function checkAvailability(villaId: string, checkIn: string, checkOut: string) {
  return request<Availability>(`/api/availability.php${qs({ villa_id: villaId, check_in: checkIn, check_out: checkOut })}`);
}

/** Quote a stay. Multi-room villas quote one room unless `room` is given or `whole` is true. */
export function calculatePrice(villaId: string, checkIn: string, checkOut: string, room?: number | null, whole = false) {
  return request<PricingResult>(
    `/api/calculate-price.php${qs({ villa_id: villaId, check_in: checkIn, check_out: checkOut, room_number: room, whole: whole ? 1 : null })}`,
  );
}

export function getVillaSettings() {
  return request<VillaSettings[]>("/api/villas.php");
}

// ── Admin: auth & users ───────────────────────────────────────────────────────

export type AdminRole = "admin" | "staff";

export interface AdminUser {
  id: number;
  username: string;
  name: string;
  email: string | null;
  role: AdminRole;
  is_active: boolean;
  last_login_at: string | null;
  created_at: string;
}

export function adminLogin(username: string, password: string) {
  return request<{ token: string; expires_at: string; admin: AdminUser }>(
    "/api/admin/login.php",
    json("POST", { username, password }),
  );
}

export const adminLogout = (t: string) => request<{ success: boolean }>("/api/admin/logout.php", json("POST"), t);
export const getMe = (t: string) => request<AdminUser>("/api/admin/me.php", {}, t);
export const updateMe = (
  t: string,
  data: { name?: string; email?: string | null; current_password?: string; new_password?: string },
) => request<AdminUser>("/api/admin/me.php", json("PUT", data), t);

export const getUsers = (t: string) => request<AdminUser[]>("/api/admin/users.php", {}, t);
export const createUser = (
  t: string,
  data: { username: string; name: string; email?: string; password: string; role: AdminRole },
) => request<AdminUser>("/api/admin/users.php", json("POST", data), t);
export const updateUser = (
  t: string,
  id: number,
  data: Partial<{ name: string; email: string | null; role: AdminRole; is_active: boolean; password: string }>,
) => request<AdminUser>(`/api/admin/users.php?id=${id}`, json("PUT", data), t);
export const deleteUser = (t: string, id: number) =>
  request<{ success: boolean }>(`/api/admin/users.php?id=${id}`, json("DELETE"), t);

// ── Admin: reservations ───────────────────────────────────────────────────────

export interface AdminStats {
  counts: Record<BookingStatus | "total", number>;
  arrivals_next_7: number;
  in_house_today: number;
  confirmed_revenue_this_month: number;
  currency: string;
}

export const getStats = (t: string) => request<AdminStats>("/api/admin/stats.php", {}, t);

export const getBookings = (
  t: string,
  f: { status?: BookingStatus | "all"; villa_id?: string; q?: string; from?: string; to?: string } = {},
) => request<Booking[]>(`/api/admin/bookings.php${qs({ ...f, status: f.status === "all" ? undefined : f.status })}`, {}, t);

export type BookingInput = BookingPayload & {
  status?: BookingStatus;
  source?: string;
  total_price?: number | string | null;
  deposit_paid?: boolean;
  admin_notes?: string;
  /** Manual confirmed bookings: email the guest a confirmation. */
  notify_guest?: boolean;
  force?: boolean;
};

/** Status-changing responses say whether the guest was emailed. */
export type BookingWithEmail = Booking & { guest_emailed?: boolean };

export const createBooking = (t: string, data: BookingInput) =>
  request<BookingWithEmail>("/api/admin/bookings.php", json("POST", data), t);
export const editBooking = (t: string, id: number, data: Partial<BookingInput>) =>
  request<Booking>(`/api/admin/bookings.php?id=${id}`, json("PUT", data), t);
export const deleteBooking = (t: string, id: number) =>
  request<{ success: boolean }>(`/api/admin/bookings.php?id=${id}`, json("DELETE"), t);

export type BookingAction = "confirm" | "cancel" | "pending" | "toggle_deposit";
export const bookingAction = (t: string, id: number, action: BookingAction, opts: { force?: boolean; notify?: boolean } = {}) =>
  request<BookingWithEmail>("/api/admin/update-booking.php", json("POST", { id, action, ...opts }), t);

// ── Admin: availability ───────────────────────────────────────────────────────

export type DayStatus = "available" | "partial" | "booked" | "blocked";

export interface AvailabilityDay {
  date: string;
  status: DayStatus;
  rooms: { room: number; type: "booking" | "block"; id: number; label: string }[];
  free_rooms: number[];
  pending: number[];
}

export interface AvailabilityMonth {
  villa: VillaSettings;
  days: AvailabilityDay[];
  bookings: Booking[];
  blocks: BlockedDate[];
}

export const getAvailability = (t: string, villaId: string, month: string) =>
  request<AvailabilityMonth>(`/api/admin/availability.php${qs({ villa_id: villaId, month })}`, {}, t);

export const addBlock = (
  t: string,
  data: { villa_id: string; room_number?: number | null; check_in: string; check_out: string; source?: string; note?: string; force?: boolean },
) => request<BlockedDate>("/api/admin/blocked-dates.php", json("POST", data), t);
export const removeBlock = (t: string, id: number) =>
  request<{ success: boolean }>(`/api/admin/blocked-dates.php?id=${id}`, json("DELETE"), t);

// ── Admin: pricing ────────────────────────────────────────────────────────────

export interface PricingDay {
  date: string;
  price: number;
  label: string | null;
  custom: boolean;
  inherited: boolean;
  room_overrides: number;
}

export const getPricingMonth = (t: string, villaId: string, month: string, room = 0) =>
  request<{ villa: VillaSettings; room_number: number; days: PricingDay[] }>(
    `/api/admin/pricing.php${qs({ villa_id: villaId, month, room })}`,
    {},
    t,
  );

export const setPrices = (
  t: string,
  data: { villa_id: string; room_number?: number; start_date: string; end_date: string; price: number; label?: string; weekdays?: number[] },
) => request<{ success: boolean; updated: number }>("/api/admin/pricing.php", json("POST", data), t);

export const resetPrices = (t: string, data: { villa_id: string; room_number?: number; start_date: string; end_date: string }) =>
  request<{ success: boolean; reset: number }>("/api/admin/pricing.php", json("DELETE", data), t);

export const updateVillaSettings = (t: string, villaId: string, data: { base_price?: number; min_stay?: number }) =>
  request<VillaSettings>("/api/admin/pricing.php", json("PUT", { villa_id: villaId, ...data }), t);

// ── Admin: email ──────────────────────────────────────────────────────────────

export interface EmailSettings {
  driver: "smtp" | "mail" | "log" | "off";
  from: string;
  admin_recipients: string[];
  smtp_host: string | null;
  smtp_ready: boolean;
}

export const getEmailSettings = (t: string) => request<EmailSettings>("/api/admin/email.php", {}, t);
export const sendTestEmail = (t: string, to?: string) =>
  request<EmailSettings & { success: boolean; to: string; saved_as?: string }>("/api/admin/email.php", json("POST", { to }), t);

// ── Admin: properties ─────────────────────────────────────────────────────────

export type ListingType = "rent" | "sale";
export type PropertyType = "room" | "house" | "plot";
export type SaleStatus = "available" | "under_offer" | "sold";
export type LandUnit = "sqm" | "acres" | "hectares";

export interface Property {
  id: string;
  listing_type: ListingType;
  property_type: PropertyType;
  title: string;
  location: string | null;
  summary: string | null;
  description: string | null;
  features: string[];
  images: string[];
  bedrooms: number | null;
  bathrooms: number | null;
  base_price: number | null;
  room_count: number;
  min_stay: number;
  max_guests: number | null;
  sale_price: number | null;
  land_size: number | null;
  land_size_unit: LandUnit | null;
  floor_area_sqm: number | null;
  sale_status: SaleStatus;
  currency: string;
  is_published: boolean;
  sort_order: number;
  booking_count: number;
  created_at: string;
  updated_at: string | null;
}

export type PropertyInput = Partial<Omit<Property, "booking_count" | "created_at" | "updated_at">>;

/** Full URL for an uploaded image path like "uploads/properties/2026/11/x.jpg". */
export const imageUrl = (path: string) => `${API_BASE}/${path}`;

export const getProperties = (t: string, type?: ListingType) =>
  request<Property[]>(`/api/admin/properties.php${qs({ type })}`, {}, t);
export const createProperty = (t: string, data: PropertyInput) =>
  request<Property>("/api/admin/properties.php", json("POST", data), t);
export const updateProperty = (t: string, id: string, data: PropertyInput) =>
  request<Property>(`/api/admin/properties.php?id=${encodeURIComponent(id)}`, json("PUT", data), t);
export const deleteProperty = (t: string, id: string) =>
  request<{ success: boolean }>(`/api/admin/properties.php?id=${encodeURIComponent(id)}`, json("DELETE"), t);

export function uploadPropertyImage(t: string, file: File) {
  const fd = new FormData();
  fd.append("file", file);
  return request<{ path: string; width: number; height: number }>("/api/admin/property-images.php", { method: "POST", body: fd }, t);
}
