import { useState } from "react";
import { router, Head } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { Building2, Clock, Lock, Save } from "lucide-react";

export default function VendorProfile({ vendor, pendingRequest }: any) {
  const sa = useSweetAlert();
  const [form, setForm] = useState({
    name: vendor?.name ?? "",
    email: vendor?.email ?? "",
    phone: vendor?.phone ?? "",
    bin: vendor?.bin ?? "",
    trade_license_no: vendor?.trade_license_no ?? "",
    tin_no: vendor?.tin_no ?? "",
    proprietor_name: vendor?.proprietor_name ?? "",
    nid: vendor?.nid ?? "",
    notes: vendor?.notes ?? "",
  });
  const [pw, setPw] = useState({ current_password: "", new_password: "", new_password_confirmation: "" });
  const [pwOpen, setPwOpen] = useState(false);
  const locked = (vendor && vendor.status !== "pending") || !!pendingRequest;
  const save = () => {
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
      sa.alert("Invalid email", "Enter a valid email address (e.g. vendor@company.com).", "error");
      return;
    }
    if (form.phone.trim() && !/^\+?[0-9\s\-()]{7,20}$/.test(form.phone.trim())) {
      sa.alert("Invalid phone", "Enter a valid phone number (digits, spaces, +, - only).", "error");
      return;
    }
    if (form.bin.trim() && !/^\d{13}$/.test(form.bin.trim())) {
      sa.alert("Invalid BIN", "BIN must be exactly 13 digits.", "error");
      return;
    }
    if (form.tin_no.trim() && !/^\d{12}$/.test(form.tin_no.trim())) {
      sa.alert("Invalid TIN", "TIN must be exactly 12 digits.", "error");
      return;
    }
    if (form.nid.trim() && !/^(?:\d{10}|\d{13}|\d{17})$/.test(form.nid.trim())) {
      sa.alert("Invalid NID", "NID must be 10, 13 or 17 digits.", "error");
      return;
    }
    router.post("/app/profile", form, {
      onSuccess: () => sa.alert("Profile updated", "Your vendor profile has been saved.", "success"),
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };
  const changePw = () => {
    if (pw.new_password.length < 6) { sa.alert("Weak password", "New password must be at least 6 characters.", "error"); return; }
    if (pw.new_password !== pw.new_password_confirmation) { sa.alert("Mismatch", "New password and confirmation do not match.", "error"); return; }
    router.post("/app/profile/password", pw, {
      onSuccess: () => { setPw({ current_password: "", new_password: "", new_password_confirmation: "" }); setPwOpen(false); sa.alert("Password changed", "Your password has been updated.", "success"); },
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };

  return (
    <AppShell>
      <Head title="Vendor profile" />
      <div className="max-w-2xl">
        <PageHeader
          title="Vendor profile"
          description={vendor ? "Your company details on file." : "Your vendor profile has not been created by staff yet. Please contact procurement."}
          actions={vendor ? <StatusBadge status={vendor.status} /> : null}
        />
        {pendingRequest && (
          <div className="mb-4 text-xs bg-warning/10 border border-warning/25 rounded-xl p-3 flex items-start gap-2">
            <Clock className="h-4 w-4 text-warning shrink-0 mt-0.5" />
            <div>
              <div className="font-bold text-warning">Profile under approval</div>
              <div className="text-foreground/80 mt-0.5">
                Current step: {pendingRequest.current_step?.label ?? "Approval"}. You cannot edit your profile until the workflow completes.
              </div>
            </div>
          </div>
        )}
        <div className="panel p-6 space-y-4">
          <div className="flex items-center gap-2 text-sm font-semibold text-foreground mb-1">
            <Building2 className="h-4.5 w-4.5 text-accent" /> Company details
          </div>
          <div className="space-y-1.5"><Label>Company name</Label><Input value={form.name} disabled={locked} onChange={(e)=>setForm({...form, name:e.target.value})} /></div>
          <div className="space-y-1.5"><Label>Email</Label><Input type="email" value={form.email} disabled={locked} onChange={(e)=>setForm({...form, email:e.target.value})} /></div>
          <div className="space-y-1.5"><Label>Phone</Label><Input inputMode="tel" value={form.phone} disabled={locked} onChange={(e)=>setForm({...form, phone:e.target.value})} /></div>
          <div className="pt-3 border-t border-border/40 space-y-3">
            <div className="text-xs font-bold uppercase tracking-wider text-foreground/70">Statutory / Compliance</div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="sm:col-span-2 space-y-1.5"><Label>Proprietor Name</Label><Input value={form.proprietor_name} disabled={locked} onChange={(e)=>setForm({...form, proprietor_name:e.target.value})} placeholder="e.g. Md. Rahim Uddin" /></div>
              <div className="space-y-1.5"><Label>BIN</Label><Input maxLength={13} inputMode="numeric" value={form.bin} disabled={locked} onChange={(e)=>setForm({...form, bin:e.target.value.replace(/\D/g, "")})} placeholder="13-digit BIN" /><p className="text-[10px] text-foreground/60">13 digits</p></div>
              <div className="space-y-1.5"><Label>Trade License No.</Label><Input maxLength={50} value={form.trade_license_no} disabled={locked} onChange={(e)=>setForm({...form, trade_license_no:e.target.value})} placeholder="Trade licence number" /></div>
              <div className="space-y-1.5"><Label>TIN No.</Label><Input maxLength={12} inputMode="numeric" value={form.tin_no} disabled={locked} onChange={(e)=>setForm({...form, tin_no:e.target.value.replace(/\D/g, "")})} placeholder="12-digit TIN" /><p className="text-[10px] text-foreground/60">12 digits</p></div>
              <div className="space-y-1.5"><Label>NID No.</Label><Input maxLength={17} inputMode="numeric" value={form.nid} disabled={locked} onChange={(e)=>setForm({...form, nid:e.target.value.replace(/\D/g, "")})} placeholder="10, 13 or 17-digit NID" /><p className="text-[10px] text-foreground/60">10 / 13 / 17 digits</p></div>
            </div>
          </div>
          <div className="space-y-1.5"><Label>About / capabilities</Label><Textarea rows={4} value={form.notes} disabled={locked} onChange={(e)=>setForm({...form, notes:e.target.value})} /></div>
          {vendor && (
            <div className="text-xs bg-gradient-to-r from-muted/30 to-muted/10 rounded-xl p-4 border border-border/40">
              <div className="flex justify-between"><span className="text-foreground">ERP Vendor Code</span>
                <span className="font-mono font-semibold">{vendor.erp_code ?? <span className="text-warning">Not assigned yet</span>}</span></div>
              <div className="flex justify-between mt-1.5"><span className="text-foreground">Registered</span>
                <span>{new Date(vendor.created_at).toLocaleDateString()}</span></div>
            </div>
          )}
          {!locked && (
            <div className="pt-2 flex justify-end">
              <Button onClick={save}><Save className="h-4 w-4 mr-1" /> {vendor ? "Save changes" : "Submit registration"}</Button>
            </div>
          )}
        </div>

        {vendor && (
          <div className="panel p-6 mt-6 space-y-4">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
                <Lock className="h-4.5 w-4.5 text-accent" /> Password
              </div>
              <Button variant="outline" size="sm" onClick={() => setPwOpen(!pwOpen)}>
                {pwOpen ? "Cancel" : "Change password"}
              </Button>
            </div>
            {pwOpen && (
              <div className="space-y-4 pt-1">
                <div className="space-y-1.5"><Label>Current password</Label><Input type="password" value={pw.current_password} onChange={(e) => setPw({...pw, current_password: e.target.value})} /></div>
                <div className="space-y-1.5"><Label>New password</Label><Input type="password" value={pw.new_password} onChange={(e) => setPw({...pw, new_password: e.target.value})} /></div>
                <div className="space-y-1.5"><Label>Confirm new password</Label><Input type="password" value={pw.new_password_confirmation} onChange={(e) => setPw({...pw, new_password_confirmation: e.target.value})} /></div>
                <div className="flex justify-end">
                  <Button onClick={changePw} disabled={!pw.current_password || !pw.new_password || !pw.new_password_confirmation}>
                    Update password
                  </Button>
                </div>
              </div>
            )}
          </div>
        )}
      </div>
      {sa.SweetAlert}
    </AppShell>
  );
}
