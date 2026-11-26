import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useEffect, useState } from "react";
import { ArrowLeft } from "lucide-react";
import heroImage from "@/assets/hero-villa.jpeg";
import { adminLogin, getMe } from "@/lib/api";
import { readToken, saveToken } from "@/components/admin/session";
import { errMsg } from "@/components/admin/shared";

export const Route = createFileRoute("/admin/login")({
  head: () => ({ meta: [{ title: "Sign in — Firstrose Admin" }, { name: "robots", content: "noindex, nofollow" }] }),
  component: LoginPage,
});

function LoginPage() {
  const navigate = useNavigate();
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  // Already signed in? Skip straight to the dashboard.
  useEffect(() => {
    const t = readToken();
    if (t) getMe(t).then(() => navigate({ to: "/admin", replace: true })).catch(() => saveToken(null));
  }, [navigate]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    setLoading(true);
    try {
      const { token } = await adminLogin(username.trim(), password);
      saveToken(token);
      navigate({ to: "/admin", replace: true });
    } catch (err) {
      setError(errMsg(err));
      setPassword("");
    } finally {
      setLoading(false);
    }
  }

  const input =
    "w-full rounded-lg border border-input bg-background px-4 py-2.5 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20";

  return (
    <div className="relative flex min-h-screen items-center justify-center overflow-hidden bg-zinc-900 px-4 py-20">
      {/* Background photo + overlay for contrast */}
      <img src={heroImage} alt="" aria-hidden="true" className="absolute inset-0 h-full w-full scale-105 object-cover" />
      <div className="absolute inset-0 bg-gradient-to-br from-zinc-950/80 via-zinc-900/55 to-zinc-950/80" />

      {/* Back to site */}
      <Link
        to="/"
        className="group absolute left-4 top-4 z-10 inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-4 py-2 text-sm font-medium text-white backdrop-blur-md transition hover:border-white/50 hover:bg-white/20 sm:left-6 sm:top-6"
      >
        <ArrowLeft className="h-4 w-4 transition-transform group-hover:-translate-x-1" />
        Back to site
      </Link>

      <div className="relative z-10 w-full max-w-sm rounded-2xl border border-white/20 bg-card/95 p-8 shadow-2xl backdrop-blur-sm">
        <p className="mb-1 font-serif text-2xl text-foreground">
          First<span className="text-primary">rose</span>
        </p>
        <p className="mb-8 text-sm text-muted-foreground">Sign in to the management dashboard</p>

        {error && (
          <p role="alert" className="mb-4 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-2.5 text-sm text-destructive">
            {error}
          </p>
        )}

        <form onSubmit={submit} className="space-y-4">
          <label className="block">
            <span className="mb-1.5 block text-sm font-medium text-foreground">Username or email</span>
            <input value={username} onChange={(e) => setUsername(e.target.value)} required autoFocus autoComplete="username" className={input} />
          </label>
          <label className="block">
            <span className="mb-1.5 block text-sm font-medium text-foreground">Password</span>
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" className={input} />
          </label>
          <button
            type="submit"
            disabled={loading}
            className="w-full rounded-full bg-primary py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60"
          >
            {loading ? "Signing in…" : "Sign in"}
          </button>
        </form>
      </div>

      <p className="absolute bottom-4 z-10 text-xs text-white/60">Galu Beach, Diani · Staff access only</p>
    </div>
  );
}
