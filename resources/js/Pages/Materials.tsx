import { useMemo, useState } from "react";
import { Head } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { DataTable, Column } from "@/components/ui/DataTable";
import { cn } from "@/lib/utils";
import { Database, Barcode, Layers, Clock, X, Factory, Package } from "lucide-react";

function fmt(value: any) {
  if (!value) return "—";
  const d = new Date(value);
  return isNaN(d.getTime()) ? "—" : d.toLocaleString();
}

export default function Materials({ materials, mpns, stats }: any) {
  const [tab, setTab] = useState<"materials" | "mpns">("materials");
  const [detail, setDetail] = useState<any>(null);

  const materialColumns: Column[] = [
    {
      key: "material_number",
      label: "Material No",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs bg-muted/60 px-2 py-0.5 rounded-md whitespace-nowrap">{r.material_number}</span>,
    },
    {
      key: "description",
      label: "Description",
      sortable: true,
      render: (r: any) => (
        <div className="min-w-0 max-w-[280px]">
          <div className="text-xs font-semibold text-foreground truncate">{r.description ?? "—"}</div>
          {r.old_material_number && <div className="text-[10px] text-foreground/60 mt-0.5">Old: {r.old_material_number}</div>}
        </div>
      ),
    },
    {
      key: "material_group",
      label: "Material Group",
      sortable: true,
      render: (r: any) => (
        <div className="min-w-0 max-w-[220px]">
          <div className="text-xs font-semibold text-foreground">{r.material_group ?? "—"}</div>
          {r.material_group_desc && <div className="text-[10px] text-foreground/60 truncate">{r.material_group_desc}</div>}
        </div>
      ),
    },
    {
      key: "material_type",
      label: "Type",
      sortable: true,
      render: (r: any) => (
        <div className="min-w-0 max-w-[180px]">
          <div className="text-xs text-foreground">{r.material_type ?? "—"}</div>
          {r.material_type_desc && <div className="text-[10px] text-foreground/60 truncate">{r.material_type_desc}</div>}
        </div>
      ),
    },
    {
      key: "base_uom",
      label: "Base UoM",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground">{r.base_uom ?? "—"}</span>,
    },
    {
      key: "plants",
      label: "Plants",
      sortable: false,
      render: (r: any) => (
        <span className="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-md bg-primary/10 text-primary border border-primary/20">
          <Factory className="h-3 w-3" /> {(r.plants ?? []).length}
        </span>
      ),
    },
    {
      key: "synced_at",
      label: "Synced",
      sortable: true,
      render: (r: any) => <span className="text-[11px] text-foreground whitespace-nowrap">{fmt(r.synced_at)}</span>,
    },
  ];

  const mpnColumns: Column[] = [
    {
      key: "mpn_material_number",
      label: "MPN Material No",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs bg-muted/60 px-2 py-0.5 rounded-md whitespace-nowrap">{r.mpn_material_number}</span>,
    },
    {
      key: "internal_material_no",
      label: "Internal Material No",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground">{r.internal_material_no ?? "—"}</span>,
    },
    {
      key: "manufacturer_parts_no",
      label: "Manufacturer Part No",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground">{r.manufacturer_parts_no ?? "—"}</span>,
    },
    {
      key: "description",
      label: "Description",
      sortable: true,
      render: (r: any) => <div className="text-xs text-foreground max-w-[260px] truncate">{r.description ?? "—"}</div>,
    },
    {
      key: "material_group",
      label: "Material Group",
      sortable: true,
      render: (r: any) => (
        <div className="min-w-0 max-w-[200px]">
          <div className="text-xs text-foreground">{r.material_group ?? "—"}</div>
          {r.material_group_desc && <div className="text-[10px] text-foreground/60 truncate">{r.material_group_desc}</div>}
        </div>
      ),
    },
    {
      key: "base_uom",
      label: "Base UoM",
      sortable: true,
      render: (r: any) => <span className="font-mono text-xs text-foreground">{r.base_uom ?? "—"}</span>,
    },
    {
      key: "synced_at",
      label: "Synced",
      sortable: true,
      render: (r: any) => <span className="text-[11px] text-foreground whitespace-nowrap">{fmt(r.synced_at)}</span>,
    },
  ];

  const cards = useMemo(() => ([
    { label: "Materials", value: stats?.materials ?? 0, icon: Package, color: "from-primary/15 to-primary/5", iconColor: "text-primary" },
    { label: "MPN Mappings", value: stats?.mpns ?? 0, icon: Barcode, color: "from-accent/15 to-accent/5", iconColor: "text-accent" },
    { label: "Last Material Sync", value: fmt(stats?.last_material_sync), icon: Clock, color: "from-success/15 to-success/5", iconColor: "text-success", small: true },
    { label: "Last MPN Sync", value: fmt(stats?.last_mpn_sync), icon: Clock, color: "from-info/15 to-info/5", iconColor: "text-info", small: true },
  ]), [stats]);

  const detailFields = detail ? [
    ["Material Number", detail.material_number],
    ["Description", detail.description],
    ["Material Type", [detail.material_type, detail.material_type_desc].filter(Boolean).join(" · ")],
    ["Material Group", [detail.material_group, detail.material_group_desc].filter(Boolean).join(" · ")],
    ["Industry Sector", detail.industry_sector],
    ["Base Unit of Measure", detail.base_uom],
    ["Old Material / Marketing ID", detail.old_material_number],
    ["Division", [detail.division_id, detail.division_desc].filter(Boolean).join(" · ")],
    ["Product Hierarchy", detail.product_hierarchy],
    ["Item Category Group", [detail.item_category_group, detail.item_category_group_desc].filter(Boolean).join(" · ")],
    ["External Material Group", [detail.external_material_group, detail.external_material_group_desc].filter(Boolean).join(" · ")],
    ["Gross Weight", detail.gross_weight != null ? `${detail.gross_weight} ${detail.weight_unit ?? ""}`.trim() : null],
    ["Net Weight", detail.net_weight != null ? `${detail.net_weight} ${detail.weight_unit ?? ""}`.trim() : null],
    ["Volume", detail.volume != null ? `${detail.volume} ${detail.volume_unit ?? ""}`.trim() : null],
    ["Size / Dimensions", [detail.size_dimensions, detail.dimension_unit].filter(Boolean).join(" ")],
    ["Packaging Material Type", detail.packaging_material_type],
    ["Source", detail.source],
    ["Last Synced", fmt(detail.synced_at)],
  ] : [];

  const plantFields: [string, string][] = [
    ["plant", "Plant"],
    ["storage_location", "Storage Location"],
    ["purchasing_group", "Purchasing Group"],
    ["profit_center", "Profit Center"],
    ["valuation_area", "Valuation Area"],
    ["valuation_class", "Valuation Class"],
    ["price_control_indicator", "Price Control"],
    ["moving_average_price", "Moving Avg Price"],
    ["standard_price", "Standard Price"],
    ["price_unit", "Price Unit"],
    ["unit_of_issue", "Unit of Issue"],
    ["batch_management", "Batch Mgmt"],
    ["sales_organization", "Sales Org"],
    ["distribution_channel", "Distribution Channel"],
    ["sales_unit", "Sales Unit"],
  ];

  return (
    <AppShell>
      <Head title="Materials & MPN" />
      <PageHeader
        title="Materials & MPN"
        description="Material master and manufacturer part number data synchronised from SAP. Used for validation when creating PRs, tenders and RFQs."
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
            <div className={cn("font-bold text-foreground font-display truncate", card.small ? "text-sm" : "text-xl md:text-2xl")}>{card.value}</div>
          </div>
        ))}
      </div>

      <div className="flex items-center gap-2 mb-4">
        {[
          { key: "materials", label: "Material Master", count: stats?.materials ?? 0, icon: Package },
          { key: "mpns", label: "MPN Mapping", count: stats?.mpns ?? 0, icon: Barcode },
        ].map((t: any) => (
          <button
            key={t.key}
            onClick={() => setTab(t.key)}
            className={cn(
              "inline-flex items-center gap-2 h-9 px-4 rounded-xl text-xs font-semibold border transition-all",
              tab === t.key
                ? "bg-accent/10 border-accent/30 text-accent"
                : "bg-card border-border/50 text-foreground/70 hover:bg-muted/40",
            )}
          >
            <t.icon className="h-3.5 w-3.5" /> {t.label}
            <span className="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-muted/60">{t.count}</span>
          </button>
        ))}
      </div>

      {tab === "materials" ? (
        <DataTable
          columns={materialColumns}
          data={materials ?? []}
          onRowClick={(r: any) => setDetail(r)}
          exportFilename="material-master"
          searchPlaceholder="Search materials by number, description, group..."
          emptyMessage="No material master data received yet. It will appear once SAP calls /api/sap/v1/material-master."
        />
      ) : (
        <DataTable
          columns={mpnColumns}
          data={mpns ?? []}
          exportFilename="mpn-mappings"
          searchPlaceholder="Search MPN by material, part number, description..."
          emptyMessage="No MPN mappings received yet. They will appear once SAP calls /api/sap/v1/mpns."
        />
      )}

      {detail && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setDetail(null)}>
          <div className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-4xl max-h-[88vh] overflow-hidden animate-scale-in" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20">
              <div className="flex items-center gap-2.5 font-bold text-sm text-foreground">
                <Database className="h-4 w-4 text-accent" /> Material {detail.material_number}
              </div>
              <button onClick={() => setDetail(null)} className="h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors">
                <X className="h-4 w-4" />
              </button>
            </div>
            <div className="overflow-y-auto max-h-[calc(88vh-64px)]">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 px-6 py-5">
                {detailFields.map(([label, value]: any) => (
                  <div key={label} className="min-w-0">
                    <div className="text-[10px] font-bold uppercase tracking-wider text-foreground/60">{label}</div>
                    <div className="text-xs text-foreground font-medium mt-0.5 break-words">{value ?? "—"}</div>
                  </div>
                ))}
              </div>

              <div className="px-6 pb-6">
                <div className="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-foreground/70 mb-2">
                  <Layers className="h-3.5 w-3.5 text-accent" /> Plant / Storage / Accounting / Sales Data
                </div>
                {(detail.plants ?? []).length === 0 ? (
                  <div className="text-xs text-foreground/70 bg-muted/20 border border-border/40 rounded-xl p-3">No plant-level data supplied.</div>
                ) : (
                  <div className="overflow-x-auto border border-border/40 rounded-xl">
                    <table className="w-full text-xs">
                      <thead>
                        <tr className="bg-muted/40 border-b border-border/40">
                          {plantFields.map(([, label]) => (
                            <th key={label} className="px-3 py-2 text-left font-semibold text-foreground/80 whitespace-nowrap">{label}</th>
                          ))}
                        </tr>
                      </thead>
                      <tbody>
                        {(detail.plants ?? []).map((p: any, i: number) => (
                          <tr key={i} className="border-b border-border/20 last:border-0">
                            {plantFields.map(([key, label]) => (
                              <td key={label} className="px-3 py-2 font-mono text-[11px] text-foreground whitespace-nowrap">{p?.[key] ?? "—"}</td>
                            ))}
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </AppShell>
  );
}
