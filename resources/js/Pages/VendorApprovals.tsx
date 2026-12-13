import { useMemo, useState } from "react";
import { Head, router } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { Button } from "@/components/ui/button";
import { DataTable, Column } from "@/components/ui/DataTable";
import { Textarea } from "@/components/ui/textarea";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { cn } from "@/lib/utils";
import {
  ClipboardCheck, CheckCircle2, XCircle, Clock, ShieldCheck, X, Building2, AlertTriangle,
} from "lucide-react";

const FIELD_LABELS: [string, string][] = [
  ["name", "Name"],
  ["email", "Email"],
  ["phone", "Phone"],
  ["erp_code", "ERP Code"],
  ["account_group", "Vendor Account Group"],
  ["status", "Status"],
  ["bin", "BIN"],
  ["trade_license_no", "Trade License No."],
  ["tin_no", "TIN No."],
  ["proprietor_name", "Proprietor Name"],
  ["nid", "NID No."],
  ["country", "Country"],
  ["city", "City"],
  ["post_code", "Post Code"],
  ["region", "Region"],
  ["street", "Street"],
  ["search_term", "Vendor Short Name"],
  ["language", "Language"],
  ["currency", "Currency"],
  ["notes", "Notes"],
];

function typeLabel(type: string) {
  if (type === "create") return "New vendor";
  if (type === "delete") return "Delete vendor";
  return "Vendor change";
}

function typeClass(type: string) {
  if (type === "create") return "bg-success/10 text-success border-success/25";
  if (type === "delete") return "bg-destructive/10 text-destructive border-destructive/25";
  return "bg-info/10 text-info border-info/25";
}

function statusClass(status: string) {
  if (status === "approved") return "bg-success/10 text-success border-success/25";
  if (status === "rejected") return "bg-destructive/10 text-destructive border-destructive/25";
  return "bg-warning/10 text-warning border-warning/25";
}

