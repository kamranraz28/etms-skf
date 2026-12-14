import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { Button } from "@/components/ui/button";
import { DataTable, Column } from "@/components/ui/DataTable";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { Head, router } from "@inertiajs/react";
import { Activity, CheckCircle2, Edit3, FlaskConical, Globe, Link2, PauseCircle, Plus, Trash2 } from "lucide-react";
import { useMemo, useState } from "react";
import { cn } from "@/lib/utils";

const EMPTY_FORM = {
  name: "",
  operation: "",
  api_name: "",
  dev_api_name: "",
  sender: "",
  receiver: "",
  company_id: "",
  object: "",
  is_active: true,
  notes: "",
};

export default function ApiEndpoints({ endpoints = [], stats = {}, useDev: initialUseDev = false }: any) {
  const sa = useSweetAlert();
  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<any>(null);
  const [form, setForm] = useState<any>(EMPTY_FORM);
  const [saving, setSaving] = useState(false);
  const [statusFilter, setStatusFilter] = useState("all");
  const [useDev, setUseDev] = useState(!!initialUseDev);

  const openNew = () => {
    setEditing(null);
    setForm(EMPTY_FORM);
    setOpen(true);
  };

  const openEdit = (row: any) => {
    setEditing(row);
    setForm({
      name: row.name ?? "",
      operation: row.operation ?? "",
      api_name: row.api_name ?? "",
      dev_api_name: row.dev_api_name ?? "",
      sender: row.sender ?? "",
      receiver: row.receiver ?? "",
      company_id: row.company_id ?? "",
      object: row.object ?? "",
      is_active: !!row.is_active,
      notes: row.notes ?? "",
    });
    setOpen(true);
  };

  const save = () => {
    const name = form.name.trim();
    const operation = form.operation.trim();
    const apiName = form.api_name.trim();

    if (!name) {
      sa.alert("Name required", "Enter a display name for this endpoint.", "error");
      return;
    }
    if (!/^[a-z0-9_]+$/.test(operation)) {
      sa.alert("Invalid operation key", "Use lowercase letters, numbers and underscores only (for example rfq_create).", "error");
      return;
    }
    if (!apiName) {
      sa.alert("API name required", "Enter the API Hub apiName.", "error");
      return;
    }

    const payload = {
      name,
      operation,
      api_name: apiName,
      dev_api_name: form.dev_api_name.trim() || null,
      sender: form.sender.trim() || null,
      receiver: form.receiver.trim() || null,
      company_id: form.company_id.trim() || null,
      object: form.object.trim() || null,
      is_active: !!form.is_active,
      notes: form.notes.trim() || null,
    };

    setSaving(true);
    const url = editing ? `/app/api-endpoints/${editing.id}` : "/app/api-endpoints";
    const method = editing ? "put" : "post";

    router[method](url, payload, {
      preserveScroll: true,
      onSuccess: () => {
        setOpen(false);
        sa.alert("Saved", editing ? "API endpoint updated." : "API endpoint created.", "success");
      },
      onError: (e: any) => sa.alert("Error", Object.values(e).join(", "), "error"),
      onFinish: () => setSaving(false),
    });
  };

  const destroy = async (row: any) => {
    const ok = await sa.confirmAction(
      "Delete API endpoint?",
      `"${row.name}" (${row.operation}) will be removed. Calls for this operation will fall back to the built-in config, if present.`,
      "Delete",
    );
    if (!ok) return;

    router.delete(`/app/api-endpoints/${row.id}`, {
      preserveScroll: true,
      onSuccess: () => sa.alert("Deleted", "API endpoint deleted.", "success"),
      onError: (e: any) => sa.alert("Error", Object.values(e).join(", "), "error"),
    });
  };

  const switchEnvironment = (checked: boolean) => {
    setUseDev(checked);
    router.post("/app/api-endpoints/environment", { use_dev: checked }, {
      preserveScroll: true,
      onSuccess: () => sa.alert(
        "Environment updated",
        checked ? "Outbound calls will use development API names." : "Outbound calls will use production API names.",
        "success",
      ),
      onError: (e: any) => {
        setUseDev(!checked);
        sa.alert("Error", Object.values(e).join(", "), "error");
      },
    });
  };

  const filtered = useMemo(
    () => endpoints.filter((row: any) => {
      if (statusFilter === "active" && !row.is_active) return false;
      if (statusFilter === "inactive" && row.is_active) return false;
      return true;
    }),
    [endpoints, statusFilter],
  );

  const summaryCards = [
    { label: "Total Endpoints", value: stats.total ?? 0, icon: Link2, color: "from-primary/15 to-primary/5", iconColor: "text-primary" },
    { label: "Active", value: stats.active ?? 0, icon: CheckCircle2, color: "from-success/15 to-success/5", iconColor: "text-success" },
    { label: "Disabled", value: stats.inactive ?? 0, icon: PauseCircle, color: "from-warning/15 to-warning/5", iconColor: "text-warning" },
  ];

  const columns: Column[] = [
    {
      key: "name",
      label: "Endpoint",
      sortable: true,
      render: (row: any) => (
        <div className="flex items-start gap-2.5 min-w-[200px]">
          <div className="h-8 w-8 rounded-lg bg-primary/10 flex items-center justify-center text-primary shrink-0 mt-0.5">
            <Link2 className="h-4 w-4" />
          </div>
          <div className="min-w-0">
            <div className="font-semibold text-sm text-foreground">{row.name}</div>
            {row.notes && <div className="text-[10px] text-foreground/60 truncate max-w-[260px]">{row.notes}</div>}
          </div>
        </div>
      ),
    },
    {
      key: "operation",
      label: "Operation",
      sortable: true,
      render: (row: any) => (
        <span className="font-mono text-xs bg-muted/60 px-2 py-0.5 rounded-md whitespace-nowrap">{row.operation}</span>
      ),
    },
    {
      key: "api_name",
      label: "API Name",
      sortable: true,
      render: (row: any) => (
        <div className="max-w-[300px]">
          <div className="font-mono text-[11px] text-foreground break-all">{row.api_name}</div>
          {row.dev_api_name && (
            <div className="text-[10px] text-foreground/50 font-mono break-all mt-0.5">dev: {row.dev_api_name}</div>
          )}
        </div>
      ),
    },
    {
      key: "routing",
      label: "Routing",
      sortable: false,
      render: (row: any) => (
        <div className="text-[10px] text-foreground/70 space-y-0.5 whitespace-nowrap">
          <div><span className="text-foreground/50">Sender:</span> {row.sender || "default"}</div>
          <div><span className="text-foreground/50">Receiver:</span> {row.receiver || "default"}</div>
          {(row.company_id || row.object) && (
            <div className="font-mono">{row.company_id || "—"} / {row.object || "API name"}</div>
          )}
        </div>
      ),
    },
    {
      key: "is_active",
      label: "Status",
      sortable: true,
      render: (row: any) => (
        <span className={cn(
          "inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2 py-1 rounded-full border",
          row.is_active
            ? "bg-success/10 text-success border-success/25"
            : "bg-warning/10 text-warning border-warning/25",
        )}>
          {row.is_active ? <CheckCircle2 className="h-3 w-3" /> : <PauseCircle className="h-3 w-3" />}
          {row.is_active ? "Active" : "Disabled"}
        </span>
      ),
    },
    {
      key: "updated_at",
      label: "Updated",
      sortable: true,
      render: (row: any) => (
        <span className="text-[11px] text-foreground whitespace-nowrap">
          {row.updated_at ? new Date(row.updated_at).toLocaleDateString() : "—"}
        </span>
      ),
    },
    {
      key: "actions" as string,
      label: "Actions",
      className: "text-right",
      exportable: false,
      render: (row: any) => (
        <div className="inline-flex items-center gap-1">
          <Button size="sm" variant="ghost" className="h-7 w-7 p-0 hover:bg-primary/10" onClick={() => openEdit(row)} title="Edit">
            <Edit3 className="h-3.5 w-3.5 text-primary" />
          </Button>
          <Button size="sm" variant="ghost" className="h-7 w-7 p-0 hover:bg-destructive/10" onClick={() => destroy(row)} title="Delete">
            <Trash2 className="h-3.5 w-3.5 text-destructive" />
          </Button>
        </div>
      ),
    },
  ];

  return (
    <AppShell>
      <Head title="API Endpoints" />
      <PageHeader
        title="API Endpoints"
        description="Configure the SAP API Hub endpoints used by vendor, RFQ and purchase-order integration."
        actions={<Button onClick={openNew} className="gap-1.5"><Plus className="h-4 w-4" /> Add Endpoint</Button>}
      />

      <div className={cn(
        "panel mb-6 overflow-hidden border",
        useDev ? "border-warning/30" : "border-success/25",
      )}>
        <div className="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-start gap-3">
            <div className={cn(
              "h-10 w-10 rounded-xl flex items-center justify-center shrink-0",
              useDev ? "bg-warning/10 text-warning" : "bg-success/10 text-success",
            )}>
              {useDev ? <FlaskConical className="h-5 w-5" /> : <Globe className="h-5 w-5" />}
            </div>
            <div>
              <div className="text-sm font-bold text-foreground">API Environment</div>
              <div className="text-xs text-foreground/70 mt-0.5">
                Outbound calls use the {useDev ? "development" : "production"} API names.
              </div>
              <div className="text-[10px] text-foreground/60 mt-1">
                Inbound SAP → ETMS API names are configured on the API Hub, not here.
              </div>
            </div>
          </div>
          <div className="flex items-center gap-3 self-end sm:self-auto">
            <span className={cn(
              "text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full border",
              useDev
                ? "bg-warning/10 text-warning border-warning/25"
                : "bg-success/10 text-success border-success/25",
            )}>
              {useDev ? "Development" : "Production"}
            </span>
            <button
              type="button"
              onClick={() => switchEnvironment(!useDev)}
              className={`relative h-6 w-11 rounded-full transition-colors duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/50 focus-visible:ring-offset-2 ${useDev ? "bg-warning" : "bg-muted-foreground/30"}`}
              role="switch"
              aria-checked={useDev}
              aria-label="Use development API names"
              title={useDev ? "Switch to production API names" : "Switch to development API names"}
            >
              <span className={`absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow-md transition-all duration-300 ${useDev ? "translate-x-5" : "translate-x-0"}`} />
            </button>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6 stagger-children">
        {summaryCards.map((card, i) => (
          <div key={i} className="relative bg-card border border-border/50 rounded-2xl p-4 overflow-hidden hover-lift">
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

      <div className="rounded-xl border border-info/25 bg-info/5 px-4 py-3 mb-6 flex items-start gap-2">
        <Activity className="h-4 w-4 text-info shrink-0 mt-0.5" />
        <p className="text-[11px] text-foreground/80 leading-relaxed">
          Changes take effect immediately. API names are case-sensitive and must match the API Hub exactly.
          The Hub <span className="font-mono">object</span> header defaults to the selected API name.
          Disabling an endpoint blocks its integration calls. Deleting one falls back to the built-in configuration value, if available.
          The operation key is used by application code and cannot be changed after creation.
        </p>
      </div>

      <DataTable
        columns={columns}
        data={filtered}
        exportFilename="api-endpoints"
        emptyMessage="No API endpoints configured."
        searchPlaceholder="Search endpoint, operation, API name..."
        filterable
        filters={
          <div className="flex flex-col sm:flex-row items-end gap-3.5">
            <div className="w-full sm:flex-1 space-y-1.5">
              <label className="text-xs font-semibold uppercase tracking-wide text-foreground">Status</label>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25"
              >
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Disabled</option>
              </select>
            </div>
            {statusFilter !== "all" && (
              <Button variant="outline" onClick={() => setStatusFilter("all")} className="w-full sm:w-auto h-10 px-5 shrink-0">
                Clear
              </Button>
            )}
          </div>
        }
      />

      {open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setOpen(false)}>
          <div
            className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden animate-scale-in"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-center justify-between px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 shrink-0">
              <div className="flex items-center gap-2.5">
                <div className="h-8 w-8 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                  <Link2 className="h-4 w-4" />
                </div>
                <div>
                  <div className="text-sm font-bold text-foreground">{editing ? "Edit API Endpoint" : "Add API Endpoint"}</div>
                  <div className="text-[10px] text-foreground/60">SAP API Hub configuration</div>
                </div>
              </div>
              <Button variant="ghost" size="sm" onClick={() => setOpen(false)} className="h-8 w-8 p-0">✕</Button>
            </div>

            <div className="overflow-y-auto p-6 space-y-4">
              <div className="grid sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label>Display Name <span className="text-destructive">*</span></Label>
                  <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="Create RFQ" />
                </div>
                <div className="space-y-1.5">
                  <Label>Operation Key <span className="text-destructive">*</span></Label>
                  <Input
                    value={form.operation}
                    onChange={(e) => setForm({ ...form, operation: e.target.value })}
                    placeholder="rfq_create"
                    disabled={!!editing}
                    className="font-mono"
                  />
                  <p className="text-[10px] text-foreground/60">
                    {editing ? "Operation key cannot be changed." : "Lowercase letters, numbers and underscores only."}
                  </p>
                </div>
                <div className="space-y-1.5">
                  <Label>API Name (Production) <span className="text-destructive">*</span></Label>
                  <Input
                    value={form.api_name}
                    onChange={(e) => setForm({ ...form, api_name: e.target.value })}
                    placeholder="eTender_Create_RFQ__Inbound_API"
                    className="font-mono"
                  />
                  <p className="text-[10px] text-foreground/60">Sent to API Hub as the <span className="font-mono">apiName</span> header.</p>
                </div>
                <div className="space-y-1.5">
                  <Label>API Name (Dev)</Label>
                  <Input
                    value={form.dev_api_name}
                    onChange={(e) => setForm({ ...form, dev_api_name: e.target.value })}
                    placeholder="eTender_Create_RFQ__Inbound_API_dev"
                    className="font-mono"
                  />
                </div>
              </div>

              <div className="grid sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label>Sender</Label>
                  <Input value={form.sender} onChange={(e) => setForm({ ...form, sender: e.target.value })} placeholder="Use global default" className="font-mono" />
                </div>
                <div className="space-y-1.5">
                  <Label>Receiver</Label>
                  <Input value={form.receiver} onChange={(e) => setForm({ ...form, receiver: e.target.value })} placeholder="Use global default" className="font-mono" />
                </div>
                <div className="space-y-1.5">
                  <Label>Company ID</Label>
                  <Input value={form.company_id} onChange={(e) => setForm({ ...form, company_id: e.target.value })} placeholder="Use global default" className="font-mono" />
                </div>
                <div className="space-y-1.5">
                  <Label>Object Override</Label>
                  <Input value={form.object} onChange={(e) => setForm({ ...form, object: e.target.value })} placeholder="Defaults to API name" className="font-mono" />
                  <p className="text-[10px] text-foreground/60">Leave blank to send the selected API name as the Hub <span className="font-mono">object</span> header.</p>
                </div>
              </div>

              <div className="space-y-1.5">
                <Label>Notes</Label>
                <Textarea rows={3} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} placeholder="What this endpoint is used for..." />
              </div>

              <label className="flex items-center gap-2.5 rounded-xl border border-border/50 bg-muted/10 px-4 py-3 cursor-pointer">
                <input
                  type="checkbox"
                  checked={!!form.is_active}
                  onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
                  className="h-4 w-4 rounded border-border"
                />
                <span className="text-xs font-semibold text-foreground">Endpoint active</span>
                <span className="text-[10px] text-foreground/60">Disabled endpoints reject integration calls.</span>
              </label>
            </div>

            <div className="flex items-center justify-end gap-2 px-6 py-4 border-t border-border/40 bg-muted/10 shrink-0">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button onClick={save} disabled={saving}>{saving ? "Saving…" : editing ? "Save changes" : "Create endpoint"}</Button>
            </div>
          </div>
        </div>
      )}

      {sa.SweetAlert}
    </AppShell>
  );
}
