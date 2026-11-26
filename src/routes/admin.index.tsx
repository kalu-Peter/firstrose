import { createFileRoute, Link } from "@tanstack/react-router";
import { Building2, CalendarDays, ClipboardList, LogOut, Tag, Users } from "lucide-react";
import { Toaster } from "@/components/ui/sonner";
import { AdminSessionProvider, useSession } from "@/components/admin/session";
import { ReservationsTab } from "@/components/admin/ReservationsTab";
import { AvailabilityTab } from "@/components/admin/AvailabilityTab";
import { PricingTab } from "@/components/admin/PricingTab";
import { UsersTab } from "@/components/admin/UsersTab";
import { PropertiesTab } from "@/components/admin/PropertiesTab";

const TABS = [
  { id: "reservations", label: "Reservations", icon: ClipboardList, Component: ReservationsTab },
  { id: "availability", label: "Availability", icon: CalendarDays, Component: AvailabilityTab },
  { id: "pricing", label: "Pricing", icon: Tag, Component: PricingTab },
  { id: "properties", label: "Properties", icon: Building2, Component: PropertiesTab },
  { id: "users", label: "Users", icon: Users, Component: UsersTab },
] as const;

type TabId = (typeof TABS)[number]["id"];

export const Route = createFileRoute("/admin/")({
  validateSearch: (s: Record<string, unknown>): { tab?: TabId } =>
    TABS.some((t) => t.id === s.tab) ? { tab: s.tab as TabId } : {},
  head: () => ({ meta: [{ title: "Dashboard — Firstrose Admin" }, { name: "robots", content: "noindex, nofollow" }] }),
  component: () => (
    <AdminSessionProvider>
      <Dashboard />
      <Toaster position="top-right" richColors closeButton />
    </AdminSessionProvider>
  ),
});

function Dashboard() {
  const { tab = "reservations" } = Route.useSearch();
  const { admin, logout } = useSession();
  const Active = TABS.find((t) => t.id === tab)!.Component;

  return (
    <div className="min-h-screen bg-secondary/30">
      <header className="sticky top-0 z-40 border-b border-border/50 bg-background/90 backdrop-blur-sm">
        <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
          <Link to="/" className="font-serif text-lg text-foreground" title="View website">
            First<span className="text-primary">rose</span>{" "}
            <span className="font-sans text-sm font-normal text-muted-foreground">Admin</span>
          </Link>
          <div className="flex items-center gap-3">
            <span className="hidden text-right text-xs leading-tight text-muted-foreground sm:block">
              <span className="block font-medium text-foreground">{admin.name || admin.username}</span>
              <span className="capitalize">{admin.role}</span>
            </span>
            <button
              onClick={logout}
              className="inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-1.5 text-xs text-muted-foreground transition hover:border-destructive hover:text-destructive"
            >
              <LogOut className="h-3.5 w-3.5" /> Log out
            </button>
          </div>
        </div>
        <nav className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4 sm:px-6" aria-label="Dashboard sections">
          {TABS.map(({ id, label, icon: Icon }) => (
            <Link
              key={id}
              to="/admin"
              search={{ tab: id }}
              className={`-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm transition ${
                tab === id ? "border-primary font-medium text-foreground" : "border-transparent text-muted-foreground hover:text-foreground"
              }`}
            >
              <Icon className="h-4 w-4" /> {label}
            </Link>
          ))}
        </nav>
      </header>

      <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <Active key={tab} />
      </main>
    </div>
  );
}