export default function VendorApprovals({ requests = [], history = [], userRoles = [], categories = [] }: any) {
  const sa = useSweetAlert();
  const [detail, setDetail] = useState<any>(null);
  const [comment, setComment] = useState("");
  const [busy, setBusy] = useState<number | null>(null);

  const categoryName = (id: number) => categories.find((c: any) => c.id === id)?.name ?? `Category #${id}`;

  const approvedCount = history.filter((r: any) => r.status === "approved").length;
  const rejectedCount = history.filter((r: any) => r.status === "rejected").length;

  const canAct = (req: any) => !!(req?.current_step && userRoles.includes(req.current_step.role_name));

  const decide = async (req: any, decision: "approved" | "rejected") => {
    const label = decision === "approved" ? "Approve" : "Reject";
    const ok = await sa.confirmAction(
      `${label} vendor request?`,
      `${typeLabel(req.type)} for "${req.vendor?.name ?? "vendor"}" will be ${decision === "approved" ? "approved" : "rejected"}.`,
      label,
    );
    if (!ok) return;

    setBusy(req.id);
    router.post(`/app/vendor-approvals/${req.id}/decide`, { decision, comment }, {
      preserveScroll: true,
      onSuccess: (page: any) => {
        const flash = page.props?.flash ?? {};
        if (flash.warning) sa.alert("Approved with warning", flash.warning, "warning");
        else if (flash.success) sa.alert("Done", flash.success, flash.success?.includes("rejected") ? "warning" : "success");
        else if (flash.error) sa.alert("Error", flash.error, "error");
        setDetail(null);
        setComment("");
      },
      onError: (e: any) => sa.alert("Error", Object.values(e).join(", "), "error"),
      onFinish: () => setBusy(null),
    });
  };

  const pendingColumns: Column[] = [
    {
      key: "vendor", label: "Vendor", sortable: false,
      render: (r: any) => (
        <div className="min-w-0">
          <div className="font-semibold text-sm text-foreground truncate">{r.vendor?.name ?? "—"}</div>
          <div className="text-[10px] text-foreground/60">{r.vendor?.email}</div>
        </div>
      ),
    },
    {
      key: "type", label: "Request", sortable: false,
      render: (r: any) => (
        <span className={cn("text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border whitespace-nowrap", typeClass(r.type))}>
          {typeLabel(r.type)}
        </span>
      ),
    },
    {
      key: "requester", label: "Requested by", sortable: false,
      render: (r: any) => <span className="text-xs text-foreground whitespace-nowrap">{r.requester?.full_name ?? "—"}</span>,
    },
    {
      key: "step", label: "Current step", sortable: false,
      render: (r: any) => (
        <span className="text-xs font-semibold text-foreground whitespace-nowrap">
          {r.current_step?.label ?? "—"}
          <span className="ml-1 text-[10px] font-normal text-foreground/60">({r.current_step?.role_name})</span>
        </span>
      ),
    },
    {
      key: "submitted", label: "Submitted", sortable: false,
      render: (r: any) => <span className="text-xs text-foreground whitespace-nowrap">{r.submitted_at ? new Date(r.submitted_at).toLocaleString() : "—"}</span>,
    },
    {
      key: "actions" as string, label: "", className: "text-right", exportable: false,
      render: (r: any) => (
        <Button size="sm" variant="outline" className="h-8 px-3 text-xs" onClick={(e) => { e.stopPropagation(); setDetail(r); setComment(""); }}>
          Review
        </Button>
      ),
    },
  ];

  const historyColumns: Column[] = [
    {
      key: "vendor", label: "Vendor", sortable: false,
      render: (r: any) => <span className="text-xs font-medium text-foreground">{r.vendor?.name ?? "—"}</span>,
    },
    { key: "type", label: "Request", sortable: false, render: (r: any) => <span className="text-xs text-foreground">{typeLabel(r.type)}</span> },
    {
      key: "status", label: "Result", sortable: false,
      render: (r: any) => (
        <span className={cn("text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border", statusClass(r.status))}>
          {r.status}
        </span>
      ),
    },
    { key: "requester", label: "Requested by", sortable: false, render: (r: any) => <span className="text-xs text-foreground">{r.requester?.full_name ?? "—"}</span> },
    { key: "decided", label: "Decided", sortable: false, render: (r: any) => <span className="text-xs text-foreground whitespace-nowrap">{r.decided_at ? new Date(r.decided_at).toLocaleString() : "—"}</span> },
  ];

  const proposedRows = useMemo(() => {
    if (!detail) return [];
    const payload = detail.payload ?? {};
    return FIELD_LABELS
      .map(([key, label]) => ({
        key,
        label,
        current: detail.vendor?.[key],
        proposed: payload[key],
      }))
      .filter((row) => {
        if (detail.type === "create") return row.proposed !== null && row.proposed !== undefined && row.proposed !== "";
        return String(row.current ?? "") !== String(row.proposed ?? "");
      });
  }, [detail]);

  return (
    <AppShell>
      <Head title="Vendor Approvals" />
      <PageHeader
        title="Vendor Approvals"
        description="Approve or reject vendor registration, changes and deletions. Steps follow the configured vendor workflow."
      />

      <div className="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6 stagger-children">
        {[
          { label: "Pending", value: requests.length, icon: Clock, color: "from-warning/15 to-warning/5", iconColor: "text-warning" },
          { label: "Approved", value: approvedCount, icon: CheckCircle2, color: "from-success/15 to-success/5", iconColor: "text-success" },
          { label: "Rejected", value: rejectedCount, icon: XCircle, color: "from-destructive/15 to-destructive/5", iconColor: "text-destructive" },
        ].map((card: any, i: number) => (
          <div key={i} className="relative bg-card border border-border/50 rounded-2xl p-4 overflow-hidden hover-lift">
            <div className="flex items-center justify-between mb-3">
              <span className="text-xs font-semibold uppercase tracking-wider text-foreground">{card.label}</span>
              <div className={`h-8 w-8 rounded-lg bg-gradient-to-br ${card.color} flex items-center justify-center`}>
                <card.icon className={`h-4 w-4 ${card.iconColor}`} />
              </div>
            </div>
            <div className="text-xl md:text-2xl font-bold text-foreground font-display">{card.value}</div>
          </div>
        ))}
      </div>

      <div className="panel overflow-hidden mb-8">
        <div className="panel-header">
          <div className="panel-title">
            <div className="h-7 w-7 rounded-lg bg-warning/15 flex items-center justify-center text-warning">
              <ClipboardCheck className="h-3.5 w-3.5" />
            </div>
            Pending Requests ({requests.length})
          </div>
        </div>
        <DataTable
          columns={pendingColumns}
          data={requests}
          onRowClick={(r: any) => { setDetail(r); setComment(""); }}
          searchable={false}
          exportable={false}
          hidePageSize
          pageSize={50}
          compact
          emptyMessage="No vendor requests are waiting for approval."
        />
      </div>

      <div className="panel overflow-hidden">
        <div className="panel-header">
          <div className="panel-title">
            <div className="h-7 w-7 rounded-lg bg-muted/60 flex items-center justify-center text-foreground/70">
              <ShieldCheck className="h-3.5 w-3.5" />
            </div>
            Recent Decisions
          </div>
        </div>
        <DataTable
          columns={historyColumns}
          data={history}
          searchable
          exportable={false}
          hidePageSize
          pageSize={50}
          compact
          emptyMessage="No vendor requests have been decided yet."
        />
      </div>

      {detail && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setDetail(null)}>
          <div className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-3xl max-h-[90vh] overflow-hidden animate-scale-in flex flex-col" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 shrink-0">
              <div className="min-w-0">
                <div className="flex items-center gap-2 font-bold text-sm text-foreground">
                  <Building2 className="h-4 w-4 text-accent" />
                  <span className="truncate">{detail.vendor?.name ?? "Vendor"}</span>
                  <span className={cn("text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border", typeClass(detail.type))}>
                    {typeLabel(detail.type)}
                  </span>
                </div>
                <div className="text-[10px] text-foreground/60 mt-1">
                  Requested by {detail.requester?.full_name ?? "—"} · {detail.workflow_type?.name ?? "Workflow"} · {detail.current_step?.label ?? "—"}
                </div>
              </div>
              <button onClick={() => setDetail(null)} className="h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors shrink-0">
                <X className="h-4 w-4" />
              </button>
            </div>

            <div className="overflow-y-auto p-6 space-y-5 flex-1">
              {detail.type === "delete" ? (
                <div className="bg-destructive/5 border border-destructive/20 rounded-xl p-4 flex items-start gap-3">
                  <AlertTriangle className="h-5 w-5 text-destructive shrink-0 mt-0.5" />
                  <div>
                    <div className="text-sm font-bold text-destructive">Delete this vendor</div>
                    <div className="text-xs text-foreground/80 mt-1">
                      The vendor will be soft-deleted. Historical bids, purchase orders and claims will keep the vendor reference.
                    </div>
                  </div>
                </div>
              ) : (
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60 mb-2">Proposed details</div>
                  {proposedRows.length === 0 ? (
                    <div className="text-xs text-foreground/60 bg-muted/20 border border-border/40 rounded-xl p-3">No field changes.</div>
                  ) : (
                    <div className="overflow-x-auto rounded-xl border border-border/40">
                      <table className="w-full text-xs">
                        <thead>
                          <tr className="bg-muted/40 border-b border-border/40">
                            <th className="px-3 py-2 text-left font-semibold text-foreground/80">Field</th>
                            {detail.type !== "create" && <th className="px-3 py-2 text-left font-semibold text-foreground/80">Current</th>}
                            <th className="px-3 py-2 text-left font-semibold text-foreground/80">Proposed</th>
                          </tr>
                        </thead>
                        <tbody>
                          {proposedRows.map((row: any) => (
                            <tr key={row.key} className="border-b border-border/20 last:border-0">
                              <td className="px-3 py-2 font-semibold text-foreground whitespace-nowrap">{row.label}</td>
                              {detail.type !== "create" && <td className="px-3 py-2 text-foreground/60 break-words">{row.current ?? "—"}</td>}
                              <td className="px-3 py-2 text-foreground font-medium break-words">{row.proposed ?? "—"}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </div>
              )}

              {detail.type !== "delete" && (
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60 mb-2">Categories</div>
                  <div className="flex flex-wrap gap-1.5">
                    {(detail.payload?.vendor_category_ids ?? []).length === 0 ? (
                      <span className="text-xs text-foreground/60">No categories proposed.</span>
                    ) : (
                      (detail.payload.vendor_category_ids ?? []).map((id: number) => (
                        <span key={id} className="text-[10px] bg-accent/10 text-accent px-2 py-0.5 rounded-full font-semibold border border-accent/15">
                          {categoryName(id)}
                        </span>
                      ))
                    )}
                  </div>
                </div>
              )}

              {(detail.approvals ?? []).length > 0 && (
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60 mb-2">Approval history</div>
                  <div className="space-y-2">
                    {detail.approvals.map((a: any) => (
                      <div key={a.id} className="flex items-start justify-between gap-3 bg-muted/15 border border-border/40 rounded-lg px-3 py-2">
                        <div className="min-w-0">
                          <div className="text-xs font-semibold text-foreground">{a.step} · {a.decision}</div>
                          <div className="text-[10px] text-foreground/70 mt-0.5">
                            {a.actor?.full_name ?? "—"} · {a.acted_at ? new Date(a.acted_at).toLocaleString() : "—"}
                            {a.comment ? ` · "${a.comment}"` : ""}
                          </div>
                        </div>
                        <span className={cn("text-[9px] font-bold uppercase px-1.5 py-0.5 rounded-md border shrink-0", statusClass(a.decision))}>
                          {a.decision}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {canAct(detail) ? (
                <div className="space-y-2">
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Comment</div>
                  <Textarea value={comment} onChange={(e) => setComment(e.target.value)} rows={3} placeholder="Optional approval / rejection comment..." className="text-xs" />
                </div>
              ) : (
                <div className="text-xs text-foreground/70 bg-muted/20 border border-border/40 rounded-xl p-3">
                  This request is waiting for <span className="font-semibold text-foreground">{detail.current_step?.label}</span> ({detail.current_step?.role_name}). Your role cannot act on this step.
                </div>
              )}
            </div>

            <div className="flex items-center justify-end gap-2 px-6 py-4 border-t border-border/40 bg-muted/10 shrink-0">
              <Button variant="outline" onClick={() => setDetail(null)}>Close</Button>
              {canAct(detail) && (
                <>
                  <Button variant="outline" className="gap-1.5 text-destructive border-destructive/30 hover:bg-destructive/10" onClick={() => decide(detail, "rejected")} disabled={busy === detail.id}>
                    <XCircle className="h-4 w-4" /> Reject
                  </Button>
                  <Button className="gap-1.5" onClick={() => decide(detail, "approved")} disabled={busy === detail.id}>
                    <CheckCircle2 className="h-4 w-4" /> {busy === detail.id ? "Saving…" : "Approve"}
                  </Button>
                </>
              )}
            </div>
          </div>
        </div>
      )}

      {sa.SweetAlert}
    </AppShell>
  );
}
