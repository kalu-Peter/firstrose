import { useEffect, useState } from "react";
import { villas as staticVillas, type Villa } from "@/data/villas";
import { API_BASE, imageUrl, type Property } from "@/lib/api";

/** Published property (public /api/properties.php shape) → the Villa shape the site renders. */
export function propertyToVilla(p: Property): Villa {
  const known = staticVillas.find((v) => v.id === p.id);
  const uploaded = p.images.map(imageUrl);
  const images = uploaded.length > 0 ? uploaded : (known?.images ?? []);
  return {
    id: p.id,
    name: p.title,
    location: p.location ?? known?.location ?? "",
    price: Number(p.base_price ?? known?.price ?? 0),
    currency: p.currency === "USD" ? "USD" : "KSH",
    priceLabel: known?.priceLabel ?? (p.property_type === "room" ? "per room / night" : "/ night"),
    minStay: p.min_stay > 1 ? p.min_stay : undefined,
    monthlyDiscount: known?.monthlyDiscount,
    roomCount: p.room_count,
    beds: p.bedrooms ?? 0,
    baths: p.bathrooms ?? 0,
    guests: p.max_guests ?? 0,
    image: images[0] ?? known?.image ?? "",
    images,
    description: p.description || p.summary || known?.description || "",
  };
}

/** Published rentals from the backend. Throws if the API can't be reached. */
export async function fetchSiteVillas(): Promise<Villa[]> {
  const res = await fetch(`${API_BASE}/api/properties.php?type=rent`);
  if (!res.ok) throw new Error(`properties.php ${res.status}`);
  const list = (await res.json()) as Property[];
  return list.map(propertyToVilla);
}

/** One published rental, or null if it doesn't exist / isn't published. Throws on network errors. */
export async function fetchSiteVilla(id: string): Promise<Villa | null> {
  const res = await fetch(`${API_BASE}/api/properties.php?id=${encodeURIComponent(id)}`);
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`properties.php ${res.status}`);
  const p = (await res.json()) as Property;
  return p.listing_type === "rent" ? propertyToVilla(p) : null;
}

/**
 * Rentals shown on the public site: whatever the admin has published.
 * Starts with the bundled list (first paint / API offline) and swaps in the live list.
 */
export function useSiteVillas(): Villa[] {
  const [list, setList] = useState<Villa[]>(staticVillas);
  useEffect(() => {
    let alive = true;
    fetchSiteVillas()
      .then((v) => { if (alive) setList(v); })
      .catch(() => { /* keep the bundled list */ });
    return () => { alive = false; };
  }, []);
  return list;
}
