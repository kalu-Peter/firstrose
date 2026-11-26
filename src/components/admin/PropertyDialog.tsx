import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";
import { ChevronLeft, ChevronRight, ImagePlus, Star, X } from "lucide-react";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import {
  createProperty, deleteProperty, imageUrl, updateProperty, uploadPropertyImage,
  type LandUnit, type ListingType, type Property, type PropertyInput, type PropertyType, type SaleStatus,
} from "@/lib/api";
import { useSession } from "./session";
import { Btn, ErrorNote, Field, errMsg, inputCls } from "./shared";

export const TYPE_LABEL: Record<ListingType, Record<string, string>> = {
  rent: { room: "Rooms", house: "Full house" },
  sale: { house: "House", plot: "Plot" },
};
const TYPE_HINT: Record<string, string> = {
  "rent:room": "Rooms booked individually, like the upper-floor rooms. Guests can also book the whole set.",
  "rent:house": "The whole house is booked as one unit.",
  "sale:house": "A house or villa for sale.",
  "sale:plot": "A plot of land for sale.",
};
const FEATURE_SUGGESTIONS: Record<ListingType, string[]> = {
  rent: ["Swimming pool", "Wi-Fi", "Air conditioning", "Full kitchen", "Parking", "Garden", "Sea view", "Walk to the beach"],
  sale: ["Title deed ready", "Water connected", "Electricity", "Fenced", "Borehole", "Sea view", "Tarmac access", "Near the beach"],
};

type Form = {
  listing_type: ListingType; property_type: PropertyType; title: string; location: string; summary: string;
  description: string; features: string[]; images: string[]; bedrooms: string; bathrooms: string;
  base_price: string; room_count: string; min_stay: string; max_guests: string;
  sale_price: string; land_size: string; land_size_unit: LandUnit; floor_area_sqm: string; sale_status: SaleStatus;
  currency: string; is_published: boolean;
};

const str = (v: number | null | undefined) => (v === null || v === undefined ? "" : String(v));

function toForm(p: Property | null, listing: ListingType): Form {
  if (p) {
    return {
      listing_type: p.listing_type, property_type: p.property_type, title: p.title, location: p.location ?? "",
      summary: p.summary ?? "", description: p.description ?? "", features: p.features, images: p.images,
      bedrooms: str(p.bedrooms), bathrooms: str(p.bathrooms), base_price: str(p.base_price),
      room_count: String(p.room_count), min_stay: String(p.min_stay), max_guests: str(p.max_guests),
      sale_price: str(p.sale_price), land_size: str(p.land_size), land_size_unit: p.land_size_unit ?? "acres",
      floor_area_sqm: str(p.floor_area_sqm), sale_status: p.sale_status, currency: p.currency, is_published: p.is_published,
    };
  }
  return {
    listing_type: listing, property_type: listing === "rent" ? "house" : "plot", title: "", location: "Galu Beach, Diani",
    summary: "", description: "", features: [], images: [], bedrooms: "", bathrooms: "", base_price: "",
    room_count: "2", min_stay: "1", max_guests: "", sale_price: "", land_size: "", land_size_unit: "acres",
    floor_area_sqm: "", sale_status: "available", currency: "KSH", is_published: true,
  };
}

/** Empty strings → null so the API stores "not set" rather than 0. */
function toPayload(f: Form): PropertyInput {
  const n = (v: string) => (v.trim() === "" ? null : Number(v));
  return {
    listing_type: f.listing_type, property_type: f.property_type, title: f.title, location: f.location,
    summary: f.summary, description: f.description, features: f.features, images: f.images,
    bedrooms: n(f.bedrooms), bathrooms: n(f.bathrooms), currency: f.currency, is_published: f.is_published,
    ...(f.listing_type === "rent"
      ? { base_price: n(f.base_price), room_count: Number(f.room_count) || 1, min_stay: Number(f.min_stay) || 1, max_guests: n(f.max_guests) }
      : { sale_price: n(f.sale_price), land_size: n(f.land_size), land_size_unit: f.land_size_unit, floor_area_sqm: n(f.floor_area_sqm), sale_status: f.sale_status }),
  };
}

