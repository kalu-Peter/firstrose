import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { Bath, BedDouble, Building2, CalendarCheck, EyeOff, LandPlot, MapPin, Plus, Ruler, Users } from "lucide-react";
import { getProperties, imageUrl, updateProperty, type ListingType, type Property } from "@/lib/api";
import { villas as siteVillas } from "@/data/villas";
import { useSession } from "./session";
import { PropertyDialog, TYPE_LABEL } from "./PropertyDialog";
import { Btn, ErrorNote, Panel, errMsg, money } from "./shared";

type Filter = "all" | ListingType;

const SALE_BADGE = {
  available: null,
  under_offer: "bg-amber-500 text-white",
  sold: "bg-zinc-800 text-white",
} as const;

/** Cover image: first uploaded photo, else the photo the website already uses for that villa. */
function coverFor(p: Property): string | null {
  if (p.images[0]) return imageUrl(p.images[0]);
  return siteVillas.find((v) => v.id === p.id)?.image ?? null;
}

function priceLine(p: Property) {
  if (p.listing_type === "rent") {
    return `${money(p.base_price, p.currency)} ${p.property_type === "room" ? "/ room / night" : "/ night"}`;
  }
  return p.sale_price ? money(p.sale_price, p.currency) : "Price on request";
}

export function PropertiesTab() {
  const { token, reloadVillas } = useSession();
  const [filter, setFilter] = useState<Filter>("all");
  const [items, setItems] = useState<Property[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [dialog, setDialog] = useState<{ open: boolean; property: Property | null; listing: ListingType }>({ open: false, property: null, listing: "rent" });

  const load = useCallback(async () => {
    setError("");
    try {
      setItems(await getProperties(token));
    } catch (e) {
      setError(errMsg(e));
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => { load(); }, [load]);

  function afterSave() {
    load();
    reloadVillas(); // rentals feed the Reservations / Availability / Pricing tabs
  }

  async function togglePublish(p: Property) {
    try {
      await updateProperty(token, p.id, { is_published: !p.is_published });
      toast.success(p.is_published ? `“${p.title}” hidden from the website` : `“${p.title}” published`);
      afterSave();
    } catch (e) {
      toast.error(errMsg(e));
    }
  }

  const counts = { all: items.length, rent: items.filter((p) => p.listing_type === "rent").length, sale: items.filter((p) => p.listing_type === "sale").length };
  const shown = filter === "all" ? items : items.filter((p) => p.listing_type === filter);

  return (
    <div className="space-y-6">
      <Panel
        title="Properties"
        subtitle="Villa units for rent (rooms or full houses) and houses or plots for sale."
        actions={
          <div className="flex gap-2">
            <Btn variant="outline" onClick={() => setDialog({ open: true, property: null, listing: "sale" })}><Plus className="h-4 w-4" /> For sale</Btn>
            <Btn onClick={() => setDialog({ open: true, property: null, listing: "rent" })}><Plus className="h-4 w-4" /> For rent</Btn>
          </div>
        }
      >
        <div className="flex flex-wrap gap-1 border-b border-border/60 px-5 py-3">
          {([["all", "All"], ["rent", "For rent"], ["sale", "For sale"]] as [Filter, string][]).map(([k, label]) => (
            <button
              key={k}
              onClick={() => setFilter(k)}
              className={`rounded-full px-3.5 py-1.5 text-sm transition ${filter === k ? "bg-primary text-primary-foreground" : "text-muted-foreground hover:bg-secondary hover:text-foreground"}`}
            >
              {label} <span className="ml-0.5 opacity-70">{counts[k]}</span>
            </button>
          ))}
        </div>

        {error && <div className="px-5 pt-4"><ErrorNote>{error}</ErrorNote></div>}

        {loading ? (
          <p className="px-5 py-14 text-center text-sm text-muted-foreground">Loading…</p>
        ) : shown.length === 0 ? (
          <div className="px-5 py-14 text-center">
            <p className="text-sm text-muted-foreground">{filter === "sale" ? "No properties for sale yet." : "No properties yet."}</p>
            <Btn className="mt-4" onClick={() => setDialog({ open: true, property: null, listing: filter === "sale" ? "sale" : "rent" })}>
              <Plus className="h-4 w-4" /> Add property
            </Btn>
          </div>
        ) : (
          <div className="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-3">
            {shown.map((p) => {
              const cover = coverFor(p);
              const saleBadge = p.listing_type === "sale" ? SALE_BADGE[p.sale_status] : null;
              return (
                <article key={p.id} className={`flex flex-col overflow-hidden rounded-xl border border-border bg-background transition hover:shadow-md ${p.is_published ? "" : "opacity-75"}`}>
                  <button onClick={() => setDialog({ open: true, property: p, listing: p.listing_type })} className="relative block aspect-[16/10] w-full overflow-hidden bg-secondary text-left">
                    {cover ? (
                      <img src={cover} alt={p.title} className="absolute inset-0 h-full w-full object-cover" loading="lazy" />
                    ) : (
                      <div className="flex h-full items-center justify-center text-muted-foreground">
                        {p.property_type === "plot" ? <LandPlot className="h-10 w-10" /> : <Building2 className="h-10 w-10" />}
                      </div>
                    )}
                    <div className="absolute left-2 top-2 flex flex-wrap gap-1">
                      <span className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${p.listing_type === "rent" ? "bg-emerald-600 text-white" : "bg-sky-600 text-white"}`}>
                        {p.listing_type === "rent" ? "For rent" : "For sale"}
                      </span>
                      <span className="rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-medium text-zinc-800">
                        {TYPE_LABEL[p.listing_type][p.property_type]}{p.property_type === "room" ? ` · ${p.room_count}` : ""}
                      </span>
                    </div>
                    <div className="absolute right-2 top-2 flex gap-1">
                      {saleBadge && <span className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${saleBadge}`}>{p.sale_status === "sold" ? "Sold" : "Under offer"}</span>}
                      {!p.is_published && <span className="inline-flex items-center gap-1 rounded-full bg-zinc-900/80 px-2.5 py-0.5 text-[11px] font-medium text-white"><EyeOff className="h-3 w-3" /> Hidden</span>}
                    </div>
                  </button>

                  <div className="flex flex-1 flex-col p-4">
                    <h3 className="font-serif text-lg leading-snug text-foreground">{p.title}</h3>
                    {p.location && <p className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground"><MapPin className="h-3 w-3" /> {p.location}</p>}
                    <p className="mt-2 font-medium tabular-nums text-foreground">{priceLine(p)}</p>
                    <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
                      {p.bedrooms !== null && <span className="flex items-center gap-1"><BedDouble className="h-3.5 w-3.5" /> {p.bedrooms} bed</span>}
                      {p.bathrooms !== null && <span className="flex items-center gap-1"><Bath className="h-3.5 w-3.5" /> {p.bathrooms} bath</span>}
                      {p.max_guests !== null && p.listing_type === "rent" && <span className="flex items-center gap-1"><Users className="h-3.5 w-3.5" /> {p.max_guests} guests</span>}
                      {p.land_size !== null && <span className="flex items-center gap-1"><Ruler className="h-3.5 w-3.5" /> {p.land_size} {p.land_size_unit === "sqm" ? "m²" : p.land_size_unit}</span>}
                      {p.floor_area_sqm !== null && <span className="flex items-center gap-1"><Building2 className="h-3.5 w-3.5" /> {p.floor_area_sqm} m²</span>}
                      {p.listing_type === "rent" && <span className="flex items-center gap-1"><CalendarCheck className="h-3.5 w-3.5" /> {p.booking_count} booking{p.booking_count === 1 ? "" : "s"}</span>}
                    </div>
                    <div className="mt-auto flex gap-2 pt-4">
                      <Btn variant="outline" size="sm" className="flex-1" onClick={() => setDialog({ open: true, property: p, listing: p.listing_type })}>Edit</Btn>
                      <Btn variant="ghost" size="sm" onClick={() => togglePublish(p)}>{p.is_published ? "Hide" : "Publish"}</Btn>
                    </div>
                  </div>
                </article>
              );
            })}
          </div>
        )}
      </Panel>

      <PropertyDialog
        open={dialog.open}
        property={dialog.property}
        initialListing={dialog.listing}
        onClose={() => setDialog((d) => ({ ...d, open: false }))}
        onSaved={afterSave}
      />
    </div>
  );
}
