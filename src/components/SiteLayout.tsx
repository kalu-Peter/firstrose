import { useState, useEffect } from "react";
import { Link, Outlet } from "@tanstack/react-router";
import { whatsappUrl, WHATSAPP_GREETING, SITE_URL } from "@/lib/config";

function GlobalSEO() {
  useEffect(() => {
    const title = "Firstrose — Curated coastal villas";
    const description = "Curated coastal villas for unforgettable escapes in Diani Beach, Kenya.";
    const url = SITE_URL + (typeof window !== "undefined" ? window.location.pathname : "/");
    const image = SITE_URL + "/assets/images/og-image.jpg";

    try {
      document.title = title;

      const ensureMeta = (attr: string, name: string, content: string) => {
        const selector = `meta[${attr}="${name}"]`;
        let el = document.querySelector(selector) as HTMLMetaElement | null;
        if (!el) {
          el = document.createElement("meta");
          el.setAttribute(attr, name);
          document.head.appendChild(el);
        }
        el.setAttribute("content", content);
      };

      ensureMeta("name", "description", description);
      ensureMeta("name", "robots", "index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1");

      ensureMeta("property", "og:title", title);
      ensureMeta("property", "og:description", description);
      ensureMeta("property", "og:type", "website");
      ensureMeta("property", "og:site_name", "Firstrose");
      ensureMeta("property", "og:locale", "en_US");
      ensureMeta("property", "og:url", url);
      ensureMeta("property", "og:image", image);

      ensureMeta("name", "twitter:site", "@firstrose");

      ensureMeta("name", "twitter:card", "summary_large_image");
      ensureMeta("name", "twitter:title", title);
      ensureMeta("name", "twitter:description", description);
      ensureMeta("name", "twitter:image", image);

      let canonical = document.querySelector('link[rel="canonical"]') as HTMLLinkElement | null;
      if (!canonical) {
        canonical = document.createElement("link");
        canonical.setAttribute("rel", "canonical");
        document.head.appendChild(canonical);
      }
      canonical.setAttribute("href", url);

      const ld = {
        "@context": "https://schema.org",
        "@type": "Organization",
        url: SITE_URL,
        name: "Firstrose",
        logo: SITE_URL + "/favicon.svg",
        sameAs: [],
      };

      let script = document.querySelector('script[type="application/ld+json"][data-generated="firstrose"]') as HTMLScriptElement | null;
      if (!script) {
        script = document.createElement("script");
        script.type = "application/ld+json";
        script.setAttribute("data-generated", "firstrose");
        document.head.appendChild(script);
      }
      script.textContent = JSON.stringify(ld);
    } catch (e) {
      // ignore errors in DOM manipulation
    }
  }, []);

  return null;
}

function Header() {
  const [open, setOpen] = useState(false);

  const navItems = [
    { to: "/", label: "Home" },
    { to: "/villas", label: "Villas" },
    { to: "/about", label: "About" },
    { to: "/contact", label: "Book Now" },
  ] as const;

  return (
    <header className="sticky top-0 z-50 w-full bg-zinc-900 border-b border-white/10">
      <div className="mx-auto flex h-16 max-w-7xl items-center justify-between px-6">
        {/* Logo */}
        <Link to="/" className="flex items-center gap-2 font-serif text-xl tracking-tight text-white">
          <img src="/favicon.svg" alt="Firstrose" className="h-8 w-8" />
          Firstrose
        </Link>

        {/* Desktop nav */}
        <nav className="hidden items-center gap-8 md:flex">
          {navItems.map((item) => (
            <Link
              key={item.to}
              to={item.to}
              className="text-sm text-zinc-300 transition-colors hover:text-white"
              activeProps={{ className: "text-white text-sm font-semibold" }}
              activeOptions={{ exact: item.to === "/" }}
            >
              {item.label}
            </Link>
          ))}
        </nav>

        {/* Mobile hamburger button */}
        <button
          className="md:hidden text-white p-2 rounded-md hover:bg-white/10 transition-colors"
          onClick={() => setOpen((v) => !v)}
          aria-label="Toggle menu"
        >
          {open ? (
            <svg className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth={2} viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          ) : (
            <svg className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth={2} viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          )}
        </button>
      </div>

      {/* Mobile dropdown menu */}
      {open && (
        <nav className="md:hidden bg-zinc-900 border-t border-white/10 px-6 py-4 flex flex-col gap-1">
          {navItems.map((item) => (
            <Link
              key={item.to}
              to={item.to}
              onClick={() => setOpen(false)}
              className="text-sm text-zinc-300 hover:text-white hover:bg-white/5 rounded-md px-3 py-2.5 transition-colors"
              activeProps={{ className: "text-white font-semibold bg-white/10 text-sm rounded-md px-3 py-2.5" }}
              activeOptions={{ exact: item.to === "/" }}
            >
              {item.label}
            </Link>
          ))}
        </nav>
      )}
    </header>
  );
}

