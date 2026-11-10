import { useMemo, useState } from "react";
import { Head } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { DataTable, Column } from "@/components/ui/DataTable";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import {
  Activity, ArrowDownLeft, ArrowUpRight, CheckCircle2, XCircle,
  TriangleAlert, Clock, Monitor, X, ShieldCheck,
} from "lucide-react";

function fmt(value: any) {
  if (!value) return "—";
  const d = new Date(value);
  return isNaN(d.getTime()) ? "—" : d.toLocaleString();
}

const STATUS_STYLES: Record<string, string> = {
  success: "bg-success/10 text-success border-success/25",
  failed: "bg-destructive/10 text-destructive border-destructive/25",
  partial: "bg-warning/10 text-warning border-warning/25",
};

function StatusPill({ status }: { status: string }) {
  return (
    <span className={cn("inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border", STATUS_STYLES[status] ?? "bg-muted/60 text-foreground border-border/40")}>
      {status}
    </span>
  );
}

function DirectionPill({ direction }: { direction: string }) {
  const inbound = direction === "inbound";
  return (
    <span className={cn(
      "inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border",
      inbound ? "bg-info/10 text-info border-info/25" : "bg-accent/10 text-accent border-accent/25",
    )}>
      {inbound ? <ArrowDownLeft className="h-3 w-3" /> : <ArrowUpRight className="h-3 w-3" />}
      {direction}
    </span>
  );
}

