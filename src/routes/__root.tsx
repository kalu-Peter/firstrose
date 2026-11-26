import { Link, Outlet, createRootRoute, HeadContent, Scripts, useRouterState } from "@tanstack/react-router";

import appCss from "../styles.css?url";
import { SiteLayout } from "../components/SiteLayout";

function NotFoundComponent() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-background px-4">
      <div className="max-w-md text-center">
        <h1 className="text-7xl font-bold text-foreground">404</h1>
        <h2 className="mt-4 text-xl font-semibold text-foreground">Page not found</h2>
        <p className="mt-2 text-sm text-muted-foreground">
          The page you're looking for doesn't exist or has been moved.
        </p>
        <div className="mt-6">
          <Link
            to="/"
            className="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90"
          >
            Go home
          </Link>
        </div>
      </div>
    </div>
  );
}

export const Route = createRootRoute({
  head: () => ({
    meta: [
      { charSet: "utf-8" },
      { name: "viewport", content: "width=device-width, initial-scale=1" },
      { title: "Firstrose — Curated Coastal Villas" },
      { name: "description", content: "A stunning beachside villa in Diani Beach, Kenya — 10 minutes' walk to the ocean." },
      { name: "author", content: "Firstrose" },
      { name: "robots", content: "index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1" },
      { property: "og:title", content: "Firstrose — Curated Coastal Villas" },
      { property: "og:description", content: "A stunning beachside villa in Diani Beach, Kenya — 10 minutes' walk to the ocean." },
      { property: "og:type", content: "website" },
      { property: "og:site_name", content: "Firstrose" },
      { property: "og:locale", content: "en_US" },
      { property: "og:url", content: "https://firstrose.co.ke/" },
      { property: "og:image", content: "https://firstrose.co.ke/favicon.svg" },
      { property: "og:image:alt", content: "Firstrose villa logo" },
      { name: "twitter:card", content: "summary_large_image" },
      { name: "twitter:site", content: "@firstrose" },
      { name: "twitter:title", content: "Firstrose — Curated Coastal Villas" },
      { name: "twitter:description", content: "A stunning beachside villa in Diani Beach, Kenya — 10 minutes' walk to the ocean." },
      { name: "twitter:image", content: "https://firstrose.co.ke/favicon.svg" },
      { name: "twitter:image:alt", content: "Firstrose villa logo" },
    ],
    links: [
      { rel: "stylesheet", href: appCss },
      { rel: "icon", type: "image/x-icon", href: "/favicon.ico" },
      { rel: "icon", type: "image/png", sizes: "96x96", href: "/favicon-96x96.png" },
      { rel: "icon", type: "image/svg+xml", href: "/favicon.svg" },
      { rel: "apple-touch-icon", sizes: "180x180", href: "/apple-touch-icon.png" },
      { rel: "manifest", href: "/site.webmanifest" },
      { rel: "canonical", href: "https://firstrose.co.ke/" },
    ],
  }),
  shellComponent: RootShell,
  component: RootComponent,
  notFoundComponent: NotFoundComponent,
});

function RootShell({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en">
      <head>
        <HeadContent />
      </head>
      <body suppressHydrationWarning>
        {children}
        <Scripts />
      </body>
    </html>
  );
}

function RootComponent() {
  // The admin dashboard has its own chrome — no public header/footer/WhatsApp button
  const isAdmin = useRouterState({ select: (s) => s.location.pathname.startsWith("/admin") });
  return isAdmin ? <Outlet /> : <SiteLayout />;
}