function Footer() {
  return (
    <footer className="bg-zinc-900 border-t border-white/10">
      <div className="mx-auto max-w-7xl px-6 py-12">
        <div className="grid gap-8 md:grid-cols-3">
          <div>
            <div className="flex items-center gap-2">
              <img src="/favicon.svg" alt="Firstrose" className="h-7 w-7" />
              <h3 className="font-serif text-lg text-white">Firstrose</h3>
            </div>
            <p className="mt-2 text-sm text-zinc-400">
              Curated coastal villas for unforgettable escapes.
            </p>
          </div>
          <div>
            <h4 className="text-sm font-medium text-white">Contact</h4>
            <p className="mt-2 text-sm text-zinc-400">info@firstrose.co.ke</p>
            <p className="text-sm text-zinc-400">+254 757 541 073</p>
          </div>
          <div>
            <h4 className="text-sm font-medium text-white">Find us</h4>
            <p className="mt-2 text-sm text-zinc-400">Galu Beach, Diani, Kenya</p>
            <div className="mt-3 overflow-hidden rounded-lg">
              <iframe
                title="Firstrose location"
                src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3978.297290135709!2d39.55213530977616!3d-4.355231946662163!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x18404ff7a37c6c7f%3A0xced0c5a90d4fc19e!2sfirstrose%20Villa!5e0!3m2!1sen!2ske!4v1778239787513!5m2!1sen!2ske"
                width="100%"
                height="160"
                style={{ border: 0 }}
                allowFullScreen
                loading="lazy"
                referrerPolicy="no-referrer-when-downgrade"
              />
            </div>
          </div>
        </div>
        <div className="mt-10 flex flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 text-xs text-zinc-500 sm:flex-row">
          <span>© {new Date().getFullYear()} Firstrose. All rights reserved.</span>
          <Link
            to="/admin/login"
            rel="nofollow"
            className="inline-flex items-center gap-1.5 rounded-full border border-white/15 px-3 py-1 text-zinc-400 transition hover:border-white/40 hover:text-white"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="h-3.5 w-3.5" aria-hidden="true">
              <rect x="4" y="11" width="16" height="10" rx="2" />
              <path d="M8 11V7a4 4 0 0 1 8 0v4" />
            </svg>
            Admin login
          </Link>
        </div>
      </div>
    </footer>
  );
}

function WhatsAppFloat() {
  return (
    <a
      href={whatsappUrl(WHATSAPP_GREETING)}
      target="_blank"
      rel="noopener noreferrer"
      aria-label="Chat on WhatsApp"
      className="fixed bottom-6 right-6 z-50 flex h-14 w-14 items-center justify-center rounded-full shadow-lg transition-transform hover:scale-110 active:scale-95"
      style={{ backgroundColor: "#25D366" }}
    >
      <svg viewBox="0 0 24 24" fill="white" className="h-7 w-7">
        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
      </svg>
    </a>
  );
}

export function SiteLayout() {
  return (
    <div className="flex min-h-screen flex-col">
      <GlobalSEO />
      <Header />
      <main className="flex-1">
        <Outlet />
      </main>
      <Footer />
      <WhatsAppFloat />
    </div>
  );
}