export function PropertyDialog({ open, property, initialListing = "rent", onClose, onSaved }: {
  open: boolean;
  property: Property | null;
  initialListing?: ListingType;
  onClose: () => void;
  onSaved: () => void;
}) {
  const { token, admin } = useSession();
  const [form, setForm] = useState<Form>(() => toForm(property, initialListing));
  const [featureInput, setFeatureInput] = useState("");
  const [uploading, setUploading] = useState<{ done: number; total: number } | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const fileRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (open) {
      setForm(toForm(property, initialListing));
      setFeatureInput("");
      setError("");
    }
  }, [open, property, initialListing]);

  const set = <K extends keyof Form>(k: K, v: Form[K]) => setForm((f) => ({ ...f, [k]: v }));
  const isRent = form.listing_type === "rent";
  const isPlot = form.property_type === "plot";
  const editing = !!property;

  function setListing(lt: ListingType) {
    setForm((f) => ({ ...f, listing_type: lt, property_type: lt === "rent" ? "house" : "plot" }));
  }

  function addFeature(raw: string) {
    const items = raw.split(",").map((s) => s.trim()).filter(Boolean);
    if (!items.length) return;
    setForm((f) => ({ ...f, features: [...new Set([...f.features, ...items])] }));
    setFeatureInput("");
  }

  async function upload(files: FileList | null) {
    if (!files?.length) return;
    const list = Array.from(files);
    setUploading({ done: 0, total: list.length });
    for (const [i, file] of list.entries()) {
      try {
        const { path } = await uploadPropertyImage(token, file);
        setForm((f) => ({ ...f, images: [...f.images, path] }));
      } catch (e) {
        toast.error(`${file.name}: ${errMsg(e)}`);
      }
      setUploading({ done: i + 1, total: list.length });
    }
    setUploading(null);
    if (fileRef.current) fileRef.current.value = "";
  }

  function moveImage(i: number, to: number) {
    setForm((f) => {
      const imgs = [...f.images];
      const [m] = imgs.splice(i, 1);
      imgs.splice(Math.max(0, Math.min(imgs.length, to)), 0, m);
      return { ...f, images: imgs };
    });
  }

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError("");
    try {
      const saved = property ? await updateProperty(token, property.id, toPayload(form)) : await createProperty(token, toPayload(form));
      toast.success(property ? "Property updated" : `“${saved.title}” added`, {
        description: !property && saved.listing_type === "rent" ? "It's now bookable in Reservations, Availability and Pricing." : undefined,
      });
      onSaved();
      onClose();
    } catch (err) {
      setError(errMsg(err));
    } finally {
      setSaving(false);
    }
  }

  async function remove() {
    if (!property || !confirm(`Delete “${property.title}” permanently, including its photos?`)) return;
    try {
      await deleteProperty(token, property.id);
      toast.success("Property deleted");
      onSaved();
      onClose();
    } catch (err) {
      setError(errMsg(err));
    }
  }

  const priceLabel = isRent
    ? form.property_type === "room" ? `Price per room per night (${form.currency})` : `Price per night (${form.currency})`
    : `Sale price (${form.currency})`;

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[94vh] max-w-3xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="font-serif text-xl">{editing ? `Edit “${property.title}”` : "Add property"}</DialogTitle>
          <DialogDescription>
            {editing ? `ID: ${property.id}` : "List a villa unit for rent, or a house or plot for sale."}
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={save} className="space-y-6">
          <ErrorNote>{error}</ErrorNote>

          {/* Listing + type */}
          <section className="space-y-3">
            {!editing && (
              <div className="grid grid-cols-2 gap-3">
                {(["rent", "sale"] as ListingType[]).map((lt) => (
                  <button
                    key={lt}
                    type="button"
                    onClick={() => setListing(lt)}
                    className={`rounded-xl border-2 p-4 text-left transition ${form.listing_type === lt ? "border-primary bg-primary/5" : "border-border hover:border-primary/40"}`}
                  >
                    <p className="font-medium text-foreground">{lt === "rent" ? "For rent" : "For sale"}</p>
                    <p className="mt-0.5 text-xs text-muted-foreground">{lt === "rent" ? "Villa unit: rooms or a full house. Bookable by night." : "A house or a plot of land."}</p>
                  </button>
                ))}
              </div>
            )}
            <div>
              <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                {editing ? (isRent ? "For rent" : "For sale") + " · type" : "Type"}
              </p>
              <div className="flex flex-wrap gap-2">
                {(Object.keys(TYPE_LABEL[form.listing_type]) as PropertyType[]).map((t) => (
                  <button
                    key={t}
                    type="button"
                    onClick={() => set("property_type", t)}
                    className={`rounded-full px-4 py-1.5 text-sm font-medium transition ${form.property_type === t ? "bg-primary text-primary-foreground" : "bg-background ring-1 ring-border hover:ring-primary/50"}`}
                  >
                    {TYPE_LABEL[form.listing_type][t]}
                  </button>
                ))}
              </div>
              <p className="mt-1.5 text-xs text-muted-foreground">{TYPE_HINT[`${form.listing_type}:${form.property_type}`]}</p>
            </div>
          </section>

          {/* Basics */}
          <section className="grid gap-3 sm:grid-cols-2">
            <Field label="Title" className="sm:col-span-2">
              <input required maxLength={150} value={form.title} onChange={(e) => set("title", e.target.value)} placeholder={isRent ? "e.g. Garden Cottage" : "e.g. Half-acre plot near Galu Beach"} className={inputCls} />
            </Field>
            <Field label="Location"><input maxLength={150} value={form.location} onChange={(e) => set("location", e.target.value)} className={inputCls} /></Field>
            <Field label="Short summary" hint="one line for cards"><input maxLength={255} value={form.summary} onChange={(e) => set("summary", e.target.value)} className={inputCls} /></Field>
            <Field label="Description" className="sm:col-span-2">
              <textarea rows={4} value={form.description} onChange={(e) => set("description", e.target.value)} className={inputCls} />
            </Field>
          </section>

          {/* Pricing & details */}
          <section className="rounded-xl border border-border/60 bg-secondary/25 p-4">
            <p className="mb-3 text-sm font-medium text-foreground">{isRent ? "Rental details" : "Sale details"}</p>
            <div className="grid gap-3 sm:grid-cols-3">
              <Field label={priceLabel} hint={isRent ? undefined : "blank = on request"} className="sm:col-span-2">
                <input
                  type="number" min={1} step="any" required={isRent}
                  value={isRent ? form.base_price : form.sale_price}
                  onChange={(e) => set(isRent ? "base_price" : "sale_price", e.target.value)}
                  className={inputCls}
                />
              </Field>
              <Field label="Currency">
                <select value={form.currency} onChange={(e) => set("currency", e.target.value)} className={inputCls}>
                  {["KSH", "USD", "EUR"].map((c) => <option key={c}>{c}</option>)}
                </select>
              </Field>

              {isRent ? (
                <>
                  {form.property_type === "room" && (
                    <Field label="Number of rooms" hint="booked individually">
                      <input type="number" min={1} max={20} required value={form.room_count} onChange={(e) => set("room_count", e.target.value)} className={inputCls} />
                    </Field>
                  )}
                  <Field label="Minimum stay (nights)"><input type="number" min={1} max={60} value={form.min_stay} onChange={(e) => set("min_stay", e.target.value)} className={inputCls} /></Field>
                  <Field label="Max guests"><input type="number" min={1} max={100} value={form.max_guests} onChange={(e) => set("max_guests", e.target.value)} className={inputCls} /></Field>
                </>
              ) : (
                <>
                  <Field label="Status">
                    <select value={form.sale_status} onChange={(e) => set("sale_status", e.target.value as SaleStatus)} className={inputCls}>
                      <option value="available">Available</option>
                      <option value="under_offer">Under offer</option>
                      <option value="sold">Sold</option>
                    </select>
                  </Field>
                  <Field label="Land size">
                    <div className="flex gap-2">
                      <input type="number" min={0} step="any" value={form.land_size} onChange={(e) => set("land_size", e.target.value)} className={inputCls} />
                      <select value={form.land_size_unit} onChange={(e) => set("land_size_unit", e.target.value as LandUnit)} className={`${inputCls} !w-28`}>
                        <option value="acres">acres</option>
                        <option value="hectares">hectares</option>
                        <option value="sqm">m²</option>
                      </select>
                    </div>
                  </Field>
                  {!isPlot && (
                    <Field label="Floor area (m²)"><input type="number" min={0} step="any" value={form.floor_area_sqm} onChange={(e) => set("floor_area_sqm", e.target.value)} className={inputCls} /></Field>
                  )}
                </>
              )}
              {!isPlot && (
                <>
                  <Field label="Bedrooms"><input type="number" min={0} max={50} value={form.bedrooms} onChange={(e) => set("bedrooms", e.target.value)} className={inputCls} /></Field>
                  <Field label="Bathrooms"><input type="number" min={0} max={50} value={form.bathrooms} onChange={(e) => set("bathrooms", e.target.value)} className={inputCls} /></Field>
                </>
              )}
            </div>
          </section>

          {/* Features */}
          <section>
            <p className="mb-1.5 text-xs font-medium text-muted-foreground">Features</p>
            <div className="flex flex-wrap gap-1.5">
              {form.features.map((f) => (
                <span key={f} className="inline-flex items-center gap-1 rounded-full bg-secondary px-3 py-1 text-xs text-foreground">
                  {f}
                  <button type="button" aria-label={`Remove ${f}`} onClick={() => set("features", form.features.filter((x) => x !== f))} className="text-muted-foreground hover:text-destructive">
                    <X className="h-3 w-3" />
                  </button>
                </span>
              ))}
            </div>
            <input
              value={featureInput}
              onChange={(e) => setFeatureInput(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter" || e.key === ",") { e.preventDefault(); addFeature(featureInput); }
              }}
              onBlur={() => addFeature(featureInput)}
              placeholder="Type a feature and press Enter"
              className={`${inputCls} mt-2`}
            />
            <div className="mt-2 flex flex-wrap gap-1.5">
              {FEATURE_SUGGESTIONS[form.listing_type].filter((s) => !form.features.includes(s)).map((s) => (
                <button key={s} type="button" onClick={() => addFeature(s)} className="rounded-full border border-dashed border-border px-2.5 py-0.5 text-xs text-muted-foreground hover:border-primary hover:text-foreground">
                  + {s}
                </button>
              ))}
            </div>
          </section>

          {/* Photos */}
          <section>
            <div className="mb-1.5 flex items-center justify-between">
              <p className="text-xs font-medium text-muted-foreground">Photos <span className="font-normal">(first photo is the cover)</span></p>
              {uploading && <p className="text-xs text-muted-foreground">Uploading {uploading.done + 1 > uploading.total ? uploading.total : uploading.done + 1} of {uploading.total}…</p>}
            </div>
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
              {form.images.map((img, i) => (
                <div key={img} className="group relative aspect-[4/3] overflow-hidden rounded-lg border border-border bg-secondary">
                  <img src={imageUrl(img)} alt="" className="h-full w-full object-cover" loading="lazy" />
                  {i === 0 && <span className="absolute left-1.5 top-1.5 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-medium text-white">Cover</span>}
                  <div className="absolute inset-x-0 bottom-0 flex justify-between bg-gradient-to-t from-black/70 to-transparent p-1.5 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100">
                    <div className="flex gap-1">
                      <IconBtn label="Move left" disabled={i === 0} onClick={() => moveImage(i, i - 1)}><ChevronLeft className="h-3.5 w-3.5" /></IconBtn>
                      <IconBtn label="Move right" disabled={i === form.images.length - 1} onClick={() => moveImage(i, i + 1)}><ChevronRight className="h-3.5 w-3.5" /></IconBtn>
                      {i > 0 && <IconBtn label="Make cover" onClick={() => moveImage(i, 0)}><Star className="h-3.5 w-3.5" /></IconBtn>}
                    </div>
                    <IconBtn label="Remove photo" onClick={() => set("images", form.images.filter((x) => x !== img))}><X className="h-3.5 w-3.5" /></IconBtn>
                  </div>
                </div>
              ))}
              <button
                type="button"
                onClick={() => fileRef.current?.click()}
                disabled={!!uploading}
                className="flex aspect-[4/3] flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-border text-xs text-muted-foreground transition hover:border-primary hover:text-foreground disabled:opacity-50"
              >
                <ImagePlus className="h-5 w-5" />
                Add photos
              </button>
            </div>
            <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={(e) => upload(e.target.files)} />
            <p className="mt-1.5 text-xs text-muted-foreground">JPEG, PNG or WebP, up to 10 MB each. Large photos are resized automatically.</p>
          </section>

          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={form.is_published} onChange={(e) => set("is_published", e.target.checked)} />
            Published <span className="text-muted-foreground">{isRent ? "(guests can book it)" : "(visible on the website)"}</span>
          </label>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-4">
            {editing && admin.role === "admin" ? <Btn variant="danger" size="sm" onClick={remove}>Delete property</Btn> : <span />}
            <div className="flex gap-2">
              <Btn variant="outline" onClick={onClose}>Cancel</Btn>
              <Btn type="submit" disabled={saving || !!uploading}>{saving ? "Saving…" : editing ? "Save changes" : "Add property"}</Btn>
            </div>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function IconBtn({ label, children, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { label: string }) {
  return (
    <button type="button" aria-label={label} title={label} {...props} className="rounded-full bg-white/90 p-1 text-zinc-800 transition hover:bg-white disabled:opacity-30">
      {children}
    </button>
  );
}
