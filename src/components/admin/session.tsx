import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { useNavigate } from "@tanstack/react-router";
import { adminLogout, getMe, getVillaSettings, setUnauthorizedHandler, type AdminUser, type VillaSettings } from "@/lib/api";
import { villas as staticVillas } from "@/data/villas";

const TOKEN_KEY = "fr_admin_token";

export function readToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}
export function saveToken(token: string | null) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* storage unavailable */
  }
}

interface Session {
  token: string;
  admin: AdminUser;
  setAdmin: (a: AdminUser) => void;
  villas: VillaSettings[];
  reloadVillas: () => void;
  logout: () => Promise<void>;
}

const Ctx = createContext<Session | null>(null);

export function useSession(): Session {
  const s = useContext(Ctx);
  if (!s) throw new Error("useSession must be used inside <AdminSessionProvider>");
  return s;
}

/** Fallback so the dashboard renders even before /api/villas.php answers. */
const FALLBACK_VILLAS: VillaSettings[] = staticVillas.map((v) => ({
  id: v.id,
  name: v.name,
  base_price: v.price,
  room_count: v.id === "3bed-upper-floor" ? 3 : 1,
  min_stay: v.minStay ?? 1,
  currency: v.currency ?? "KSH",
}));

/** Guards the dashboard: redirects to /admin/login when there is no valid session. */
export function AdminSessionProvider({ children }: { children: ReactNode }) {
  const navigate = useNavigate();
  const [token, setToken] = useState<string | null>(null);
  const [admin, setAdmin] = useState<AdminUser | null>(null);
  const [villas, setVillas] = useState<VillaSettings[]>(FALLBACK_VILLAS);

  const toLogin = useCallback(() => {
    saveToken(null);
    navigate({ to: "/admin/login", replace: true });
  }, [navigate]);

  const reloadVillas = useCallback(() => {
    // Keep the same order as the public site
    const order = staticVillas.map((v) => v.id);
    getVillaSettings()
      .then((list) => {
        const rank = (id: string) => (order.indexOf(id) === -1 ? 999 : order.indexOf(id));
        setVillas([...list].sort((a, b) => rank(a.id) - rank(b.id)));
      })
      .catch(() => {});
  }, []);

  useEffect(() => {
    const t = readToken();
    if (!t) return toLogin();
    setUnauthorizedHandler(toLogin);
    getMe(t)
      .then((me) => {
        setToken(t);
        setAdmin(me);
      })
      .catch(toLogin);
    reloadVillas();
    return () => setUnauthorizedHandler(null);
  }, [toLogin, reloadVillas]);

  const logout = useCallback(async () => {
    if (token) await adminLogout(token).catch(() => {});
    toLogin();
  }, [token, toLogin]);

  if (!token || !admin) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-secondary/30 text-sm text-muted-foreground">
        Loading dashboard…
      </div>
    );
  }

  return (
    <Ctx.Provider value={{ token, admin, setAdmin, villas, reloadVillas, logout }}>{children}</Ctx.Provider>
  );
}
