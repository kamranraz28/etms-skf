import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { DataTable, Column } from "@/components/ui/DataTable";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { PageSharedProps, VendorStatus } from "@/lib/types";
import { cn } from "@/lib/utils";
import { Head, router, usePage } from "@inertiajs/react";
import { usePermissions } from "@/lib/permissions";
import { Pencil, Plus, ShieldCheck, ShieldOff, Trash2, Building2, Users, Clock, Ban, Tag, Upload } from "lucide-react";
import { useMemo, useState } from "react";

const ACCOUNT_GROUP_OPTIONS = ["ZIMP", "ZIMS", "ZLOC", "ZLOS"];

export default function Vendors({ vendors, categories, workflowTypes = [] }: any) {
  const { props } = usePage<PageSharedProps>();
  const errors = (props as any).errors || {};
  const isAdmin = usePermissions().includes("vendors.manage");
  const [open, setOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [editing, setEditing] = useState<any>(null);
  const [workflowTypeId, setWorkflowTypeId] = useState<string>("");
  const [form, setForm] = useState({ name: "", email: "", phone: "", erp_code: "", account_group: "", notes: "", status: "pending" as VendorStatus, vendor_category_ids: [] as number[], bin: "", trade_license_no: "", tin_no: "", proprietor_name: "", nid: "", country: "", city: "", post_code: "", region: "", street: "", search_term: "", language: "EN", currency: "BDT" });
  const sa = useSweetAlert();

  const openNew = () => { setEditing(null); setWorkflowTypeId(String(workflowTypes?.[0]?.id ?? "")); setForm({ name:"",email:"",phone:"",erp_code:"",account_group:"",notes:"",status:"pending",vendor_category_ids:[],bin:"",trade_license_no:"",tin_no:"",proprietor_name:"",nid:"",country:"",city:"",post_code:"",region:"",street:"",search_term:"",language:"EN",currency:"BDT" }); setOpen(true); };
  const openEdit = (v: any) => { setEditing(v); setWorkflowTypeId(String(workflowTypes?.[0]?.id ?? "")); setForm({ name:v.name,email:v.email,phone:v.phone??"",erp_code:v.erp_code??"",account_group:v.account_group??"",notes:v.notes??"",status:v.status,vendor_category_ids:v.categories?.map((c:any)=>c.id)??[],bin:v.bin??"",trade_license_no:v.trade_license_no??"",tin_no:v.tin_no??"",proprietor_name:v.proprietor_name??"",nid:v.nid??"",country:v.country??"",city:v.city??"",post_code:v.post_code??"",region:v.region??"",street:v.street??"",search_term:v.search_term??"",language:v.language??"EN",currency:v.currency??"BDT" }); setOpen(true); };

  const save = async () => {
    if (saving) return;
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
      sa.alert("Invalid email", "Enter a valid email address (e.g. vendor@company.com).", "error");
      return;
    }
    if (!/^\+?[0-9\s\-()]{7,20}$/.test(form.phone.trim())) {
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
    if (workflowTypes.length === 0) {
      sa.alert("No workflow", "No vendor approval workflow is configured. Ask an admin to create one in Workflow Types.", "error");
      return;
    }
    if (!workflowTypeId) {
      sa.alert("Select workflow", "Choose a vendor approval workflow.", "error");
      return;
    }
    setSaving(true);
    const confirmed = await sa.confirmAction(
      editing ? "Submit change for approval?" : "Submit vendor for approval?",
      `"${form.name}" will go through the vendor approval workflow${editing ? " before the change is applied" : ""}.`,
      "Submit",
    );
    if (!confirmed) { setSaving(false); return; }
    const payload = { ...form, workflow_type_id: Number(workflowTypeId) };
    if (editing) router.put(`/app/vendors/${editing.id}`, payload, {
      onSuccess: () => { setOpen(false); setSaving(false); sa.alert("Submitted", `"${form.name}" change is awaiting approval.`, "success"); },
      onError: (e) => { setSaving(false); sa.alert("Error", Object.values(e).join(", "), "error"); },
    });
    else router.post(`/app/vendors`, payload, {
      onSuccess: () => { setOpen(false); setSaving(false); sa.alert("Submitted", `"${form.name}" is awaiting approval.`, "success"); },
      onError: (e) => { setSaving(false); sa.alert("Error", Object.values(e).join(", "), "error"); },
    });
  };

  const setStatus = async (v: any, status: VendorStatus) => {
    if (v.pending_request) { sa.alert("Pending approval", "A vendor request is already awaiting approval.", "warning"); return; }
    const label = status === "active" ? "activate" : "blacklist";
    const ok = await sa.confirmAction(
      `Submit ${label} for approval?`,
      `"${v.name}" will be ${status} after the approval workflow completes.`,
      "Submit",
    );
    if (!ok) return;
    router.put(`/app/vendors/${v.id}`, {
      ...v,
      vendor_category_ids: (v.categories ?? []).map((c: any) => c.id),
      status,
      workflow_type_id: workflowTypeId ? Number(workflowTypeId) : null,
    }, {
      onSuccess: () => sa.alert("Submitted", `Status change for "${v.name}" is awaiting approval.`, "success"),
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };

  const remove = async (v: any) => {
    if (v.pending_request) { sa.alert("Pending approval", "A vendor request is already awaiting approval.", "warning"); return; }
    const ok = await sa.confirmAction(
      "Submit deletion for approval?",
      `"${v.name}" will be deleted after the approval workflow completes.`,
      "Submit",
    );
    if (!ok) return;
    router.post(`/app/vendors/${v.id}`, {
      _method: "delete",
      workflow_type_id: workflowTypeId ? Number(workflowTypeId) : null,
    }, {
      onSuccess: () => sa.alert("Submitted", `Deletion of "${v.name}" is awaiting approval.`, "success"),
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };

  const createInSap = async (v: any) => {
    const ok = await sa.confirmAction("Create vendor in SAP?", `Send "${v.name}" to SAP? SAP will assign a vendor code.`, "Send to SAP");
    if (!ok) return;
    router.post(`/app/vendors/${v.id}/create-in-sap`, {}, {
      preserveScroll: true,
      onSuccess: (page: any) => {
        const flash = page.props?.flash ?? {};
        if (flash.success) sa.alert("SAP", flash.success, "success");
        else if (flash.error) sa.alert("SAP error", flash.error, "error");
      },
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };

  // Summary stats
  const stats = useMemo(() => ({
    total: vendors.length,
    active: vendors.filter((v: any) => v.status === "active").length,
    pending: vendors.filter((v: any) => v.status === "pending").length,
    blacklisted: vendors.filter((v: any) => v.status === "blacklisted").length,
  }), [vendors]);

  const baseColumns: Column[] = [
    {
      key: "name", label: "Vendor", sortable: true,
      render: (r) => (
        <div className="flex items-center gap-3">
          <div className="h-8 w-8 rounded-xl bg-primary/10 flex items-center justify-center text-xs font-bold text-primary shrink-0">
            {r.name?.charAt(0)?.toUpperCase()}
          </div>
          <div>
            <div className="font-semibold text-sm text-foreground">{r.name}</div>
            <div className="text-xs text-foreground">{r.email}</div>
            {r.pending_request && (
              <div className="mt-1 inline-flex items-center gap-1 text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-warning/10 text-warning border border-warning/20">
                {r.pending_request.type === "create" ? "New vendor" : r.pending_request.type === "delete" ? "Deletion" : "Change"} pending
                {r.pending_request.current_step?.label ? ` · ${r.pending_request.current_step.label}` : ""}
              </div>
            )}
          </div>
        </div>
      ),
    },
    {
      key: "categories", label: "Categories", sortable: false,
      render: (r) => (r.categories ?? []).length > 0
        ? <div className="flex flex-wrap gap-1">{r.categories.map((c: any) => <span key={c.id} className="text-[10px] bg-accent/10 text-accent px-2 py-0.5 rounded-full font-semibold border border-accent/15">{c.name}</span>)}</div>
        : <span className="text-xs text-foreground/70">—</span>,
    },
    { key: "phone", label: "Phone", sortable: false, render: (r) => <span className="text-xs text-foreground whitespace-nowrap">{r.phone ?? "—"}</span> },
    {
      key: "erp_code", label: "ERP Code", sortable: true,
      render: (r) => (
        <span className="inline-flex items-center gap-1.5">
          <span className={cn("font-mono text-xs px-2 py-0.5 rounded-md whitespace-nowrap", r.erp_code ? "bg-muted/50" : "bg-warning/8 text-warning")}>
            {r.erp_code ?? "Not mapped"}
          </span>
          {r.account_group && (
            <span className="text-[9px] font-mono font-semibold text-foreground/60 bg-primary/5 px-1.5 py-0.5 rounded border border-primary/10 whitespace-nowrap">
              AG {r.account_group}
            </span>
          )}
          {r.source === "sap" && (
            <span className="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-success/10 text-success border border-success/20">SAP</span>
          )}
        </span>
      ),
    },
    { key: "status", label: "Status", sortable: true, render: (r) => <StatusBadge status={r.status} /> },
    { key: "created_at", label: "Created", sortable: true, render: (r) => <span className="text-xs text-foreground whitespace-nowrap">{new Date(r.created_at).toLocaleDateString()}</span> },
    ...(isAdmin ? [{
      key: "actions" as string,
      label: "Actions",
      className: "text-right",
      exportable: false,
      render: (r: any) => {
        const pending = !!r.pending_request;
        return (
        <div className="inline-flex items-center gap-1">
          {r.source !== "sap" && r.status === "active" && !pending && (
            <Button size="sm" variant="ghost" onClick={(e) => { e.stopPropagation(); createInSap(r); }} className="h-7 w-7 p-0 hover:bg-info/10" title="Create in SAP">
              <Upload className="h-3.5 w-3.5 text-info" />
            </Button>
          )}
          {r.status !== "active" && <Button size="sm" variant="ghost" disabled={pending} onClick={(e) => { e.stopPropagation(); setStatus(r, "active"); }} className="h-7 w-7 p-0 hover:bg-success/10" title="Activate"><ShieldCheck className="h-3.5 w-3.5 text-success" /></Button>}
          {r.status !== "blacklisted" && <Button size="sm" variant="ghost" disabled={pending} onClick={(e) => { e.stopPropagation(); setStatus(r, "blacklisted"); }} className="h-7 w-7 p-0 hover:bg-destructive/10" title="Blacklist"><ShieldOff className="h-3.5 w-3.5 text-destructive" /></Button>}
          <Button size="sm" variant="ghost" disabled={pending} onClick={(e) => { e.stopPropagation(); openEdit(r); }} className="h-7 w-7 p-0" title="Edit"><Pencil className="h-3.5 w-3.5" /></Button>
          <Button size="sm" variant="ghost" disabled={pending} onClick={(e) => { e.stopPropagation(); remove(r); }} className="h-7 w-7 p-0 hover:bg-destructive/10" title="Delete"><Trash2 className="h-3.5 w-3.5 text-destructive" /></Button>
        </div>
        );
      },
    }] : []),
  ];

  const summaryCards = [
    { label: "Total Vendors", value: stats.total, icon: Users, color: "from-primary/15 to-primary/5", iconColor: "text-primary" },
    { label: "Active", value: stats.active, icon: ShieldCheck, color: "from-success/15 to-success/5", iconColor: "text-success" },
    { label: "Pending", value: stats.pending, icon: Clock, color: "from-warning/15 to-warning/5", iconColor: "text-warning" },
    { label: "Blacklisted", value: stats.blacklisted, icon: Ban, color: "from-destructive/15 to-destructive/5", iconColor: "text-destructive" },
  ];

  return (
    <AppShell>
      <Head title="Vendors" />
      <PageHeader
        title="Vendors"
        description="Master list of suppliers. New vendors, edits and deletions go through the vendor approval workflow."
        actions={isAdmin ? (
          <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
              <Button onClick={openNew} className="gap-2">
                <Plus className="h-4 w-4" /> New Vendor
              </Button>
            </DialogTrigger>
            <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
              <DialogHeader>
                <DialogTitle className="flex items-center gap-2">
                  <Building2 className="h-4 w-4 text-primary" />
                  {editing ? "Edit Vendor" : "Create Vendor"}
                </DialogTitle>
              </DialogHeader>
              <div className="space-y-5">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Name <span className="text-destructive">*</span></Label>
                    <Input className={errors.name && "border-destructive"} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="Vendor company name" />
                    {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Email <span className="text-destructive">*</span></Label>
                    <Input type="email" className={errors.email && "border-destructive"} value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} placeholder="vendor@company.com" />
                    {errors.email && <p className="text-xs text-destructive">{errors.email}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Phone <span className="text-destructive">*</span></Label>
                    <Input inputMode="tel" className={errors.phone && "border-destructive"} value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="+880..." />
                    {errors.phone && <p className="text-xs text-destructive">{errors.phone}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">ERP Vendor Code <span className="text-foreground/60 normal-case font-medium">(blank = auto)</span></Label>
                    <Input className={errors.erp_code && "border-destructive"} value={form.erp_code} onChange={(e) => setForm({ ...form, erp_code: e.target.value })} placeholder="e.g. V100005" />
                    {errors.erp_code && <p className="text-xs text-destructive">{errors.erp_code}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Vendor Account Group</Label>
                    <select
                      value={form.account_group}
                      onChange={(e) => setForm({ ...form, account_group: e.target.value })}
                      className={cn(
                        "w-full h-10 rounded-xl border border-border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-accent/25",
                        errors.account_group && "border-destructive",
                      )}
                    >
                      <option value="">— Select account group —</option>
                      {ACCOUNT_GROUP_OPTIONS.map((group) => (
                        <option key={group} value={group}>{group}</option>
                      ))}
                      {form.account_group && !ACCOUNT_GROUP_OPTIONS.includes(form.account_group) && (
                        <option value={form.account_group}>{form.account_group} (current)</option>
                      )}
                    </select>
                    {errors.account_group && <p className="text-xs text-destructive">{errors.account_group}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Status <span className="text-destructive">*</span></Label>
                    {editing ? (
                      <>
                        <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as VendorStatus })}
                          className={cn("w-full h-10 rounded-xl border bg-background px-3 text-sm transition-all focus:border-primary/50 focus:ring-2 focus:ring-ring/20", errors.status && "border-destructive")}>
                          <option value="pending">Pending</option>
                          <option value="active">Active</option>
                          <option value="inactive">Inactive</option>
                          <option value="blacklisted">Blacklisted</option>
                        </select>
                        {errors.status && <p className="text-xs text-destructive">{errors.status}</p>}
                      </>
                    ) : (
                      <div className="h-10 rounded-xl border border-border bg-muted/30 px-3 flex items-center text-xs text-foreground">
                        Pending approval — activated after the workflow completes
                      </div>
                    )}
                  </div>
                </div>
                <div className="space-y-1.5">
                  <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Approval Workflow <span className="text-destructive">*</span></Label>
                  {workflowTypes.length > 0 ? (
                    <>
                      <select value={workflowTypeId} onChange={(e) => setWorkflowTypeId(e.target.value)}
                        className="w-full h-10 rounded-xl border border-border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-accent/25">
                        {workflowTypes.map((w: any) => <option key={w.id} value={w.id}>{w.name}</option>)}
                      </select>
                      <p className="text-[10px] text-foreground/60">Approval steps are configured in Workflow Types.</p>
                    </>
                  ) : (
                    <div className="text-xs text-destructive bg-destructive/5 border border-destructive/20 rounded-xl p-3">
                      No vendor approval workflow is configured. Ask an admin to create one in Workflow Types.
                    </div>
                  )}
                </div>
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center gap-2 pb-2 border-b border-border/40">
                    <Label className="text-xs font-bold uppercase tracking-wider text-foreground/80">SAP Address Details</Label>
                    <span className="text-[10px] text-foreground/60">Required before sending this vendor to SAP</span>
                  </div>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Country</Label>
                      <Input maxLength={2} value={form.country} onChange={(e) => setForm({ ...form, country: e.target.value.toUpperCase() })} className="h-9 text-xs uppercase" placeholder="IN" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">City</Label>
                      <Input value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} className="h-9 text-xs" placeholder="Kolkata" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Post Code</Label>
                      <Input value={form.post_code} onChange={(e) => setForm({ ...form, post_code: e.target.value })} className="h-9 text-xs" placeholder="700001" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Region</Label>
                      <Input maxLength={3} value={form.region} onChange={(e) => setForm({ ...form, region: e.target.value.toUpperCase() })} className="h-9 text-xs uppercase" placeholder="WB" />
                    </div>
                    <div className="col-span-2 space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Street</Label>
                      <Input value={form.street} onChange={(e) => setForm({ ...form, street: e.target.value })} className="h-9 text-xs" placeholder="10 Industrial Park Road" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Vendor Short Name</Label>
                      <Input maxLength={10} value={form.search_term} onChange={(e) => setForm({ ...form, search_term: e.target.value.toUpperCase() })} className="h-9 text-xs uppercase" placeholder="ABCIND" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Language</Label>
                      <Input maxLength={2} value={form.language} onChange={(e) => setForm({ ...form, language: e.target.value.toUpperCase() })} className="h-9 text-xs uppercase" placeholder="EN" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Currency</Label>
                      <Input maxLength={3} value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value.toUpperCase() })} className="h-9 text-xs uppercase" placeholder="BDT" />
                    </div>
                  </div>
                </div>
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center gap-2 pb-2 border-b border-border/40">
                    <Label className="text-xs font-bold uppercase tracking-wider text-foreground/80">Statutory / Compliance</Label>
                    <span className="text-[10px] text-foreground/60">BIN, trade licence, TIN, proprietor and NID</span>
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className="sm:col-span-2 space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Proprietor Name</Label>
                      <Input value={form.proprietor_name} onChange={(e) => setForm({ ...form, proprietor_name: e.target.value })} className="h-9 text-xs" placeholder="e.g. Md. Rahim Uddin" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">BIN</Label>
                      <Input maxLength={13} inputMode="numeric" value={form.bin} onChange={(e) => setForm({ ...form, bin: e.target.value.replace(/\D/g, "") })} className="h-9 text-xs" placeholder="13-digit BIN" />
                      <p className="text-[10px] text-foreground/60">13 digits</p>
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Trade License No.</Label>
                      <Input maxLength={50} value={form.trade_license_no} onChange={(e) => setForm({ ...form, trade_license_no: e.target.value })} className="h-9 text-xs" placeholder="Trade licence number" />
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">TIN No.</Label>
                      <Input maxLength={12} inputMode="numeric" value={form.tin_no} onChange={(e) => setForm({ ...form, tin_no: e.target.value.replace(/\D/g, "") })} className="h-9 text-xs" placeholder="12-digit TIN" />
                      <p className="text-[10px] text-foreground/60">12 digits</p>
                    </div>
                    <div className="space-y-1.5">
                      <Label className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">NID No.</Label>
                      <Input maxLength={17} inputMode="numeric" value={form.nid} onChange={(e) => setForm({ ...form, nid: e.target.value.replace(/\D/g, "") })} className="h-9 text-xs" placeholder="10, 13 or 17-digit NID" />
                      <p className="text-[10px] text-foreground/60">10 / 13 / 17 digits</p>
                    </div>
                  </div>
                </div>
                <div className="space-y-1.5">
                  <Label className="text-xs font-semibold uppercase tracking-wide text-foreground flex items-center gap-1.5">
                    <Tag className="h-3.5 w-3.5" /> Categories <span className="text-destructive">*</span>
                  </Label>
                  <div className="flex flex-wrap gap-2 p-4 rounded-xl border border-border/60 bg-muted/20 min-h-[60px]">
                    {categories.map((cat: any) => (
                      <label key={cat.id} className={cn(
                        "flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-full border cursor-pointer transition-all duration-150",
                        form.vendor_category_ids.includes(cat.id)
                          ? "bg-foreground text-background border-foreground font-semibold"
                          : "bg-background text-foreground border-border/50 hover:border-primary/30",
                      )}>
                        <input type="checkbox" value={cat.id}
                          checked={form.vendor_category_ids.includes(cat.id)}
                          onChange={(e) => {
                            const ids = e.target.checked
                              ? [...form.vendor_category_ids, cat.id]
                              : form.vendor_category_ids.filter((id) => id !== cat.id);
                            setForm({ ...form, vendor_category_ids: ids });
                          }}
                          className="sr-only" />
                        {cat.name}
                      </label>
                    ))}
                  </div>
                  {errors.vendor_category_ids && <p className="text-xs text-destructive">{errors.vendor_category_ids}</p>}
                </div>
                <div className="space-y-1.5">
                  <Label className="text-xs font-semibold uppercase tracking-wide text-foreground/70">Notes</Label>
                  <Textarea rows={3} className={errors.notes && "border-destructive"} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} placeholder="Optional notes about this vendor..." />
                  {errors.notes && <p className="text-xs text-destructive">{errors.notes}</p>}
                </div>
              </div>
              <DialogFooter>
                <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
                <Button onClick={save} disabled={saving || workflowTypes.length === 0}>{saving ? "Submitting…" : "Submit for approval"}</Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>
        ) : null}
      />

      {/* Summary stats */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 stagger-children">
        {summaryCards.map((card, i) => (
          <div key={i} className={`relative bg-card border border-border/50 rounded-2xl p-4 overflow-hidden hover-lift`}>
            <div className="flex items-center justify-between mb-3">
              <span className="text-xs font-semibold uppercase tracking-wider text-foreground">{card.label}</span>
              <div className={`h-8 w-8 rounded-lg bg-gradient-to-br ${card.color} flex items-center justify-center`}>
                <card.icon className={`h-4 w-4 ${card.iconColor}`} />
              </div>
            </div>
            <div className="text-2xl font-bold text-foreground font-display">{card.value}</div>
          </div>
        ))}
      </div>

      <DataTable columns={baseColumns} data={vendors} exportFilename="vendors" emptyMessage="No vendors yet." searchPlaceholder="Search vendors..." />
      {sa.SweetAlert}
    </AppShell>
  );
}
