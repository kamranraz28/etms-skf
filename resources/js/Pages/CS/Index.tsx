import { Link, Head } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { DataTable, Column } from "@/components/ui/DataTable";
import { Scale, Workflow, CheckCircle2, XCircle, ExternalLink } from "lucide-react";
import { useMemo, useState } from "react";

export default function CsIndex({ rows = [] }: any) {
  const [filter, setFilter] = useState("all");

  const isPending = (status: string) => {
    const s = (status ?? "").toLowerCase();
    return s === "pending_approval" || s === "pending" || s.includes("review");
  };

  const tableRows = useMemo(() => (rows as any[]).map((r: any) => ({
    ...r,
    cs_number: `CS-${r.id}`,
    tender_number: r.tender?.tender_number ?? "—",
    tender_title: r.tender?.title ?? "Untitled statement",
    workflow_name: r.workflow_type?.name ?? "—",
  })), [rows]);

  const stats = useMemo(() => {
    const total = rows.length;
    const pending = rows.filter((r: any) => isPending(r.status)).length;
    const approved = rows.filter((r: any) => (r.status ?? "").toLowerCase() === "approved").length;
    const rejected = rows.filter((r: any) => (r.status ?? "").toLowerCase() === "rejected").length;
    return { total, pending, approved, rejected };
  }, [rows]);

  const filteredCS = useMemo(() => tableRows.filter((r: any) => {
    if (filter === "all") return true;
    if (filter === "pending") return isPending(r.status);
    return (r.status ?? "").toLowerCase() === filter;
  }), [tableRows, filter]);

  const columns: Column[] = [
    {
      key: "cs_number",
      label: "CS No",
      sortable: true,
      render: (r: any) => (
        <span className="font-mono text-xs font-semibold bg-muted/60 px-2 py-0.5 rounded-md whitespace-nowrap">
          {r.cs_number}
        </span>
      ),
    },
    {
      key: "tender_number",
      label: "Tender No",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground whitespace-nowrap">{r.tender_number}</span>,
    },
    {
      key: "tender_title",
      label: "Title",
      sortable: true,
      render: (r: any) => (
        <span className="font-semibold text-sm text-foreground max-w-[260px] truncate block">{r.tender_title}</span>
      ),
    },
    {
      key: "workflow_name",
      label: "Workflow",
      sortable: true,
      render: (r: any) => r.workflow_type?.name
        ? (
          <span className="inline-flex items-center gap-1.5 text-[10px] font-semibold text-accent bg-accent/5 px-2 py-0.5 rounded-md border border-accent/10 whitespace-nowrap">
            <Workflow className="h-3 w-3" /> {r.workflow_type.name}
          </span>
        )
        : <span className="text-xs text-foreground/60">—</span>,
    },
    {
      key: "status",
      label: "Status",
      sortable: true,
      render: (r: any) => <StatusBadge status={r.status} />,
    },
    {
      key: "created_at",
      label: "Created",
      sortable: true,
      render: (r: any) => (
        <span className="text-xs text-foreground whitespace-nowrap">
          {r.created_at ? new Date(r.created_at).toLocaleDateString() : "—"}
        </span>
      ),
    },
    {
      key: "actions" as string,
      label: "Action",
      className: "text-right",
      exportable: false,
      render: (r: any) => (
        <Link href={`/app/cs/${r.id}`}>
          <Button size="sm" variant="outline" className="h-8 py-0 px-3 text-xs gap-1">
            View CS <ExternalLink className="h-3.5 w-3.5" />
          </Button>
        </Link>
      ),
    },
  ];

  const summaryCards = [
    { key: "all", label: "All Statements", value: stats.total, icon: Scale, color: "from-primary/15 to-primary/5", iconColor: "text-primary" },
    { key: "pending", label: "Pending Review", value: stats.pending, icon: Workflow, color: "from-warning/15 to-warning/5", iconColor: "text-warning" },
    { key: "approved", label: "Approved", value: stats.approved, icon: CheckCircle2, color: "from-success/15 to-success/5", iconColor: "text-success" },
    { key: "rejected", label: "Rejected", value: stats.rejected, icon: XCircle, color: "from-destructive/15 to-destructive/5", iconColor: "text-destructive" },
  ];

  return (
    <AppShell>
      <Head title="Comparative Statements" />
      <PageHeader
        title="Comparative Statements"
        description="Evaluated bid comparison statements prepared for multi-level approval workflows."
      />

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 stagger-children">
        {summaryCards.map((card: any, i: number) => (
          <button
            key={card.key}
            onClick={() => setFilter(card.key)}
            className={`text-left relative bg-card border rounded-2xl p-4 overflow-hidden transition-all duration-200 ${
              filter === card.key ? "border-primary shadow-md ring-2 ring-primary/10" : "border-border/60 hover-lift"
            }`}
            style={{ animationDelay: `${i * 0.04}s` }}
          >
            <div className="flex items-center justify-between mb-3">
              <span className="text-xs font-semibold uppercase tracking-wider text-foreground">{card.label}</span>
              <div className={`h-8 w-8 rounded-lg bg-gradient-to-br ${card.color} flex items-center justify-center`}>
                <card.icon className={`h-4 w-4 ${card.iconColor}`} />
              </div>
            </div>
            <div className="text-xl md:text-2xl font-bold text-foreground font-display">{card.value}</div>
          </button>
        ))}
      </div>

      <DataTable
        columns={columns}
        data={filteredCS}
        exportFilename="comparative-statements"
        emptyMessage="No comparative statements found."
        searchPlaceholder="Search CS no, tender, title, workflow, status..."
        filterable
        filters={
          <div className="flex flex-col sm:flex-row items-end gap-3.5">
            <div className="w-full sm:flex-1 space-y-1.5">
              <label className="text-xs font-semibold uppercase tracking-wide text-foreground">Status</label>
              <select
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
                className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25 transition-all"
              >
                <option value="all">All statuses</option>
                <option value="pending">Pending Review</option>
                <option value="approved">Approved</option>
                <option value="draft">Draft</option>
                <option value="re_tendered">Re-tendered</option>
                <option value="rejected">Rejected</option>
              </select>
            </div>
            {filter !== "all" && (
              <Button variant="outline" onClick={() => setFilter("all")} className="w-full sm:w-auto h-10 px-5 shrink-0">
                Clear
              </Button>
            )}
          </div>
        }
      />
    </AppShell>
  );
}