export default function IntegrationLog({ logs, stats }: any) {
  const [detail, setDetail] = useState<any>(null);
  const [direction, setDirection] = useState("");
  const [status, setStatus] = useState("");
  const [operation, setOperation] = useState("");

  const operations = useMemo(
    () => [...new Set((logs ?? []).map((l: any) => l.operation).filter(Boolean))].sort(),
    [logs]
  );

  const filtered = useMemo(() => (logs ?? []).filter((l: any) => {
    if (direction && l.direction !== direction) return false;
    if (status && l.status !== status) return false;
    if (operation && l.operation !== operation) return false;
    return true;
  }), [logs, direction, status, operation]);

  const cards = [
    { label: "Total Calls", value: stats?.total ?? 0, icon: Activity, color: "from-primary/15 to-primary/5", iconColor: "text-primary" },
    { label: "Successful", value: stats?.success ?? 0, icon: CheckCircle2, color: "from-success/15 to-success/5", iconColor: "text-success" },
    { label: "Partial", value: stats?.partial ?? 0, icon: TriangleAlert, color: "from-warning/15 to-warning/5", iconColor: "text-warning" },
    { label: "Failed", value: stats?.failed ?? 0, icon: XCircle, color: "from-destructive/15 to-destructive/5", iconColor: "text-destructive" },
  ];

  const columns: Column[] = [
    {
      key: "created_at",
      label: "Received",
      sortable: true,
      render: (r: any) => <span className="text-[11px] text-foreground whitespace-nowrap">{fmt(r.created_at)}</span>,
    },
    {
      key: "direction",
      label: "Direction",
      sortable: true,
      render: (r: any) => <DirectionPill direction={r.direction} />,
    },
    {
      key: "operation",
      label: "Operation",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground whitespace-nowrap">{r.operation}</span>,
    },
    {
      key: "status",
      label: "Status",
      sortable: true,
      render: (r: any) => <StatusPill status={r.status} />,
    },
    {
      key: "http_status",
      label: "HTTP",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground">{r.http_status ?? "—"}</span>,
    },
    {
      key: "records",
      label: "Records",
      sortable: false,
      render: (r: any) => (
        <span className="text-[11px] text-foreground whitespace-nowrap">
          <span className="text-success font-semibold">+{r.records_created ?? 0}</span>
          {" / "}
          <span className="text-accent font-semibold">~{r.records_updated ?? 0}</span>
        </span>
      ),
    },
    {
      key: "duration_ms",
      label: "Duration",
      sortable: true,
      render: (r: any) => <span className="font-mono text-[11px] text-foreground whitespace-nowrap">{r.duration_ms != null ? `${r.duration_ms} ms` : "—"}</span>,
    },
    {
      key: "ip",
      label: "Caller IP",
      sortable: true,
      render: (r: any) => <span className="font-mono text-[11px] text-foreground whitespace-nowrap">{r.ip ?? "—"}</span>,
    },
  ];

  return (
    <AppShell>
      <Head title="Integration Log" />
      <PageHeader
        title="Integration Log"
        description="Every SAP integration call is recorded here with its payload, result and caller identity."
      />

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 stagger-children">
        {cards.map((card: any, i: number) => (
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

      <DataTable
        columns={columns}
        data={filtered}
        onRowClick={(r: any) => setDetail(r)}
        filterable
        exportFilename="sap-integration-log"
        searchPlaceholder="Search operation, status, IP..."
        emptyMessage="No integration calls recorded yet."
        filters={
          <div className="flex flex-col sm:flex-row items-end gap-3.5">
            <div className="w-full sm:flex-1 space-y-1.5">
              <label className="text-xs font-semibold uppercase tracking-wide text-foreground">Direction</label>
              <select className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25 transition-all" value={direction} onChange={(e) => setDirection(e.target.value)}>
                <option value="">All directions</option>
                <option value="inbound">Inbound (SAP → ETMS)</option>
                <option value="outbound">Outbound (ETMS → SAP)</option>
              </select>
            </div>
            <div className="w-full sm:flex-1 space-y-1.5">
              <label className="text-xs font-semibold uppercase tracking-wide text-foreground">Operation</label>
              <select className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25 transition-all" value={operation} onChange={(e) => setOperation(e.target.value)}>
                <option value="">All operations</option>
                {operations.map((op: any) => <option key={op} value={op}>{op}</option>)}
              </select>
            </div>
            <div className="w-full sm:flex-1 space-y-1.5">
              <label className="text-xs font-semibold uppercase tracking-wide text-foreground">Status</label>
              <select className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25 transition-all" value={status} onChange={(e) => setStatus(e.target.value)}>
                <option value="">All statuses</option>
                <option value="success">Success</option>
                <option value="partial">Partial</option>
                <option value="failed">Failed</option>
              </select>
            </div>
            {(direction || status || operation) && (
              <Button variant="outline" onClick={() => { setDirection(""); setStatus(""); setOperation(""); }} className="w-full sm:w-auto h-10 px-5 shrink-0">Clear</Button>
            )}
          </div>
        }
      />

      {detail && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setDetail(null)}>
          <div className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-3xl max-h-[88vh] overflow-hidden animate-scale-in" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20">
              <div className="flex items-center gap-2.5 font-bold text-sm text-foreground">
                <Activity className="h-4 w-4 text-accent" /> {detail.operation}
                <StatusPill status={detail.status} />
              </div>
              <button onClick={() => setDetail(null)} className="h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors">
                <X className="h-4 w-4" />
              </button>
            </div>
            <div className="overflow-y-auto max-h-[calc(88vh-64px)] p-6 space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Direction</div>
                  <div className="mt-1"><DirectionPill direction={detail.direction} /></div>
                </div>
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Received</div>
                  <div className="text-xs font-medium text-foreground mt-1">{fmt(detail.created_at)}</div>
                </div>
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">HTTP / Duration</div>
                  <div className="text-xs font-mono text-foreground mt-1">{detail.http_status ?? "—"} · {detail.duration_ms != null ? `${detail.duration_ms} ms` : "—"}</div>
                </div>
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">External Ref</div>
                  <div className="text-xs font-mono text-foreground mt-1">{detail.external_ref ?? "—"}</div>
                </div>
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Caller IP</div>
                  <div className="text-xs font-mono text-foreground mt-1 flex items-center gap-1.5"><Monitor className="h-3.5 w-3.5" />{detail.ip ?? "—"}</div>
                </div>
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Records</div>
                  <div className="text-xs text-foreground mt-1">+{detail.records_created ?? 0} created · ~{detail.records_updated ?? 0} updated</div>
                </div>
                <div className="sm:col-span-2">
                  <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">Key Fingerprint</div>
                  <div className="text-xs font-mono text-foreground mt-1 flex items-center gap-1.5"><ShieldCheck className="h-3.5 w-3.5" />{detail.token_fingerprint ?? "—"}</div>
                </div>
              </div>

              {detail.error_message && (
                <div>
                  <div className="text-[10px] font-bold uppercase tracking-wider text-destructive mb-1.5">Error</div>
                  <div className="text-xs text-destructive bg-destructive/5 border border-destructive/20 rounded-xl p-3 font-mono break-words">{detail.error_message}</div>
                </div>
              )}

              <div>
                <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60 mb-1.5">Request Payload</div>
                <pre className="text-[11px] font-mono text-foreground whitespace-pre-wrap break-all bg-muted/30 border border-border/40 rounded-xl p-3 max-h-64 overflow-auto">
{JSON.stringify(detail.request_payload ?? {}, null, 2)}
                </pre>
              </div>

              <div>
                <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60 mb-1.5">Response</div>
                <pre className="text-[11px] font-mono text-foreground whitespace-pre-wrap break-all bg-muted/30 border border-border/40 rounded-xl p-3 max-h-64 overflow-auto">
{JSON.stringify(detail.response_payload ?? {}, null, 2)}
                </pre>
              </div>
            </div>
          </div>
        </div>
      )}
    </AppShell>
  );
}
