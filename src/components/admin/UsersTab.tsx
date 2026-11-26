import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import {
  createUser, deleteUser, getEmailSettings, getUsers, sendTestEmail, updateMe, updateUser,
  type AdminRole, type AdminUser, type EmailSettings,
} from "@/lib/api";
import { useSession } from "./session";
import { Btn, ErrorNote, Field, Panel, errMsg, fmtDateTime, inputCls } from "./shared";

const ROLE_INFO: Record<AdminRole, string> = {
  admin: "Full access, including managing users",
  staff: "Reservations, availability & pricing — no user management",
};

type Edit = { mode: "create" } | { mode: "edit"; user: AdminUser } | null;

export function UsersTab() {
  const { token, admin } = useSession();
  const isAdmin = admin.role === "admin";
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [error, setError] = useState("");
  const [edit, setEdit] = useState<Edit>(null);

  const load = useCallback(() => {
    if (!isAdmin) return;
    getUsers(token).then(setUsers).catch((e) => setError(errMsg(e)));
  }, [token, isAdmin]);
  useEffect(load, [load]);

  async function toggleActive(u: AdminUser) {
    if (u.is_active && !confirm(`Disable ${u.name || u.username}? They'll be signed out immediately.`)) return;
    try {
      await updateUser(token, u.id, { is_active: !u.is_active });
      toast.success(u.is_active ? "User disabled" : "User enabled");
      load();
    } catch (e) {
      toast.error(errMsg(e));
    }
  }

  async function remove(u: AdminUser) {
    if (!confirm(`Delete ${u.name || u.username} permanently?`)) return;
    try {
      await deleteUser(token, u.id);
      toast.success("User deleted");
      load();
    } catch (e) {
      toast.error(errMsg(e));
    }
  }

  return (
    <div className="space-y-6">
      {isAdmin ? (
        <Panel
          title="Dashboard users"
          subtitle="People who can sign in to this dashboard."
          actions={<Btn onClick={() => setEdit({ mode: "create" })}>+ Add user</Btn>}
        >
          {error && <div className="px-5 pt-4"><ErrorNote>{error}</ErrorNote></div>}
          <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] text-sm">
              <thead className="bg-secondary/40 text-left text-[11px] uppercase tracking-wider text-muted-foreground">
                <tr>{["User", "Role", "Status", "Last sign-in", ""].map((h) => <th key={h} className="px-4 py-2.5 font-medium">{h}</th>)}</tr>
              </thead>
              <tbody className="divide-y divide-border/40">
                {users.map((u) => (
                  <tr key={u.id} className="hover:bg-secondary/25">
                    <td className="px-4 py-3">
                      <p className="font-medium text-foreground">
                        {u.name || u.username} {u.id === admin.id && <span className="ml-1 rounded bg-secondary px-1.5 py-0.5 text-[10px] text-muted-foreground">you</span>}
                      </p>
                      <p className="text-xs text-muted-foreground">@{u.username}{u.email ? ` · ${u.email}` : ""}</p>
                    </td>
                    <td className="px-4 py-3">
                      <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${u.role === "admin" ? "bg-primary/10 text-primary" : "bg-secondary text-foreground"}`}>{u.role}</span>
                    </td>
                    <td className="px-4 py-3">
                      <span className={`text-xs font-medium ${u.is_active ? "text-emerald-700" : "text-zinc-500"}`}>{u.is_active ? "● Active" : "○ Disabled"}</span>
                    </td>
                    <td className="px-4 py-3 text-xs text-muted-foreground">{fmtDateTime(u.last_login_at)}</td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-1.5">
                        <Btn variant="ghost" size="sm" onClick={() => setEdit({ mode: "edit", user: u })}>Edit</Btn>
                        {u.id !== admin.id && (
                          <>
                            <Btn variant="outline" size="sm" onClick={() => toggleActive(u)}>{u.is_active ? "Disable" : "Enable"}</Btn>
                            <Btn variant="danger" size="sm" onClick={() => remove(u)}>Delete</Btn>
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Panel>
      ) : (
        <Panel title="Dashboard users">
          <p className="px-5 py-8 text-sm text-muted-foreground">Only admins can manage users. You can update your own account below.</p>
        </Panel>
      )}

      <MyAccount />

      {isAdmin && <EmailSettingsPanel />}

      <UserDialog edit={edit} onClose={() => setEdit(null)} onSaved={load} />
    </div>
  );
}

function UserDialog({ edit, onClose, onSaved }: { edit: Edit; onClose: () => void; onSaved: () => void }) {
  const { token, admin } = useSession();
  const user = edit?.mode === "edit" ? edit.user : null;
  const [form, setForm] = useState({ username: "", name: "", email: "", role: "staff" as AdminRole, password: "" });
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setError("");
    setForm(user
      ? { username: user.username, name: user.name, email: user.email ?? "", role: user.role, password: "" }
      : { username: "", name: "", email: "", role: "staff", password: "" });
  }, [edit, user]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError("");
    try {
      if (user) {
        await updateUser(token, user.id, {
          name: form.name, email: form.email || null,
          ...(user.id !== admin.id ? { role: form.role } : {}),
          ...(form.password ? { password: form.password } : {}),
        });
        toast.success("User updated");
      } else {
        await createUser(token, { ...form, email: form.email || undefined });
        toast.success(`User @${form.username} created`);
      }
      onSaved();
      onClose();
    } catch (err) {
      setError(errMsg(err));
    } finally {
      setSaving(false);
    }
  }

  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm((f) => ({ ...f, [k]: e.target.value }));

  return (
    <Dialog open={!!edit} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle className="font-serif text-xl">{user ? `Edit ${user.name || user.username}` : "Add user"}</DialogTitle>
          <DialogDescription>{user ? `@${user.username}` : "They'll sign in with this username (or email) and password."}</DialogDescription>
        </DialogHeader>
        <form onSubmit={submit} className="space-y-3">
          <ErrorNote>{error}</ErrorNote>
          {!user && (
            <Field label="Username"><input required minLength={3} pattern="[a-zA-Z0-9._\-]+" value={form.username} onChange={set("username")} className={inputCls} /></Field>
          )}
          <Field label="Full name"><input required value={form.name} onChange={set("name")} className={inputCls} /></Field>
          <Field label="Email" hint="optional"><input type="email" value={form.email} onChange={set("email")} className={inputCls} /></Field>
          <Field label="Role">
            <select value={form.role} onChange={set("role")} disabled={user?.id === admin.id} className={inputCls}>
              <option value="staff">Staff</option>
              <option value="admin">Admin</option>
            </select>
            <span className="mt-1 block text-xs text-muted-foreground">{ROLE_INFO[form.role]}</span>
          </Field>
          <Field label={user ? "New password" : "Password"} hint={user ? "leave blank to keep" : "min 8 characters"}>
            <input type="password" required={!user} minLength={8} autoComplete="new-password" value={form.password} onChange={set("password")} className={inputCls} />
          </Field>
          <div className="flex justify-end gap-2 pt-2">
            <Btn variant="outline" onClick={onClose}>Cancel</Btn>
            <Btn type="submit" disabled={saving}>{saving ? "Saving…" : user ? "Save" : "Create user"}</Btn>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function MyAccount() {
  const { token, admin, setAdmin } = useSession();
  const [profile, setProfile] = useState({ name: admin.name, email: admin.email ?? "" });
  const [pw, setPw] = useState({ current: "", next: "", confirm: "" });
  const [error, setError] = useState("");

  async function saveProfile(e: React.FormEvent) {
    e.preventDefault();
    try {
      setAdmin(await updateMe(token, { name: profile.name, email: profile.email || null }));
      toast.success("Profile saved");
    } catch (err) {
      toast.error(errMsg(err));
    }
  }

  async function changePassword(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    if (pw.next !== pw.confirm) return setError("New passwords don't match");
    try {
      await updateMe(token, { current_password: pw.current, new_password: pw.next });
      setPw({ current: "", next: "", confirm: "" });
      toast.success("Password changed — other sessions were signed out");
    } catch (err) {
      setError(errMsg(err));
    }
  }

  return (
    <Panel title="My account" subtitle={`Signed in as @${admin.username} (${admin.role})`}>
      <div className="grid gap-8 p-5 md:grid-cols-2">
        <form onSubmit={saveProfile} className="space-y-3">
          <p className="text-sm font-medium text-foreground">Profile</p>
          <Field label="Full name"><input required value={profile.name} onChange={(e) => setProfile((p) => ({ ...p, name: e.target.value }))} className={inputCls} /></Field>
          <Field label="Email"><input type="email" value={profile.email} onChange={(e) => setProfile((p) => ({ ...p, email: e.target.value }))} className={inputCls} /></Field>
          <Btn type="submit" variant="outline">Save profile</Btn>
        </form>
        <form onSubmit={changePassword} className="space-y-3">
          <p className="text-sm font-medium text-foreground">Change password</p>
          <ErrorNote>{error}</ErrorNote>
          <Field label="Current password"><input type="password" required autoComplete="current-password" value={pw.current} onChange={(e) => setPw((p) => ({ ...p, current: e.target.value }))} className={inputCls} /></Field>
          <Field label="New password"><input type="password" required minLength={8} autoComplete="new-password" value={pw.next} onChange={(e) => setPw((p) => ({ ...p, next: e.target.value }))} className={inputCls} /></Field>
          <Field label="Confirm new password"><input type="password" required minLength={8} autoComplete="new-password" value={pw.confirm} onChange={(e) => setPw((p) => ({ ...p, confirm: e.target.value }))} className={inputCls} /></Field>
          <Btn type="submit">Change password</Btn>
        </form>
      </div>
    </Panel>
  );
}

const DRIVER_INFO: Record<EmailSettings["driver"], { label: string; cls: string; note: string }> = {
  smtp: { label: "Sending via SMTP", cls: "bg-emerald-100 text-emerald-800", note: "Emails are sent from the cPanel mailbox." },
  mail: { label: "Sending via PHP mail()", cls: "bg-amber-100 text-amber-800", note: "Works, but SMTP gives better inbox delivery." },
  log: { label: "Local preview mode", cls: "bg-sky-100 text-sky-800", note: "Emails are saved to backend/storage/mail/ instead of being sent." },
  off: { label: "Emails off", cls: "bg-zinc-200 text-zinc-700", note: "No booking emails are sent." },
};

function EmailSettingsPanel() {
  const { token, admin } = useSession();
  const [info, setInfo] = useState<EmailSettings | null>(null);
  const [to, setTo] = useState(admin.email ?? "");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    getEmailSettings(token).then(setInfo).catch((e) => setError(errMsg(e)));
  }, [token]);

  async function test(e: React.FormEvent) {
    e.preventDefault();
    setSending(true);
    setError("");
    try {
      const r = await sendTestEmail(token, to || undefined);
      toast.success(r.saved_as ? `Test email saved as ${r.saved_as}` : `Test email sent to ${r.to}`, {
        description: r.saved_as ? "Local preview mode: open it from backend/storage/mail/" : "Check the inbox (and spam folder).",
      });
    } catch (err) {
      setError(errMsg(err));
    } finally {
      setSending(false);
    }
  }

  const d = info ? DRIVER_INFO[info.driver] : null;

  return (
    <Panel title="Email notifications" subtitle="Guests get emails when they request, and when you confirm or cancel. Admins are alerted to new requests.">
      <div className="grid gap-6 p-5 md:grid-cols-2">
        <div className="space-y-2 text-sm">
          {d && <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${d.cls}`}>{d.label}</span>}
          {d && <p className="text-muted-foreground">{d.note}</p>}
          {info && (
            <dl className="grid grid-cols-[110px_1fr] gap-y-1 pt-2">
              <dt className="text-muted-foreground">Sent from</dt><dd className="text-foreground">{info.from}</dd>
              <dt className="text-muted-foreground">Admin alerts</dt><dd className="text-foreground">{info.admin_recipients.join(", ") || "—"}</dd>
              {info.smtp_host && (<><dt className="text-muted-foreground">SMTP server</dt><dd className="text-foreground">{info.smtp_host}</dd></>)}
            </dl>
          )}
          {info && !info.smtp_ready && (
            <ErrorNote>The mailbox password (SMTP_PASS) isn't set in backend/config.local.php, so emails can't be sent yet.</ErrorNote>
          )}
        </div>
        <form onSubmit={test} className="space-y-3">
          <p className="text-sm font-medium text-foreground">Send a test email</p>
          <ErrorNote>{error}</ErrorNote>
          <Field label="Send to"><input type="email" required value={to} onChange={(e) => setTo(e.target.value)} placeholder="you@example.com" className={inputCls} /></Field>
          <Btn type="submit" variant="outline" disabled={sending}>{sending ? "Sending…" : "Send test email"}</Btn>
        </form>
      </div>
    </Panel>
  );
}
