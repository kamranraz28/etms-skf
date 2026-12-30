import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { DataTable, Column } from "@/components/ui/DataTable";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { Textarea } from "@/components/ui/textarea";
import { cn, currencySymbol } from "@/lib/utils";
import { PageSharedProps } from "@/lib/types";
import { usePermissions } from "@/lib/permissions";
import { Head, router, usePage } from "@inertiajs/react";
import { ArrowLeft, CheckCircle2, Download, Send, Upload, XCircle, Scale, FileText, FileImage, FileSpreadsheet, Paperclip, Eye, ExternalLink, X, Search, MessageSquare, History, Table2, ArrowUpRight, ArrowDownRight, Minus, UserCheck, Workflow, RefreshCw, Wand2, Save, Monitor, ShieldCheck, HelpCircle, TriangleAlert, Trash2 } from "lucide-react";
import { useMemo, useRef, useState } from "react";

const ATTACHMENT_EXT = /\.(pdf|jpe?g|png|webp|docx?|xlsx?)$/i;
const ATTACHMENT_MAX = 10 * 1024 * 1024;
const ATTACHMENT_TOTAL_MAX = 40 * 1024 * 1024;

const EVENT_META: Record<string, { label: string; icon: any; color: string }> = {
  generated: { label: "Comparative Statement Generated", icon: Wand2, color: "bg-accent/20 ring-accent/30 text-accent" },
  awards_saved: { label: "Awards Updated", icon: Scale, color: "bg-primary/15 ring-primary/30 text-primary" },
  submitted: { label: "Submitted for Approval", icon: Send, color: "bg-info/15 ring-info/30 text-info" },
  erp_sent: { label: "Pushed to ERP", icon: Upload, color: "bg-success/20 ring-success/30 text-success" },
  approved: { label: "Approval Step Approved", icon: CheckCircle2, color: "bg-success/20 ring-success/30 text-success" },
  rejected: { label: "Approval Step Rejected", icon: XCircle, color: "bg-destructive/20 ring-destructive/30 text-destructive" },
  re_tendered: { label: "Re-Tender Requested", icon: RefreshCw, color: "bg-info/20 ring-info/30 text-info" },
  remarks_updated: { label: "Remarks Updated", icon: MessageSquare, color: "bg-primary/15 ring-primary/30 text-primary" },
  attachment_added: { label: "Attachment Uploaded", icon: Paperclip, color: "bg-primary/15 ring-primary/30 text-primary" },
  attachment_removed: { label: "Attachment Removed", icon: Trash2, color: "bg-destructive/15 ring-destructive/30 text-destructive" },
};

export default function CSShow({
  cs, items, selections, approvals, erpLogs, prItems, workflowTypes, sapRfqs, attachments = [], negotiations = [],
}: any) {
  const { props } = usePage<PageSharedProps>();
  const permissions = usePermissions();
  const userRoles = props.auth.user?.roles ?? [];
  const canManage = permissions.includes("cs.manage");
  const canErp = permissions.includes("cs.erp");
  const [comment, setComment] = useState("");
  const [selectedWf, setSelectedWf] = useState("");
  const [savingAwards, setSavingAwards] = useState<Record<number, boolean>>({});
  const [attachmentsOpen, setAttachmentsOpen] = useState(false);
  const [attachmentTab, setAttachmentTab] = useState<"all" | "tender" | "vendor">("all");
  const [attachmentQuery, setAttachmentQuery] = useState("");
  const [attachmentPreview, setAttachmentPreview] = useState<any>(null);
  const [remarks, setRemarks] = useState(cs.remarks ?? "");
  const [savingRemarks, setSavingRemarks] = useState(false);
  const [previousOpen, setPreviousOpen] = useState(false);
  const [previousLoading, setPreviousLoading] = useState(false);
  const [previousData, setPreviousData] = useState<any>(null);
  const [previousQuery, setPreviousQuery] = useState("");
  const [bidSummaryOpen, setBidSummaryOpen] = useState(false);
  const [attachmentFiles, setAttachmentFiles] = useState<File[]>([]);
  const [uploadingAttachments, setUploadingAttachments] = useState(false);
  const attachmentInputRef = useRef<HTMLInputElement>(null);
  const sa = useSweetAlert();

  const saveRemarks = () => {
    if (remarks.length > 5000) {
      sa.alert("Too long", "Remarks cannot exceed 5,000 characters.", "error");
      return;
    }
    setSavingRemarks(true);
    router.post(`/app/cs/${cs.id}/remarks`, { remarks }, {
      preserveScroll: true,
      onSuccess: () => sa.alert("Saved", "CS remarks saved.", "success"),
      onError: (e: any) => sa.alert("Error", Object.values(e).join(", "), "error"),
      onFinish: () => setSavingRemarks(false),
    });
  };

  const openPreviousPrices = async () => {
    setPreviousOpen(true);
    setPreviousQuery("");
    if (previousData) return;
    setPreviousLoading(true);
    try {
      const res = await fetch(`/app/cs/${cs.id}/previous-prices`, {
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      if (!res.ok) throw new Error(String(res.status));
      setPreviousData(await res.json());
    } catch {
      sa.alert("Error", "Could not load previous purchase prices.", "error");
      setPreviousOpen(false);
    } finally {
      setPreviousLoading(false);
    }
  };

  const previousRows = useMemo(() => {
    const rows = previousData?.items ?? [];
    const q = previousQuery.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter((r: any) =>
      [r.name, r.material_code, r.previous?.po_number, r.previous?.vendor, r.current_lowest?.vendor, r.awarded?.vendor]
        .filter((v) => v !== null && v !== undefined)
        .some((v: any) => String(v).toLowerCase().includes(q))
    );
  }, [previousData, previousQuery]);

  const priceText = (p: any) => p ? `${currencySymbol(p.currency)}${Number(p.unit_price).toLocaleString()}` : "—";

  const bidSummary = useMemo(() => {
    const vendorMap = new Map<number, any>();
    (items ?? []).forEach((r: any) => {
      if (r.vendor && !vendorMap.has(r.vendor_id)) vendorMap.set(r.vendor_id, r.vendor);
    });
    (selections ?? []).forEach((s: any) => {
      if (s.vendor && !vendorMap.has(s.vendor_id)) vendorMap.set(s.vendor_id, s.vendor);
    });
    const vendors = Array.from(vendorMap.values());
    const byKey: Record<string, any> = {};
    (selections ?? []).forEach((s: any) => { byKey[`${s.item_index}-${s.vendor_id}`] = s; });

    const rows = (prItems ?? []).map((item: any, idx: number) => {
      const rowCurrency = item.currency || "BDT";
      const cells = vendors.map((v: any) => byKey[`${idx}-${v.id}`] ?? null);
      const priced = cells
        .map((cell: any, i: number) => cell ? {
          sel: cell,
          vendor: vendors[i],
          price: Number(cell.unit_price),
          currency: cell.bid?.currency ?? rowCurrency,
        } : null)
        .filter((x: any) => x && x.price > 0)
        .sort((a: any, b: any) => a.price - b.price);
      const lowest = priced[0] ?? null;
      const appx = item.approximate_price !== null && item.approximate_price !== undefined
        ? Number(item.approximate_price) : null;
      const sameCurrency = !lowest || lowest.currency === rowCurrency;
      const excess = lowest && appx !== null && sameCurrency && lowest.price > appx
        ? lowest.price - appx : null;

      const awarded = (selections ?? [])
        .filter((s: any) => Number(s.item_index) === idx && s.selected)
        .sort((a: any, b: any) => Number(a.unit_price) - Number(b.unit_price))[0];
      const targetVendorId = awarded?.vendor_id ?? lowest?.vendor?.id;

      let settled: any = null;
      if (targetVendorId !== undefined && targetVendorId !== null) {
        const candidates = (negotiations ?? []).filter((n: any) =>
          Number(n.item_index) === idx
          && Number(n.vendor_id) === Number(targetVendorId)
          && (n.status === "accepted" || n.status === "counter")
        );
        const neg = candidates[candidates.length - 1];
        if (neg) {
          settled = {
            price: neg.status === "accepted" ? Number(neg.offered_price) : Number(neg.counter_price),
            status: neg.status,
            currency: awarded?.bid?.currency ?? lowest?.currency ?? rowCurrency,
          };
        }
      }

      return { idx, item, rowCurrency, cells, lowest, appx, excess, settled };
    });

    return { vendors, rows };
  }, [items, selections, prItems, negotiations]);

  const fmtMoney = (amount: number | null | undefined, currency: string) =>
    amount === null || amount === undefined
      ? "—"
      : `${currencySymbol(currency)}${Number(amount).toLocaleString()}`;

  const openAttachments = () => {
    setAttachmentTab("all");
    setAttachmentQuery("");
    setAttachmentPreview(null);
    setAttachmentFiles([]);
    setAttachmentsOpen(true);
  };

  const addAttachmentFiles = (list: FileList | null) => {
    if (!list) return;
    const incoming = Array.from(list);
    const invalid = incoming.find((f) => !ATTACHMENT_EXT.test(f.name) || f.size > ATTACHMENT_MAX);
    if (invalid) {
      sa.alert("Invalid file", `"${invalid.name}" must be a PDF, image, Word or Excel file of 10 MB or less.`, "error");
      return;
    }
    const merged = [...attachmentFiles];
    incoming.forEach((f) => {
      if (!merged.some((m) => m.name === f.name && m.size === f.size)) merged.push(f);
    });
    if (merged.length > 10) {
      sa.alert("Too many files", "You can upload at most 10 files at once.", "warning");
      return;
    }
    if (merged.reduce((sum, f) => sum + f.size, 0) > ATTACHMENT_TOTAL_MAX) {
      sa.alert("Files too large", "The total size of all attachments must be 40 MB or less.", "error");
      return;
    }
    setAttachmentFiles(merged);
  };

  const uploadAttachments = () => {
    if (attachmentFiles.length === 0) {
      sa.alert("No files", "Choose at least one file to upload.", "warning");
      return;
    }
    const invalid = attachmentFiles.find((f) => !ATTACHMENT_EXT.test(f.name) || f.size > ATTACHMENT_MAX);
    if (invalid) {
      sa.alert("Invalid file", `"${invalid.name}" must be a PDF, image, Word or Excel file of 10 MB or less.`, "error");
      return;
    }
    if (attachmentFiles.reduce((sum, f) => sum + f.size, 0) > ATTACHMENT_TOTAL_MAX) {
      sa.alert("Files too large", "The total size of all attachments must be 40 MB or less.", "error");
      return;
    }
    const fd = new FormData();
    attachmentFiles.forEach((f) => fd.append("files[]", f));
    setUploadingAttachments(true);
    router.post(`/app/cs/${cs.id}/attachments`, fd, {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        setAttachmentFiles([]);
        setAttachmentTab("tender");
        sa.alert("Uploaded", "Attachment(s) added to the comparison statement.", "success");
      },
      onError: (e) => sa.alert("Upload failed", Object.values(e).join(", "), "error"),
      onFinish: () => setUploadingAttachments(false),
    });
  };

  const removeAttachment = (a: any) => {
    sa.confirmAction("Remove attachment?", `"${a.name}" will be permanently deleted.`, "Remove").then((ok) => {
      if (!ok) return;
      router.delete(`/app/cs/${cs.id}/attachments/tender/${a.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          if (attachmentPreview?.id === a.id && attachmentPreview?.source === "tender") setAttachmentPreview(null);
          sa.alert("Removed", "Attachment deleted.", "success");
        },
        onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
      });
    });
  };

  const attachmentCounts = useMemo(() => ({
    all: attachments.length,
    tender: attachments.filter((a: any) => a.source === "tender").length,
    bid: attachments.filter((a: any) => a.source === "bid").length,
  }), [attachments]);

  const filteredAttachments = useMemo(() => {
    const q = attachmentQuery.trim().toLowerCase();
    return attachments.filter((a: any) => {
      if (attachmentTab === "tender" && a.source !== "tender") return false;
      if (attachmentTab === "vendor" && a.source !== "bid") return false;
      if (!q) return true;
      return [a.name, a.vendor, a.uploaded_by, a.vendor_erp]
        .filter((v) => v !== null && v !== undefined)
        .some((v: any) => String(v).toLowerCase().includes(q));
    });
  }, [attachments, attachmentTab, attachmentQuery]);

  const fileSizeLabel = (bytes: number | null | undefined) => {
    if (!bytes) return "—";
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  };

  const attachmentIcon = (mime: string | null | undefined) => {
    if ((mime ?? "").startsWith("image/")) return FileImage;
    if ((mime ?? "").includes("spreadsheet") || (mime ?? "").includes("excel")) return FileSpreadsheet;
    return FileText;
  };

  const isPdfFile = (a: any) => (a?.mime_type ?? "").includes("pdf") || /\.pdf$/i.test(a?.name ?? "");
  const isImageFile = (a: any) => (a?.mime_type ?? "").startsWith("image/");

  const matrix = useMemo(() => {
    const m: Record<number, any[]> = {};
    selections.forEach((s: any) => { (m[s.item_index] ??= []).push(s); });
    return m;
  }, [selections]);

  const vendorsInCs: any[] = useMemo(() => {
    const seen = new Map<string, any>();
    selections.forEach((s: any) => { if (!seen.has(s.vendor_id)) seen.set(s.vendor_id, s.vendor); });
    return Array.from(seen.values());
  }, [selections]);

  // Vendor-wise lead time (days) from submitted bids.
  const leadTimeByVendor = useMemo(() => {
    const m: Record<number, number> = {};
    const capture = (vendorId: any, lead: any) => {
      if (vendorId == null || lead == null) return;
      const n = Number(lead);
      if (!Number.isNaN(n) && m[vendorId] === undefined) m[vendorId] = n;
    };
    (selections ?? []).forEach((s: any) => capture(s.vendor_id, s.bid?.lead_time));
    (items ?? []).forEach((it: any) => capture(it.vendor_id, it.bid?.lead_time));
    return m;
  }, [selections, items]);

  const [draftQtys, setDraftQtys] = useState<Record<string, number>>(() => {
    const init: Record<string, number> = {};
    selections.forEach((s: any) => { init[`${s.item_index}-${s.vendor_id}`] = Number(s.qty ?? 0); });
    return init;
  });

  const currentStep = cs.current_step;
  const canActOnCurrentStep = currentStep && (userRoles.includes(currentStep.role_name));

  const updateQty = (itemIdx: number, vendorId: string, val: string) => {
    const key = `${itemIdx}-${vendorId}`;
    setDraftQtys(prev => ({ ...prev, [key]: Math.max(0, Number(val) || 0) }));
  };

  const autoFill = (itemIdx: number) => {
    const row = matrix[itemIdx] ?? [];
    if (row.length === 0) return;
    const prItem = prItems[itemIdx];
    if (!prItem) return;
    const requested = Number(prItem.qty);
    const lowest = row.reduce((a: any, b: any) => Number(a.unit_price) < Number(b.unit_price) ? a : b);
    const newQtys: Record<string, number> = {};
    row.forEach((s: any) => { newQtys[`${itemIdx}-${s.vendor_id}`] = 0; });
    newQtys[`${itemIdx}-${lowest.vendor_id}`] = requested;
    setDraftQtys(prev => ({ ...prev, ...newQtys }));
  };

  const saveAwards = (itemIdx: number) => {
    const row = matrix[itemIdx] ?? [];
    const prItem = prItems[itemIdx];
    if (!prItem) return;
    const awards = row.map((s: any) => ({
      vendor_id: s.vendor_id,
      qty: draftQtys[`${itemIdx}-${s.vendor_id}`] ?? 0,
    }));
    const total = awards.reduce((sum: number, a: any) => sum + a.qty, 0);
    if (total > Number(prItem.qty)) {
      sa.alert("Qty exceeded", `Total awarded (${total}) exceeds requested (${prItem.qty}).`, "error");
      return;
    }
    setSavingAwards(prev => ({ ...prev, [itemIdx]: true }));
    router.post(`/app/cs/${cs.id}/award`, { item_index: itemIdx, awards }, {
      preserveScroll: true,
      onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
      onFinish: () => setSavingAwards(prev => ({ ...prev, [itemIdx]: false })),
    });
  };

  const submitForApproval = () => {
    if (!selectedWf) { sa.alert("Select workflow", "Please select a workflow type before submitting.", "warning"); return; }
    sa.confirmAction("Submit for approval?", "Send this CS for review?", "Submit").then((ok) => {
      if (ok) router.post(`/app/cs/${cs.id}/submit`, { workflow_type_id: selectedWf }, {
        onSuccess: () => sa.alert("CS submitted", "The CS has been sent for review.", "success"),
        onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
      });
    });
  };

  const decide = (decision: "approved" | "declined" | "re_tendered") => {
    const labels: Record<string, string> = { approved: "Approve", declined: "Decline", re_tendered: "Re-tender" };
    const titles: Record<string, string> = { approved: "Approve CS?", declined: "Decline CS?", re_tendered: "Re-tender CS?" };
    const descs: Record<string, string> = {
      approved: "This will advance the CS to the next approval step.",
      declined: "This will return the CS to draft for revision.",
      re_tendered: "A new tender will be created from the same PR with a 7-day deadline. Old logs are kept.",
    };
    sa.confirmAction(titles[decision], descs[decision], labels[decision]).then((ok) => {
      if (ok) router.post(`/app/cs/${cs.id}/decide`, { decision, comment }, {
        onSuccess: () => { setComment(""); sa.alert("Done", "CS " + (decision === "re_tendered" ? "re-tendered" : labels[decision].toLowerCase() + "d"), "success"); },
        onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
      });
    });
  };

  const lowestBidDetails = items[0];
  const workflowSteps = cs.workflow_type?.steps ?? [];

  const approvalMap = useMemo(() => {
    const m: Record<number, any> = {};
    approvals.forEach((a: any) => { if (a.workflow_step_id) m[a.workflow_step_id] = a; });
    return m;
  }, [approvals]);

  const rfqByVendor = useMemo(() => {
    const m: Record<number, any> = {};
    (sapRfqs ?? []).forEach((r: any) => { m[r.vendor_id] = r; });
    return m;
  }, [sapRfqs]);

  const rfqVendors = useMemo(() => {
    const map = new Map<number, any>();
    (selections ?? []).forEach((s: any) => {
      if (!s.selected || Number(s.qty) <= 0) return;
      const row = map.get(s.vendor_id) ?? {
        id: s.vendor_id,
        name: s.vendor?.name ?? `Vendor ${s.vendor_id}`,
        erp_code: s.vendor?.erp_code ?? null,
        items: 0,
      };
      row.items += 1;
      map.set(s.vendor_id, row);
    });
    return Array.from(map.values());
  }, [selections]);

  const rfqAction = (vendor: any, action: "send" | "maintain") => {
    const url = action === "send"
      ? `/app/cs/${cs.id}/rfq/${vendor.id}`
      : `/app/cs/${cs.id}/rfq/${vendor.id}/maintain`;
    const title = action === "send" ? "Send RFQ to SAP?" : "Maintain RFQ in SAP?";
    const description = action === "send"
      ? `Send the awarded items for "${vendor.name}" to SAP?`
      : `Push the latest awarded data for "${vendor.name}" to SAP?`;
    sa.confirmAction(title, description, action === "send" ? "Send" : "Maintain").then((ok) => {
      if (!ok) return;
      router.post(url, {}, {
        preserveScroll: true,
        onSuccess: (page: any) => {
          const flash = page.props?.flash ?? {};
          if (flash.success) sa.alert("SAP", flash.success, "success");
          else if (flash.error) sa.alert("SAP error", flash.error, "error");
        },
        onError: (e: any) => sa.alert("Error", Object.values(e).join(", "), "error"),
      });
    });
  };
  const sendRfq = (v: any) => rfqAction(v, "send");
  const maintainRfq = (v: any) => rfqAction(v, "maintain");

  // Unified chronological CS audit trail: generation/modifications + approvals + re-tender.
  const timeline = useMemo(() => {
    const rows: any[] = [];
    const logs = cs.audit_logs ?? [];
    if (!logs.some((l: any) => l.event === "generated")) {
      rows.push({
        id: "gen", event: "generated", at: cs.created_at, actor: cs.creator,
        description: cs.tender?.tender_number ? `Generated from tender ${cs.tender.tender_number}` : null,
        device_name: null, device_ip: null,
      });
    }
    logs.forEach((l: any) => rows.push({
      id: `a${l.id}`, event: l.event, at: l.created_at, actor: l.actor,
      description: l.description, device_name: l.device_name, device_ip: l.device_ip,
    }));
    (approvals || []).forEach((a: any) => rows.push({
      id: `p${a.id}`,
      event: a.decision === "approved" ? "approved" : a.decision === "re_tendered" ? "re_tendered" : "rejected",
      at: a.acted_at, actor: a.actor, step: a.step,
      description: a.comment, device_name: a.device_name, device_ip: a.device_ip,
    }));
    (cs.tender_logs || []).forEach((l: any) => rows.push({
      id: `t${l.id}`, event: "re_tendered", at: l.created_at, actor: l.actor,
      description: l.reason, new_tender_id: l.new_tender_id, device_name: null, device_ip: null,
    }));
    return rows.sort((x, y) => new Date(x.at).getTime() - new Date(y.at).getTime());
  }, [cs, approvals]);

  const totalItems = prItems.length;
  const totalVendors = vendorsInCs.length;
  const lowestBid = Number(lowestBidDetails?.total_price ?? 0);
  // Per-item budget check: an item is over budget when its lowest quoted
  // unit price exceeds the PR item's approximate price (same currency).
  const overBudgetIdx: Record<number, boolean> = {};
  prItems.forEach((pr: any, idx: number) => {
    const est = Number(pr.approximate_price ?? 0);
    if (!(est > 0)) return;
    const row = matrix[idx] ?? [];
    if (row.length === 0) return;
    const lowestUnit = Math.min(...row.map((r: any) => Number(r.unit_price)));
    if (lowestUnit > est) overBudgetIdx[idx] = true;
  });
  const overBudgetCount = Object.keys(overBudgetIdx).length;
  const csCurrency = useMemo(() => {
    const counts: Record<string, number> = {};
    items.forEach((it: any) => { const c = it.bid?.currency || "BDT"; counts[c] = (counts[c] ?? 0) + 1; });
    return Object.entries(counts).sort((a, b) => b[1] - a[1])[0]?.[0] ?? "BDT";
  }, [items]);
  const csSym = currencySymbol(csCurrency);
  const budgetCurrencies = [...new Set(prItems.filter((p: any) => p.approximate_price != null).map((p: any) => p.currency || "BDT"))];
  const budgetHint = budgetCurrencies.length === 0 ? null
    : `Est. ${budgetCurrencies.map((c) => `${currencySymbol(c)}${prItems.filter((p: any) => (p.currency || "BDT") === c).reduce((s: number, p: any) => s + Number(p.approximate_price), 0).toLocaleString()}`).join(" + ")}`;
  const fullyAwardedItems = prItems.filter((pr: any, idx: number) => {
    const row = matrix[idx] ?? [];
    const total = row.reduce((s: number, r: any) => s + Number(draftQtys[`${idx}-${r.vendor_id}`] ?? r.qty ?? 0), 0);
    return total === Number(pr.qty);
  }).length;

  return (
    <AppShell>
      <Head title={`Comparative Statement · CS-${cs.id}`} />
      
      <div className="flex items-center gap-2 mb-4">
        <Button variant="ghost" size="sm" onClick={() => history.back()} className="hover:bg-muted/80 gap-1 text-foreground hover:text-foreground">
          <ArrowLeft className="h-4 w-4" /> Back
        </Button>
        <span className="text-foreground/60">|</span>
        <span className="font-mono text-xs bg-muted/60 text-foreground px-2 py-0.5 rounded-md font-semibold">CS-{cs.id}</span>
        <span className="text-xs text-foreground font-mono">{cs.tender?.tender_number}</span>
      </div>

      <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-4 mb-6">
        <div>
          <h1 className="text-2xl font-bold text-foreground tracking-tight font-display">{cs.tender?.title}</h1>
          <p className="text-sm text-foreground mt-1.5 flex items-center gap-1.5 font-medium">
            <Workflow className="h-4 w-4 text-accent" /> Comparative Statement Workflow · {cs.workflow_type?.name ?? "No Approval Workflow"}
          </p>
          <p className="text-xs text-foreground/70 mt-1.5 font-medium">
            Generated by <span className="font-semibold text-foreground">{cs.creator?.full_name ?? "—"}</span>
            {cs.created_at && <> · {new Date(cs.created_at).toLocaleString()}</>}
          </p>
          <p className="mt-2 inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider px-3 py-1.5 rounded-xl border bg-accent/10 border-accent/25 text-accent">
            {cs.tender?.vat_inclusive
              ? "All prices are VAT inclusive"
              : `All prices are VAT exclusive${Number(cs.tender?.vat_percent ?? 0) > 0 ? ` (+${Number(cs.tender?.vat_percent)}% VAT` : ""}${Number(cs.tender?.tax_percent ?? 0) > 0 ? ` (+${Number(cs.tender?.tax_percent)}% TAX)` : ""}`}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2 self-start sm:self-auto shrink-0">
          <Button variant="outline" size="sm" onClick={() => setBidSummaryOpen(true)} className="gap-1.5 h-9">
            <Table2 className="h-4 w-4" /> Bid Summary
          </Button>
          <Button variant="outline" size="sm" onClick={openPreviousPrices} className="gap-1.5 h-9">
            <History className="h-4 w-4" /> Previous Prices
          </Button>
          <Button variant="outline" size="sm" onClick={openAttachments} className="gap-1.5 h-9">
            <Paperclip className="h-4 w-4" /> Attachments
            <span className="text-[10px] font-bold bg-primary/10 text-primary px-1.5 py-0.5 rounded-full leading-none">{attachments.length}</span>
          </Button>
          <StatusBadge status={cs.status} />
        </div>
      </div>

      {/* Summary counters */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        {[
          { label: "Items", value: totalItems, icon: FileText, color: "text-primary bg-primary/10" },
          { label: "Vendors Evaluated", value: totalVendors, icon: Scale, color: "text-accent bg-accent/15" },
          { label: "Lowest Bid Value", value: `${csSym}${lowestBid.toLocaleString()}`, icon: FileText, color: "text-success bg-success/10", badge: overBudgetCount > 0 ? "High price" : null, hint: overBudgetCount > 0 ? `${overBudgetCount} item(s) over budget` : budgetHint },
          { label: "Items Awarded", value: `${fullyAwardedItems}/${totalItems} items`, icon: CheckCircle2, color: fullyAwardedItems === totalItems ? "text-success bg-success/10" : "text-warning bg-warning/10" },
        ].map((stat, i) => (
          <div key={i} className="bg-card border border-border/60 rounded-2xl p-4 flex items-center gap-3.5 shadow-sm">
            <div className={`h-11 w-11 rounded-xl flex items-center justify-center shrink-0 ${stat.color}`}>
              <stat.icon className="h-5 w-5" />
            </div>
            <div className="min-w-0">
              <div className="text-lg font-bold text-foreground leading-tight truncate">{stat.value}</div>
              <div className="text-[10px] uppercase font-bold tracking-wider text-foreground/70 mt-0.5">{stat.label}</div>
              {(stat as any).badge && (
                <div className="mt-1.5 inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider text-destructive bg-destructive/10 px-2 py-0.5 rounded-full border border-destructive/20">
                  <TriangleAlert className="h-3 w-3" /> {(stat as any).badge}
                </div>
              )}
              {(stat as any).hint && (
                <div className="text-[10px] font-mono text-foreground/70 mt-1">{(stat as any).hint}</div>
              )}
            </div>
          </div>
        ))}
      </div>

      <div className="grid lg:grid-cols-3 gap-6">
        {/* Main Section */}
        <div className="lg:col-span-2 space-y-6 min-w-0">
          
          {/* Award matrix table */}
          <div className="panel overflow-hidden">
            <div className="panel-header">
              <div className="panel-title">
                <div className="h-7 w-7 rounded-lg bg-accent/15 flex items-center justify-center text-accent">
                  <Scale className="h-3.5 w-3.5" />
                </div>
                Award Selection Matrix
              </div>
              {cs.status === "draft" && (
                <span className="text-[10px] font-bold uppercase tracking-wider text-accent bg-accent/10 px-2 py-0.5 rounded-full border border-accent/15">Draft Selection Mode</span>
              )}
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gradient-to-r from-muted/40 to-muted/20 border-b border-border/40">
                    <th className="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Item</th>
                    <th className="px-3 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80 w-20">Req Qty</th>
                    <th className="px-3 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80 w-28">Allocated</th>
                    {vendorsInCs.map((v) => (
                      <th key={v.id} className="px-4 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-foreground/80 border-l border-border/30" colSpan={2}>
                        <div>{v.name}</div>
                        <div className="text-[9px] font-medium normal-case tracking-normal text-foreground/60 mt-0.5">
                          Lead time: {leadTimeByVendor[v.id] != null ? `${leadTimeByVendor[v.id]} day(s)` : "—"}
                        </div>
                      </th>
                    ))}
                    {cs.status === "draft" && canManage && <th className="px-3 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-foreground/80 w-24">Actions</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border/25">
                  {prItems.map((pr: any, idx: number) => {
                    const row = matrix[idx] ?? [];
                    const requestedQty = Number(pr.qty);
                    const totalAwarded = row.reduce((sum: number, s: any) => sum + Number(draftQtys[`${idx}-${s.vendor_id}`] ?? s.qty ?? 0), 0);
                    const isComplete = totalAwarded === requestedQty;
                    const isOver = totalAwarded > requestedQty;
                    const pct = Math.min(100, Math.round((totalAwarded / requestedQty) * 100));
                    const lowestUnit = Math.min(...row.map((r: any) => Number(r.unit_price)));
                    return (
                      <tr key={idx} className={cn("transition-colors hover:bg-muted/10", isComplete && "bg-success/[0.015]")}>
                        <td className="px-5 py-4">
                          <div className="font-bold text-foreground text-sm">{pr.name}</div>
                          <div className="text-[10px] text-foreground/70 mt-0.5">Item Index #{idx + 1}</div>
                        </td>
                        <td className="px-3 py-4 align-middle">
                          <div className="font-bold text-foreground text-sm">{pr.qty}</div>
                          <div className="text-[10px] uppercase font-bold text-foreground/70">{pr.unit}</div>
                        </td>
                        <td className="px-3 py-4 align-middle">
                          <div className="flex items-center gap-1.5 mb-1.5">
                            <span className={cn("text-xs font-bold font-mono px-1.5 py-0.5 rounded-md", isOver ? "bg-destructive/10 text-destructive" : isComplete ? "bg-success/15 text-success" : "bg-warning/15 text-warning")}>
                              {totalAwarded}/{requestedQty}
                            </span>
                            {isComplete && <CheckCircle2 className="h-3.5 w-3.5 text-success shrink-0" />}
                          </div>
                          <div className="w-full h-1.5 bg-muted/60 rounded-full overflow-hidden">
                            <div className={cn("h-full rounded-full transition-all duration-300", isOver ? "bg-destructive" : isComplete ? "bg-success" : "bg-warning")}
                              style={{ width: `${pct}%` }} />
                          </div>
                        </td>
                        {vendorsInCs.map((v) => {
                          const s = row.find((r: any) => r.vendor_id === v.id);
                          if (!s) return <td key={v.id} className="px-4 py-4 text-center text-xs text-foreground/60 border-l border-border/30" colSpan={2}>—</td>;
                          const unitPrice = Number(s.unit_price);
                          const qty = draftQtys[`${idx}-${s.vendor_id}`] ?? 0;
                          const lineTotal = unitPrice * qty;
                          const isLow = unitPrice === lowestUnit;
                          return (
                            <td key={v.id} colSpan={2} className="px-4 py-4 border-l border-border/30">
                              <div className={cn("text-center rounded-xl p-2 transition-all duration-150", isLow ? "bg-success/[0.04] border border-success/20 shadow-xs" : "border border-transparent", qty > 0 && "bg-accent/[0.025] border-accent/15")}>
                                <div className={cn("font-mono text-xs font-bold", isLow ? "text-success" : "text-foreground")}>
                                  {csSym}{unitPrice.toLocaleString()}
                                </div>
                                {isLow && overBudgetIdx[idx] && (
                                  <div className="mt-1 inline-flex items-center gap-0.5 text-[9px] font-bold uppercase tracking-wider text-destructive bg-destructive/10 px-1.5 py-0.5 rounded-full border border-destructive/20">
                                    High
                                  </div>
                                )}
                                <div className="text-[9px] uppercase font-semibold text-foreground/70 mt-0.5">/ {pr.unit}</div>
                                {cs.status === "draft" && canManage ? (
                                  <div className="mt-2.5 space-y-1.5">
                                    <input type="number" min={0} max={requestedQty} value={qty}
                                      onChange={(e) => updateQty(idx, s.vendor_id, e.target.value)}
                                      className="w-full max-w-[72px] h-8 rounded-lg border border-border/80 bg-background/85 px-2 text-xs text-center font-mono focus:outline-none focus:ring-2 focus:ring-accent/15 transition-all" />
                                    {qty > 0 && <div className="text-[9px] font-mono font-bold text-foreground">{csSym}{lineTotal.toLocaleString()}</div>}
                                  </div>
                                ) : qty > 0 ? (
                                  <div className="mt-1.5 pt-1.5 border-t border-border/20">
                                    <div className="font-mono text-xs font-bold text-success">Qty: {qty}</div>
                                    <div className="font-mono text-[10px] text-success/80 mt-0.5">{csSym}{lineTotal.toLocaleString()}</div>
                                  </div>
                                ) : null}
                              </div>
                            </td>
                          );
                        })}
                        {cs.status === "draft" && canManage && (
                          <td className="px-3 py-4 align-middle">
                            <div className="flex flex-col items-center gap-1.5">
                              <button onClick={() => autoFill(idx)} title="Auto fill to lowest bidder"
                                className="h-8 w-8 rounded-lg border border-border/80 flex items-center justify-center text-foreground/70 hover:text-accent hover:border-accent/40 bg-card hover:bg-muted/30 transition-all">
                                <Wand2 className="h-4 w-4" />
                              </button>
                              <button onClick={() => saveAwards(idx)} disabled={savingAwards[idx]}
                                className={cn(
                                  "h-8 px-2.5 rounded-lg text-[10px] font-bold uppercase tracking-wider flex items-center gap-1 transition-all",
                                  isComplete
                                    ? "bg-success/10 text-success border border-success/30 hover:bg-success/20"
                                    : totalAwarded > 0 ? "bg-accent/10 text-accent border border-accent/30 hover:bg-accent/20"
                                    : "bg-muted/50 text-foreground border border-border/30",
                                  savingAwards[idx] && "opacity-50"
                                )}>
                                <Save className="h-3.5 w-3.5" /> Save
                              </button>
                            </div>
                          </td>
                        )}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>

          {/* CS Remarks */}
          <div className="panel">
            <div className="panel-header">
              <div className="panel-title">
                <div className="h-7 w-7 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                  <MessageSquare className="h-3.5 w-3.5" />
                </div>
                CS Remarks
              </div>
              {cs.status === "draft" && canManage ? (
                <span className="text-[10px] font-bold uppercase tracking-wider text-accent bg-accent/10 px-2 py-0.5 rounded-full border border-accent/15">Editable</span>
              ) : cs.remarks ? (
                <span className="text-[10px] font-semibold uppercase tracking-wider text-foreground/60">Read-only</span>
              ) : null}
            </div>
            <div className="p-5 space-y-3">
              {cs.status === "draft" && canManage ? (
                <>
                  <Textarea
                    rows={4}
                    maxLength={5000}
                    value={remarks}
                    onChange={(e) => setRemarks(e.target.value)}
                    placeholder="Add pricing observations, vendor clarifications, award justification, or any note for the approvers..."
                  />
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="text-[10px] text-foreground/60">{remarks.length} / 5,000 characters</div>
                    <Button size="sm" onClick={saveRemarks} disabled={savingRemarks} className="gap-1.5">
                      <Save className="h-3.5 w-3.5" /> {savingRemarks ? "Saving…" : "Save remarks"}
                    </Button>
                  </div>
                </>
              ) : cs.remarks ? (
                <div className="text-sm text-foreground whitespace-pre-line leading-relaxed bg-muted/20 border border-border/40 rounded-xl p-4">
                  {cs.remarks}
                </div>
              ) : (
                <div className="text-center py-4 text-xs text-foreground/60">No remarks added.</div>
              )}
            </div>
          </div>

          {/* Bid Summary Table */}
          <div className="panel overflow-hidden">
            <div className="panel-header">
              <div className="panel-title">
                <div className="h-7 w-7 rounded-lg bg-accent/15 flex items-center justify-center text-accent">
                  <Scale className="h-3.5 w-3.5" />
                </div>
                Total Bid Rankings
              </div>
            </div>
            <DataTable
              columns={[
                { key: "rank", label: "Rank", sortable: true, render: (r: any) => (
                  <span className="font-mono text-xs font-bold whitespace-nowrap flex items-center gap-1.5">
                    #{r.rank}
                    {r.rank === 1 && <span className="text-[9px] uppercase tracking-wider text-success font-bold bg-success/10 px-2 py-0.5 rounded-full border border-success/15">lowest bid</span>}
                  </span>
                )},
                { key: "vendor_name", label: "Vendor", sortable: false, render: (r: any) => <span className="font-semibold text-foreground whitespace-nowrap">{r.vendor?.name}</span> },
                { key: "erp_code", label: "ERP Code", sortable: false, render: (r: any) => <span className="font-mono text-xs whitespace-nowrap bg-muted/60 px-2 py-0.5 rounded-md">{r.vendor?.erp_code ?? <span className="text-warning/60 font-semibold">—</span>}</span> },
                { key: "lead_time", label: "Lead Time", sortable: false, render: (r: any) => (
                  <span className="text-xs font-semibold text-foreground whitespace-nowrap">
                    {r.bid?.lead_time != null ? `${r.bid.lead_time} day(s)` : "—"}
                  </span>
                ) },
                { key: "total_price", label: "Total bid value", sortable: true, className: "text-right", render: (r) => (
                  <span>
                    <span className="font-mono font-bold whitespace-nowrap text-foreground">{currencySymbol(r.bid?.currency)}{Number(r.total_price).toLocaleString()}</span>
                    <span className="ml-1.5 text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-muted/60 text-foreground">{r.bid?.price_includes_tax ? "incl" : "excl"}</span>
                  </span>
                ) },
                { key: "selected", label: "Award status", sortable: false, className: "text-center", render: (r) => r.selected ? <StatusBadge status="selected" className="text-[10px]" /> : (r.rank === 1 ? <StatusBadge status="lowest" className="text-[10px]" /> : <span className="text-xs text-foreground/60 font-semibold">—</span>) },
              ]}
              data={items}
              rowClassName={(r: any) => lowestBidDetails?.id === r.id ? "bg-success/[0.015]" : ""}
              searchable={false} exportable={false} hidePageSize pageSize={50} compact
              emptyMessage="No bids available."
            />
          </div>

          {/* Timeline workflow details */}
          <div className="panel">
            <div className="panel-header">
              <div className="panel-title">
                <div className="h-7 w-7 rounded-lg bg-accent/15 flex items-center justify-center text-accent">
                  <UserCheck className="h-3.5 w-3.5" />
                </div>
                Approval Workflow Trace
              </div>
            </div>
            <div className="p-6">
              {workflowSteps.length === 0 && approvals.length === 0 ? (
                <div className="text-center py-6 text-xs text-foreground">No approval steps defined for comparative statement.</div>
              ) : (
                <div className="relative">
                  <div className="absolute left-[9px] top-2.5 bottom-2.5 w-0.5 bg-border/60" />
                  {workflowSteps.length > 0 ? (
                    <ol className="space-y-0 relative">
                      <li className="relative flex gap-4 pb-5">
                        <div className={`relative z-10 mt-0.5 h-5 w-5 rounded-full flex items-center justify-center shrink-0 ring-2 ring-card ${cs.status === "draft" && !cs.workflow_type ? "bg-accent/20 ring-accent/30 text-accent" : "bg-success/20 ring-success/30 text-success"}`}>
                          {cs.status !== "draft" || cs.workflow_type ? <CheckCircle2 className="h-3.5 w-3.5" /> : <span className="h-1.5 w-1.5 rounded-full bg-accent animate-pulse" />}
                        </div>
                        <div className="flex-1 min-w-0 pt-0.5">
                          <div className="text-xs font-bold text-foreground">Procurement Award Allocation</div>
                          <div className="text-[10px] text-foreground mt-0.5">Quantities distributed to selected bidders</div>
                        </div>
                        <span className="text-[10px] text-foreground/70 whitespace-nowrap pt-0.5 font-medium">{cs.submitted_at ? new Date(cs.submitted_at).toLocaleDateString() : "Draft"}</span>
                      </li>
                      {workflowSteps.map((step: any, i: number) => {
                        const approval = approvalMap[step.id];
                        const isCurrent = cs.current_step_id === step.id && cs.status === "pending_approval";
                        const done = approval?.decision === "approved";
                        const rejected = approval?.decision === "rejected" || approval?.decision === "declined";
                        const reTendered = approval?.decision === "re_tendered";
                        const isLast = i === workflowSteps.length - 1;
                        return (
                          <li key={step.id} className={cn("relative flex gap-4", !isLast && "pb-5")}>
                            <div className={`relative z-10 mt-0.5 h-5 w-5 rounded-full flex items-center justify-center shrink-0 ring-2 ring-card ${
                              done 
                                ? "bg-success/20 ring-success/30 text-success" 
                                : isCurrent 
                                  ? "bg-accent/20 ring-accent/30 text-accent" 
                                  : rejected || reTendered 
                                    ? "bg-destructive/20 ring-destructive/30 text-destructive" 
                                    : "bg-muted text-foreground ring-border/40"
                            }`}>
                              {done ? <CheckCircle2 className="h-3.5 w-3.5" /> : isCurrent ? <span className="h-1.5 w-1.5 rounded-full bg-accent animate-pulse" /> : rejected ? <XCircle className="h-3.5 w-3.5" /> : reTendered ? <RefreshCw className="h-3 w-3 animate-spin-slow" /> : <span className="h-1.5 w-1.5 rounded-full bg-muted-foreground/30" />}
                            </div>
                            <div className="flex-1 min-w-0 pt-0.5">
                              <div className={cn("text-xs font-bold", done ? "text-success" : isCurrent ? "text-accent" : rejected ? "text-destructive" : reTendered ? "text-info" : "text-foreground/80")}>
                                {step.label}
                              </div>
                              <div className="text-[10px] text-foreground/70 font-medium">Approval Role: {step.role_name}</div>
                              {approval && (
                                <div className="mt-2 bg-muted/20 rounded-xl px-3 py-2 border border-border/40 space-y-1.5">
                                  <div className="flex items-center gap-1.5 text-xs">
                                    <span className="font-semibold text-foreground">{approval.actor?.full_name}</span>
                                    {approval.comment && <span className="text-foreground font-medium italic">— "{approval.comment}"</span>}
                                  </div>
                                  {(approval.device_name || approval.device_ip) && (
                                    <div className="flex items-center gap-1.5 text-[9px] text-foreground/80 font-mono">
                                      <Monitor className="h-3.5 w-3.5" />
                                      <span>{approval.device_name ?? "Client Device"}</span>
                                      {approval.device_ip && <span className="text-foreground/70">· {approval.device_ip}</span>}
                                    </div>
                                  )}
                                </div>
                              )}
                            </div>
                            <span className="text-[10px] text-foreground/70 whitespace-nowrap pt-0.5 font-medium">{approval?.acted_at ? new Date(approval.acted_at).toLocaleDateString() : isCurrent ? "Awaiting" : "Pending"}</span>
                          </li>
                        );
                      })}
                    </ol>
                  ) : (
                    <div className="space-y-4">
                      {approvals.map((a: any) => (
                        <div key={a.id} className="flex items-start gap-3">
                          <div className="h-5 w-5 rounded-full flex items-center justify-center shrink-0 mt-0.5 ring-2 ring-card bg-success/20 ring-success/30 text-success">
                            {a.decision === "approved" ? <CheckCircle2 className="h-3.5 w-3.5" /> : <XCircle className="h-3.5 w-3.5 text-destructive" />}
                          </div>
                          <div className="flex-1">
                            <div className="text-xs font-bold text-foreground capitalize">{a.step}</div>
                            <div className="flex items-center gap-1.5 text-[10px] text-foreground mt-0.5">
                              <span className="font-semibold text-foreground/80">{a.actor?.full_name}</span>
                              <span>·</span>
                              <span>{new Date(a.acted_at).toLocaleString()}</span>
                            </div>
                            {(a.device_name || a.device_ip) && (
                              <div className="flex items-center gap-1 text-[9px] text-foreground/80 mt-1 font-mono">
                                <Monitor className="h-3.5 w-3.5" />
                                <span>{a.device_name ?? "Client"}</span>
                                {a.device_ip && <span>· {a.device_ip}</span>}
                              </div>
                            )}
                            {a.comment && <div className="text-xs text-foreground italic mt-1.5 bg-muted/20 border border-border/40 p-2 rounded-lg">"{a.comment}"</div>}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}
            </div>
          </div>

          {/* Unified Activity & Audit Trail */}
          <div className="panel">
            <div className="panel-header">
              <div className="panel-title">
                <div className="h-7 w-7 rounded-lg bg-accent/15 flex items-center justify-center text-accent">
                  <ShieldCheck className="h-3.5 w-3.5" />
                </div>
                Activity &amp; Audit Trail
              </div>
            </div>
            <div className="p-6">
              {timeline.length === 0 ? (
                <div className="text-center py-6 text-xs text-foreground">No activity recorded yet.</div>
              ) : (
                <div className="relative">
                  <div className="absolute left-[9px] top-2.5 bottom-2.5 w-0.5 bg-border/60" />
                  <ol className="space-y-0 relative">
                    {timeline.map((row: any, i: number) => {
                      const meta = EVENT_META[row.event] ?? EVENT_META.awards_saved;
                      const Icon = meta.icon;
                      const isLast = i === timeline.length - 1;
                      return (
                        <li key={row.id} className={cn("relative flex gap-4", !isLast && "pb-5")}>
                          <div className={cn("relative z-10 mt-0.5 h-5 w-5 rounded-full flex items-center justify-center shrink-0 ring-2 ring-card", meta.color)}>
                            <Icon className="h-3 w-3" />
                          </div>
                          <div className="flex-1 min-w-0 pt-0.5">
                            <div className="text-xs font-bold text-foreground">{meta.label}{row.step ? ` · ${row.step}` : ""}</div>
                            <div className="flex flex-wrap items-center gap-1.5 text-[10px] text-foreground mt-0.5">
                              <span className="font-semibold text-foreground/80">{row.actor?.full_name ?? "System"}</span>
                              <span>·</span>
                              <span>{row.at ? new Date(row.at).toLocaleString() : "—"}</span>
                            </div>
                            {row.description && (
                              <div className="text-[11px] text-foreground italic mt-1.5 bg-muted/20 border border-border/40 p-2 rounded-lg">"{row.description}"</div>
                            )}
                            {(row.device_name || row.device_ip) && (
                              <div className="flex items-center gap-1.5 text-[9px] text-foreground/80 mt-1.5 font-mono">
                                <Monitor className="h-3.5 w-3.5" />
                                <span>{row.device_name ?? "Client Device"}</span>
                                {row.device_ip && <span className="text-foreground/70">· {row.device_ip}</span>}
                              </div>
                            )}
                            {row.new_tender_id && (
                              <a href={`/app/tenders/${row.new_tender_id}`} className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-accent hover:underline mt-1.5">
                                New Tender <ArrowLeft className="h-3 w-3 rotate-180" />
                              </a>
                            )}
                          </div>
                        </li>
                      );
                    })}
                  </ol>
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Sidebar Actions */}
        <div className="space-y-4">
          <div className="bg-card border border-border/50 rounded-2xl overflow-hidden shadow-sm sticky top-20">
            <div className="px-5 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 flex items-center gap-2.5 text-sm font-bold text-foreground">
              <Workflow className="h-4.5 w-4.5 text-accent" /> Control Center
            </div>
            <div className="p-4 space-y-4">
              {cs.status === "draft" && canManage && (
                <>
                  <div className="space-y-1.5">
                    <label className="text-[10px] uppercase tracking-wider text-foreground/70 font-bold">Select Approval Flow</label>
                    <select value={selectedWf} onChange={(e) => setSelectedWf(e.target.value)}
                      className="w-full h-10 rounded-xl border border-border bg-background px-3 text-xs focus:outline-none focus:ring-2 focus:ring-accent/25 transition-all">
                      <option value="">Choose workflow...</option>
                      {workflowTypes.map((wt: any) => <option key={wt.id} value={wt.id}>{wt.name}</option>)}
                    </select>
                  </div>
                  <Button className="w-full h-10 text-xs font-semibold" onClick={submitForApproval} disabled={!selectedWf}>
                    <Send className="h-4 w-4 mr-1.5" /> Submit Comparison Statement
                  </Button>
                  <div className="bg-warning/[0.04] border border-warning/20 rounded-xl p-3 flex items-start gap-2">
                    <HelpCircle className="h-4 w-4 text-warning shrink-0 mt-0.5" />
                    <div className="text-[10px] text-warning/80 font-medium leading-relaxed">Allocate and save all item awards before submitting for approvals.</div>
                  </div>
                </>
              )}
              
              {cs.status === "pending_approval" && (
                <>
                  {currentStep && (
                    <div className="bg-accent/[0.04] border border-accent/25 rounded-xl p-3.5 space-y-1">
                      <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full bg-accent animate-pulse-soft" />
                        <span className="text-xs font-bold text-accent uppercase tracking-wider">{currentStep.label}</span>
                      </div>
                      <div className="text-[10px] text-foreground">Currently awaiting review by <span className="font-semibold text-foreground">{currentStep.role_name}</span></div>
                    </div>
                  )}
                  <Textarea value={comment} onChange={(e) => setComment(e.target.value)} placeholder="Decision remarks or comments..." rows={3}
                    className="text-xs min-h-[70px] rounded-xl" />
                  {canActOnCurrentStep ? (
                    <div className="flex flex-col gap-2 pt-1">
                      <Button className="w-full h-10 text-xs font-semibold" onClick={() => decide("approved")}>
                        <CheckCircle2 className="h-4 w-4 mr-1.5" /> Approve Award
                      </Button>
                      <Button className="w-full h-10 text-xs font-semibold" variant="destructive" onClick={() => decide("declined")}>
                        <XCircle className="h-4 w-4 mr-1.5" /> Reject Statement
                      </Button>
                      <Button className="w-full h-10 text-xs font-semibold" variant="outline" onClick={() => decide("re_tendered")}>
                        <RefreshCw className="h-4 w-4 mr-1.5" /> Re-Tender Request
                      </Button>
                    </div>
                  ) : (
                    <div className="text-center py-2 text-[10px] text-foreground/70 font-semibold bg-muted/40 rounded-xl">Your current active role does not matching step parameters.</div>
                  )}
                </>
              )}
              
              {cs.status === "approved" && (
                <>
                  {canErp && (
                    <div className="space-y-3">
                      <div className="flex items-center gap-2 pb-2 border-b border-border/40">
                        <Upload className="h-4 w-4 text-accent" />
                        <span className="text-[10px] font-bold uppercase tracking-wider text-foreground/80">SAP RFQ</span>
                      </div>
                      {rfqVendors.length === 0 ? (
                        <div className="text-[10px] text-foreground/70 bg-muted/20 border border-border/40 rounded-xl p-3">
                          No awarded vendors on this statement.
                        </div>
                      ) : rfqVendors.map((v: any) => {
                        const sync = rfqByVendor[v.id];
                        const sent = sync?.status === "sent";
                        const sending = sync?.status === "sending";
                        const failed = sync?.status === "failed";
                        const noErp = !v.erp_code;
                        return (
                          <div key={v.id} className="rounded-xl border border-border/40 bg-muted/10 p-3 space-y-2">
                            <div className="flex items-start justify-between gap-2">
                              <div className="min-w-0">
                                <div className="text-xs font-semibold text-foreground truncate">{v.name}</div>
                                <div className="text-[10px] font-mono text-foreground/70">{v.erp_code ?? "No ERP code"}</div>
                              </div>
                              <span className={cn(
                                "text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md border shrink-0",
                                sent ? "bg-success/10 text-success border-success/25"
                                  : failed ? "bg-destructive/10 text-destructive border-destructive/25"
                                    : "bg-muted/60 text-foreground/70 border-border/40",
                              )}>
                                {sent ? "Sent" : sending ? "Sending" : failed ? "Failed" : "Not sent"}
                              </span>
                            </div>
                            <div className="text-[10px] text-foreground/70">
                              {v.items} item(s){sync?.sap_rfq_number ? ` · RFQ ${sync.sap_rfq_number}` : ""}
                            </div>
                            {sync?.last_error && (
                              <div className="text-[10px] text-destructive break-words">{sync.last_error}</div>
                            )}
                            {sending ? (
                              <Button className="w-full h-8 text-[11px] font-semibold" disabled>
                                <RefreshCw className="h-3.5 w-3.5 mr-1.5 animate-spin-slow" /> Sending…
                              </Button>
                            ) : sent ? (
                              <Button className="w-full h-8 text-[11px] font-semibold" variant="outline" onClick={() => maintainRfq(v)}>
                                <RefreshCw className="h-3.5 w-3.5 mr-1.5" /> Maintain RFQ
                              </Button>
                            ) : (
                              <Button className="w-full h-8 text-[11px] font-semibold" onClick={() => sendRfq(v)} disabled={noErp} title={noErp ? "Vendor has no ERP code" : undefined}>
                                <Send className="h-3.5 w-3.5 mr-1.5" /> {failed ? "Retry RFQ" : "Send RFQ"}
                              </Button>
                            )}
                          </div>
                        );
                      })}
                    </div>
                  )}
                  <a href={`/app/cs/${cs.id}/pdf`} target="_blank" className="block">
                    <Button className="w-full h-10 text-xs font-semibold" variant="outline">
                      <Download className="h-4 w-4 mr-1.5" /> Download CS Report
                    </Button>
                  </a>
                </>
              )}
              
              {cs.status === "rejected" && (
                <div className="bg-destructive/[0.04] border border-destructive/20 rounded-xl p-4 text-center">
                  <XCircle className="h-7 w-7 text-destructive/60 mx-auto mb-2" />
                  <div className="text-xs font-bold text-destructive">Comparative Statement Declined</div>
                  <div className="text-[10px] text-destructive/60 mt-1 leading-relaxed">Returned to draft status for revision and award corrections.</div>
                </div>
              )}
              
              {cs.status === "re_tendered" && (
                <div className="bg-info/[0.04] border border-info/20 rounded-xl p-4 text-center">
                  <RefreshCw className="h-7 w-7 text-info/60 mx-auto mb-2 animate-spin-slow" />
                  <div className="text-xs font-bold text-info">CS Sent For Re-Tendering</div>
                  <div className="text-[10px] text-info/60 mt-1 leading-relaxed">A new tender invitation is currently active for invited vendors.</div>
                </div>
              )}

              {/* Workflow visual trail */}
              <div className="border-t border-border/30 pt-4 mt-3">
                <div className="flex items-center gap-1.5 mb-3">
                  <Workflow className="h-4 w-4 text-accent/70" />
                  <span className="text-[10px] font-bold uppercase tracking-wider text-foreground/80">Workflow Steps Progress</span>
                </div>
                {cs.workflow_type ? (
                  <div className="space-y-2.5">
                    <div className="text-xs font-bold text-foreground">{cs.workflow_type.name}</div>
                    <ol className="space-y-1.5 pl-0.5">
                      {[
                        { label: "Draft & Award Selection", done: !["draft"].includes(cs.status) },
                        ...workflowSteps.map((s: any) => ({ label: s.label, done: approvals.some((a: any) => a.workflow_step_id === s.id && a.decision === "approved"), current: cs.current_step_id === s.id })),
                        { label: "SAP RFQ Sent", done: cs.status === "approved" && rfqVendors.length > 0 && rfqVendors.every((v: any) => rfqByVendor[v.id]?.status === "sent") },
                      ].map((s: any, i: number) => (
                        <li key={i} className={`flex items-center gap-2 ${s.done ? "text-success font-semibold" : s.current ? "text-accent font-bold" : "text-foreground/70"}`}>
                          {s.done ? (
                            <CheckCircle2 className="h-3 w-3 shrink-0" />
                          ) : (
                            <span className="h-1.5 w-1.5 rounded-full bg-current shrink-0" />
                          )}
                          <span className="text-[10px] truncate">{s.label}</span>
                        </li>
                      ))}
                    </ol>
                  </div>
                ) : (
                  <div className="text-[10px] text-foreground/70 italic font-medium">No workflow has been mapped yet.</div>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>
      {attachmentsOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setAttachmentsOpen(false)}>
          <div
            className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-6xl h-[86vh] flex flex-col overflow-hidden m-2 animate-scale-in"
            onClick={(e) => e.stopPropagation()}
          >
            {/* Header */}
            <div className="flex items-center justify-between gap-3 px-5 sm:px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 shrink-0">
              <div className="flex items-center gap-2.5 min-w-0">
                <div className="h-8 w-8 rounded-lg bg-primary/10 flex items-center justify-center text-primary shrink-0">
                  <Paperclip className="h-4 w-4" />
                </div>
                <div className="min-w-0">
                  <div className="text-sm font-bold text-foreground truncate">Tender &amp; Vendor Attachments</div>
                  <div className="text-[10px] text-foreground/60 truncate">
                    {attachments.length} file(s) · {cs.tender?.tender_number} · {cs.tender?.title}
                  </div>
                </div>
              </div>
              <button
                onClick={() => setAttachmentsOpen(false)}
                className="h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors shrink-0"
                title="Close"
              >
                <X className="h-4 w-4" />
              </button>
            </div>

            <div className="flex flex-col md:flex-row flex-1 min-h-0">
              {/* File list */}
              <div className="md:w-[44%] border-b md:border-b-0 md:border-r border-border/40 flex flex-col min-h-0">
                <div className="p-4 space-y-3 border-b border-border/30 shrink-0">
                  <div className="flex flex-wrap gap-1.5">
                    {[
                      { key: "all", label: `All (${attachmentCounts.all})` },
                      { key: "tender", label: `Tender (${attachmentCounts.tender})` },
                      { key: "vendor", label: `Vendor (${attachmentCounts.bid})` },
                    ].map((t) => (
                      <button
                        key={t.key}
                        type="button"
                        onClick={() => setAttachmentTab(t.key as any)}
                        className={cn(
                          "px-3 py-1.5 rounded-lg text-[11px] font-semibold transition-colors",
                          attachmentTab === t.key
                            ? "bg-primary text-primary-foreground"
                            : "bg-muted/50 text-foreground hover:bg-muted",
                        )}
                      >
                        {t.label}
                      </button>
                    ))}
                  </div>
                  <div className="relative">
                    <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-foreground/40" />
                    <input
                      value={attachmentQuery}
                      onChange={(e) => setAttachmentQuery(e.target.value)}
                      placeholder="Search file, vendor, uploader..."
                      className="h-9 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-xs text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25"
                    />
                  </div>
                  {canManage && (
                    <div className="space-y-2">
                      <input
                        ref={attachmentInputRef}
                        type="file"
                        multiple
                        className="hidden"
                        accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"
                        onChange={(e) => {
                          addAttachmentFiles(e.target.files);
                          e.target.value = "";
                        }}
                      />
                      <div className="flex flex-wrap items-center gap-2">
                        <Button
                          size="sm"
                          variant="outline"
                          className="h-8 text-xs gap-1.5"
                          onClick={() => attachmentInputRef.current?.click()}
                        >
                          <Upload className="h-3.5 w-3.5" /> Add files
                        </Button>
                        {attachmentFiles.length > 0 && (
                          <Button
                            size="sm"
                            className="h-8 text-xs gap-1.5"
                            onClick={uploadAttachments}
                            disabled={uploadingAttachments}
                          >
                            <Upload className="h-3.5 w-3.5" /> {uploadingAttachments ? "Uploading…" : `Upload ${attachmentFiles.length} file(s)`}
                          </Button>
                        )}
                      </div>
                      {attachmentFiles.length > 0 && (
                        <div className="space-y-1.5">
                          {attachmentFiles.map((f, i) => (
                            <div key={`${f.name}-${i}`} className="flex items-center justify-between gap-2 rounded-lg border border-border/50 bg-card px-2.5 py-1.5">
                              <div className="min-w-0 flex items-center gap-1.5">
                                <FileText className="h-3.5 w-3.5 text-primary shrink-0" />
                                <span className="text-[11px] font-medium text-foreground truncate">{f.name}</span>
                                <span className="text-[10px] text-foreground/60 whitespace-nowrap">{fileSizeLabel(f.size)}</span>
                              </div>
                              <button
                                type="button"
                                onClick={() => setAttachmentFiles((prev) => prev.filter((_, idx) => idx !== i))}
                                className="h-6 w-6 rounded-md flex items-center justify-center text-foreground/50 hover:text-destructive hover:bg-destructive/10 shrink-0"
                                title="Remove file"
                              >
                                <X className="h-3.5 w-3.5" />
                              </button>
                            </div>
                          ))}
                        </div>
                      )}
                      <div className="text-[10px] text-foreground/55">
                        PDF, image, Word or Excel · 10 MB each · 40 MB total · up to 10 files
                      </div>
                    </div>
                  )}
                </div>

                <div className="flex-1 overflow-y-auto p-3 space-y-2">
                  {filteredAttachments.length === 0 ? (
                    <div className="text-center py-12 text-xs text-foreground/60">No attachments match.</div>
                  ) : filteredAttachments.map((a: any) => {
                    const Icon = attachmentIcon(a.mime_type);
                    const active = attachmentPreview?.id === a.id && attachmentPreview?.source === a.source;
                    return (
                      <button
                        key={`${a.source}-${a.id}`}
                        type="button"
                        onClick={() => setAttachmentPreview(a)}
                        className={cn(
                          "w-full text-left rounded-xl border px-3 py-2.5 transition-colors",
                          active
                            ? "border-accent/50 bg-accent/[0.06]"
                            : "border-border/50 bg-muted/10 hover:border-accent/30",
                        )}
                      >
                        <div className="flex items-start gap-2.5">
                          <div className="h-8 w-8 rounded-lg bg-card border border-border/50 flex items-center justify-center shrink-0">
                            <Icon className="h-4 w-4 text-primary" />
                          </div>
                          <div className="min-w-0 flex-1">
                            <div className="text-xs font-semibold text-foreground truncate">{a.name}</div>
                            <div className="text-[10px] text-foreground/60 truncate">
                              {a.source === "tender"
                                ? `Tender file${a.uploaded_by ? ` · ${a.uploaded_by}` : ""}`
                                : `Vendor: ${a.vendor ?? "—"}${a.vendor_erp ? ` (${a.vendor_erp})` : ""}`}
                            </div>
                            <div className="text-[10px] text-foreground/50 mt-0.5">
                              {fileSizeLabel(a.file_size)}
                              {a.created_at ? ` · ${new Date(a.created_at).toLocaleDateString()}` : ""}
                            </div>
                          </div>
                        </div>
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Preview */}
              <div className="flex-1 flex flex-col min-h-0 bg-muted/5">
                {!attachmentPreview ? (
                  <div className="flex-1 flex flex-col items-center justify-center p-8 text-center">
                    <Eye className="h-10 w-10 text-foreground/20 mb-3" />
                    <div className="text-sm font-semibold text-foreground">Select a file to preview</div>
                    <div className="text-xs text-foreground/60 mt-1">PDFs and images open inline. Other file types can be downloaded.</div>
                  </div>
                ) : (
                  <>
                    <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-border/40 shrink-0">
                      <div className="min-w-0">
                        <div className="text-xs font-bold text-foreground truncate">{attachmentPreview.name}</div>
                        <div className="text-[10px] text-foreground/60 truncate">
                          {attachmentPreview.source === "tender" ? "Tender attachment" : `Vendor: ${attachmentPreview.vendor ?? "—"}`}
                          {" · "}{fileSizeLabel(attachmentPreview.file_size)}
                          {attachmentPreview.created_at ? ` · ${new Date(attachmentPreview.created_at).toLocaleDateString()}` : ""}
                        </div>
                      </div>
                      <div className="flex items-center gap-2 shrink-0">
                        <a href={attachmentPreview.url} target="_blank" rel="noreferrer">
                          <Button size="sm" variant="outline" className="h-8 text-xs gap-1.5">
                            <ExternalLink className="h-3.5 w-3.5" /> Open
                          </Button>
                        </a>
                        <a href={attachmentPreview.download_url}>
                          <Button size="sm" className="h-8 text-xs gap-1.5">
                            <Download className="h-3.5 w-3.5" /> Download
                          </Button>
                        </a>
                        {canManage && attachmentPreview.source === "tender" && (
                          <Button
                            size="sm"
                            variant="outline"
                            className="h-8 text-xs gap-1.5 text-destructive hover:text-destructive"
                            onClick={() => removeAttachment(attachmentPreview)}
                          >
                            <Trash2 className="h-3.5 w-3.5" /> Delete
                          </Button>
                        )}
                      </div>
                    </div>
                    <div className="flex-1 min-h-0 overflow-auto p-4">
                      {isPdfFile(attachmentPreview) ? (
                        <iframe
                          src={attachmentPreview.url}
                          title={attachmentPreview.name}
                          className="w-full h-full min-h-[420px] rounded-xl border border-border/50 bg-white"
                        />
                      ) : isImageFile(attachmentPreview) ? (
                        <div className="h-full flex items-center justify-center">
                          <img
                            src={attachmentPreview.url}
                            alt={attachmentPreview.name}
                            className="max-w-full max-h-full rounded-xl border border-border/50 object-contain"
                          />
                        </div>
                      ) : (
                        <div className="h-full flex flex-col items-center justify-center text-center">
                          <FileText className="h-10 w-10 text-foreground/25 mb-3" />
                          <div className="text-sm font-semibold text-foreground">Preview not available</div>
                          <div className="text-xs text-foreground/60 mt-1 mb-4">This file type can't be displayed inline.</div>
                          <a href={attachmentPreview.download_url}>
                            <Button size="sm" className="gap-1.5">
                              <Download className="h-4 w-4" /> Download file
                            </Button>
                          </a>
                        </div>
                      )}
                    </div>
                  </>
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {bidSummaryOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4" onClick={() => setBidSummaryOpen(false)}>
          <div
            className="bg-card border border-border/60 rounded-2xl shadow-dialog w-[97vw] max-w-7xl h-[90vh] flex flex-col overflow-hidden animate-scale-in"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="relative px-5 sm:px-8 py-5 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 shrink-0">
              <button
                onClick={() => setBidSummaryOpen(false)}
                className="absolute right-4 top-4 h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors"
                title="Close"
              >
                <X className="h-4 w-4" />
              </button>
              <div className="text-center">
                <div className="text-base sm:text-lg font-bold text-foreground tracking-tight">Eskayef Pharmaceuticals Limited</div>
                <div className="text-[11px] font-bold uppercase tracking-[0.25em] text-accent mt-1">Bid Summary</div>
              </div>
            </div>

            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 px-5 sm:px-8 py-3 border-b border-border/40 bg-muted/10 shrink-0">
              {[
                { label: "Tender Number", value: cs.tender?.tender_number ?? "—" },
                { label: "Date & Time Stamp", value: new Date().toLocaleString() },
                { label: "Requisition Number", value: cs.tender?.pr?.pr_number ?? "—" },
                { label: "CS Number", value: `CS-${cs.id}` },
              ].map((meta, i) => (
                <div key={i}>
                  <div className="text-[9px] font-bold uppercase tracking-wider text-foreground/60">{meta.label}</div>
                  <div className="text-xs font-semibold text-foreground mt-0.5 truncate" title={meta.value}>{meta.value}</div>
                </div>
              ))}
            </div>

            <div className="flex-1 min-h-0 overflow-auto">
              {bidSummary.rows.length === 0 ? (
                <div className="h-full flex flex-col items-center justify-center text-center p-8">
                  <Table2 className="h-10 w-10 text-foreground/20 mb-3" />
                  <div className="text-sm font-semibold text-foreground">No items to summarise</div>
                  <div className="text-xs text-foreground/60 mt-1">This CS has no requisition items.</div>
                </div>
              ) : (
                <table className="w-full text-xs min-w-[1050px] border-collapse">
                  <thead className="sticky top-0 z-10 bg-card">
                    <tr className="border-b border-border/50">
                      <th className="px-2.5 py-3 text-center text-[9px] font-bold uppercase tracking-wider text-foreground/70 w-10">SL</th>
                      <th className="px-2.5 py-3 text-left text-[9px] font-bold uppercase tracking-wider text-foreground/70 min-w-[180px]">Items</th>
                      <th className="px-2.5 py-3 text-right text-[9px] font-bold uppercase tracking-wider text-foreground/70 w-16">Qty.</th>
                      <th className="px-2.5 py-3 text-left text-[9px] font-bold uppercase tracking-wider text-foreground/70 w-16">UoM</th>
                      <th className="px-2.5 py-3 text-left text-[9px] font-bold uppercase tracking-wider text-foreground/70 min-w-[180px]">Specification</th>
                      {bidSummary.vendors.map((vendor: any) => (
                        <th key={vendor.id} className="px-2.5 py-3 text-center text-[9px] font-bold uppercase tracking-wider text-foreground/70 min-w-[110px]">
                          <div>{vendor.name}</div>
                          {vendor.erp_code && <div className="text-[8px] font-mono font-normal normal-case text-foreground/50 mt-0.5">{vendor.erp_code}</div>}
                          <div className="text-[8px] font-sans font-semibold normal-case tracking-normal text-foreground/60 mt-0.5">
                            Lead time: {leadTimeByVendor[vendor.id] != null ? `${leadTimeByVendor[vendor.id]} day(s)` : "—"}
                          </div>
                        </th>
                      ))}
                      <th className="px-2.5 py-3 text-right text-[9px] font-bold uppercase tracking-wider text-foreground/70">Appx. Price</th>
                      <th className="px-2.5 py-3 text-right text-[9px] font-bold uppercase tracking-wider text-foreground/70">Excess</th>
                      <th className="px-2.5 py-3 text-right text-[9px] font-bold uppercase tracking-wider text-foreground/70">Lowest Price</th>
                      <th className="px-2.5 py-3 text-right text-[9px] font-bold uppercase tracking-wider text-foreground/70">Settled Price</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border/30">
                    {bidSummary.rows.map((row: any) => (
                      <tr key={row.idx} className="align-top hover:bg-muted/10 transition-colors">
                        <td className="px-2.5 py-3 text-center font-mono text-[11px] text-foreground/70">{row.idx + 1}</td>
                        <td className="px-2.5 py-3 font-semibold text-foreground min-w-[180px]">{row.item.name}</td>
                        <td className="px-2.5 py-3 text-right font-mono text-foreground">{row.item.qty ?? "—"}</td>
                        <td className="px-2.5 py-3 text-foreground/80">{row.item.unit ?? "—"}</td>
                        <td className="px-2.5 py-3 text-foreground/70 max-w-[220px] whitespace-normal leading-relaxed">
                          {row.item.item_text ?? row.item.specification ?? row.item.description ?? "—"}
                        </td>
                        {row.cells.map((cell: any, i: number) => {
                          const isLowest = cell && row.lowest && Number(cell.unit_price) === Number(row.lowest.price);
                          return (
                            <td key={i} className={cn(
                              "px-2.5 py-3 text-right font-mono whitespace-nowrap",
                              isLowest ? "text-success font-bold bg-success/[0.05]" : "text-foreground",
                            )}>
                              {cell ? fmtMoney(Number(cell.unit_price), cell.bid?.currency ?? row.rowCurrency) : <span className="text-foreground/25">—</span>}
                            </td>
                          );
                        })}
                        <td className="px-2.5 py-3 text-right font-mono text-foreground">{fmtMoney(row.appx, row.rowCurrency)}</td>
                        <td className={cn("px-2.5 py-3 text-right font-mono", row.excess !== null ? "text-destructive font-bold" : "text-foreground/30")}>
                          {row.excess !== null ? fmtMoney(row.excess, row.rowCurrency) : "—"}
                        </td>
                        <td className="px-2.5 py-3 text-right font-mono font-bold text-success whitespace-nowrap">
                          {row.lowest ? fmtMoney(row.lowest.price, row.lowest.currency) : "—"}
                          {row.lowest?.vendor?.name && (
                            <div className="text-[8px] font-sans font-medium text-foreground/50 truncate max-w-[110px] ml-auto">{row.lowest.vendor.name}</div>
                          )}
                        </td>
                        <td className="px-2.5 py-3 text-right font-mono whitespace-nowrap">
                          {row.settled ? (
                            <>
                              <span className="text-accent font-bold">{fmtMoney(row.settled.price, row.settled.currency)}</span>
                              <div className="text-[8px] font-sans font-bold uppercase tracking-wider text-foreground/50">{row.settled.status}</div>
                            </>
                          ) : <span className="text-foreground/25">—</span>}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>

            <div className="px-5 sm:px-8 py-3 border-t border-border/40 bg-muted/10 shrink-0">
              <p className="text-[10px] text-foreground/60 leading-relaxed">
                Unit prices as submitted by each vendor. The <span className="text-success font-semibold">lowest price</span> per item is highlighted.
                Excess shows the amount above the PR approximate price. Settled price reflects an accepted or countered negotiation.
              </p>
            </div>
          </div>
        </div>
      )}

      {previousOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" onClick={() => setPreviousOpen(false)}>
          <div
            className="bg-card border border-border/60 rounded-2xl shadow-dialog w-full max-w-6xl h-[86vh] flex flex-col overflow-hidden m-2 animate-scale-in"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-center justify-between gap-3 px-5 sm:px-6 py-4 border-b border-border/40 bg-gradient-to-r from-card to-muted/20 shrink-0">
              <div className="flex items-center gap-2.5 min-w-0">
                <div className="h-8 w-8 rounded-lg bg-info/10 flex items-center justify-center text-info shrink-0">
                  <History className="h-4 w-4" />
                </div>
                <div className="min-w-0">
                  <div className="text-sm font-bold text-foreground truncate">Previous Purchase Prices</div>
                  <div className="text-[10px] text-foreground/60 truncate">
                    CS-{cs.id} · {cs.tender?.tender_number} · item-wise comparison with the latest matching PO
                  </div>
                </div>
              </div>
              <button
                onClick={() => setPreviousOpen(false)}
                className="h-8 w-8 rounded-lg flex items-center justify-center text-foreground hover:bg-muted transition-colors shrink-0"
                title="Close"
              >
                <X className="h-4 w-4" />
              </button>
            </div>

            {previousData && (
              <div className="flex flex-wrap items-center gap-2 px-5 sm:px-6 py-3 border-b border-border/40 bg-muted/10 shrink-0">
                <span className="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-muted/60 text-foreground">
                  Matched {previousData.summary?.matched ?? 0} / {previousData.summary?.total ?? 0}
                </span>
                <span className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-success/10 text-success border border-success/20">
                  <ArrowDownRight className="h-3 w-3" /> {previousData.summary?.decreased ?? 0} below previous
                </span>
                <span className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-destructive/10 text-destructive border border-destructive/20">
                  <ArrowUpRight className="h-3 w-3" /> {previousData.summary?.increased ?? 0} above previous
                </span>
                <span className="text-[10px] font-semibold uppercase tracking-wider px-2.5 py-1 rounded-full bg-muted/40 text-foreground/70">
                  {previousData.summary?.comparable ?? 0} comparable
                </span>
              </div>
            )}

            {previousData && (previousData.items ?? []).length > 0 && (
              <div className="px-5 sm:px-6 py-3 border-b border-border/30 shrink-0">
                <div className="relative max-w-sm">
                  <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-foreground/40" />
                  <input
                    value={previousQuery}
                    onChange={(e) => setPreviousQuery(e.target.value)}
                    placeholder="Search item, material, PO, vendor..."
                    className="h-9 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-xs text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25"
                  />
                </div>
              </div>
            )}

            <div className="flex-1 min-h-0 overflow-auto">
              {previousLoading ? (
                <div className="h-full flex flex-col items-center justify-center text-center py-16">
                  <RefreshCw className="h-6 w-6 text-foreground/30 animate-spin-slow mb-3" />
                  <div className="text-sm font-semibold text-foreground">Loading previous prices…</div>
                </div>
              ) : !previousData || (previousData.items ?? []).length === 0 ? (
                <div className="h-full flex flex-col items-center justify-center text-center p-8">
                  <History className="h-10 w-10 text-foreground/20 mb-3" />
                  <div className="text-sm font-semibold text-foreground">No items to compare</div>
                  <div className="text-xs text-foreground/60 mt-1">This CS has no requisition items.</div>
                </div>
              ) : previousRows.length === 0 ? (
                <div className="h-full flex flex-col items-center justify-center text-center p-8">
                  <Search className="h-10 w-10 text-foreground/20 mb-3" />
                  <div className="text-sm font-semibold text-foreground">No matching items</div>
                  <div className="text-xs text-foreground/60 mt-1">Try a different search.</div>
                </div>
              ) : (
                <table className="w-full text-sm min-w-[980px]">
                  <thead className="sticky top-0 z-10 bg-card">
                    <tr className="bg-gradient-to-r from-muted/40 to-muted/20 border-b border-border/40">
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Item</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Previous price</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Last PO</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Previous vendor</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Current lowest</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Awarded</th>
                      <th className="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wider text-foreground/80">Lowest vs previous</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border/25">
                    {previousRows.map((r: any) => (
                      <tr key={r.item_index} className="hover:bg-muted/10 transition-colors">
                        <td className="px-4 py-3 align-top">
                          <div className="text-xs font-semibold text-foreground">{r.name}</div>
                          <div className="text-[10px] text-foreground/60 mt-0.5">
                            {r.material_code ? <span className="font-mono">{r.material_code} · </span> : null}
                            {r.qty ?? "—"} {r.unit ?? ""}
                          </div>
                        </td>
                        <td className="px-4 py-3 align-top whitespace-nowrap">
                          {r.previous ? (
                            <>
                              <div className="font-mono text-xs font-bold text-foreground">{priceText(r.previous)}</div>
                              <div className="text-[10px] text-foreground/60">per {r.previous.unit ?? r.unit ?? "unit"}</div>
                            </>
                          ) : (
                            <span className="text-[11px] text-foreground/50">No history</span>
                          )}
                        </td>
                        <td className="px-4 py-3 align-top whitespace-nowrap">
                          {r.previous ? (
                            <>
                              <div className="font-mono text-[11px] font-semibold text-foreground">{r.previous.po_number ?? "—"}</div>
                              <div className="text-[10px] text-foreground/60">{r.previous.po_date ?? "—"}</div>
                            </>
                          ) : "—"}
                        </td>
                        <td className="px-4 py-3 align-top">
                          {r.previous ? (
                            <>
                              <div className="text-xs text-foreground max-w-[180px] truncate" title={r.previous.vendor ?? ""}>{r.previous.vendor ?? "—"}</div>
                              {r.previous.vendor_erp_code && <div className="text-[10px] font-mono text-foreground/60">{r.previous.vendor_erp_code}</div>}
                            </>
                          ) : "—"}
                        </td>
                        <td className="px-4 py-3 align-top whitespace-nowrap">
                          {r.current_lowest ? (
                            <>
                              <div className="font-mono text-xs font-bold text-foreground">{priceText(r.current_lowest)}</div>
                              <div className="text-[10px] text-foreground/60 max-w-[170px] truncate" title={r.current_lowest.vendor ?? ""}>{r.current_lowest.vendor ?? "—"}</div>
                            </>
                          ) : (
                            <span className="text-[11px] text-foreground/50">No bids</span>
                          )}
                        </td>
                        <td className="px-4 py-3 align-top whitespace-nowrap">
                          {r.awarded ? (
                            <>
                              <div className="font-mono text-xs font-bold text-success">{priceText(r.awarded)}</div>
                              <div className="text-[10px] text-foreground/60 max-w-[170px] truncate" title={r.awarded.vendor ?? ""}>
                                {r.awarded.vendor ?? "—"}{r.awarded.count > 1 ? ` +${r.awarded.count - 1} more` : ""}
                              </div>
                            </>
                          ) : (
                            <span className="text-[11px] text-foreground/50">Not awarded</span>
                          )}
                        </td>
                        <td className="px-4 py-3 align-top whitespace-nowrap">
                          {r.comparable && r.difference_percent !== null ? (
                            <span className={cn(
                              "inline-flex items-center gap-1 text-xs font-bold font-mono px-2 py-1 rounded-lg border",
                              r.difference_percent > 0.01
                                ? "text-destructive bg-destructive/10 border-destructive/20"
                                : r.difference_percent < -0.01
                                  ? "text-success bg-success/10 border-success/20"
                                  : "text-foreground bg-muted/50 border-border/40",
                            )}>
                              {r.difference_percent > 0.01 ? <ArrowUpRight className="h-3 w-3" /> : r.difference_percent < -0.01 ? <ArrowDownRight className="h-3 w-3" /> : <Minus className="h-3 w-3" />}
                              {r.difference_percent > 0 ? "+" : ""}{Number(r.difference_percent).toFixed(2)}%
                            </span>
                          ) : (
                            <span className="text-[10px] text-foreground/50" title={r.not_comparable_reason ?? "No comparable previous price"}>
                              {r.not_comparable_reason ?? "—"}
                            </span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>

            <div className="px-5 sm:px-6 py-3 border-t border-border/40 bg-muted/10 shrink-0">
              <p className="text-[10px] text-foreground/60 leading-relaxed">
                Previous price = latest PO line matching the item's material code (preferred) or name.
                The change compares the <span className="font-semibold text-foreground/80">current lowest bid</span> with that previous unit price.
                Currency or unit mismatches are shown but not compared.
              </p>
            </div>
          </div>
        </div>
      )}

      {sa.SweetAlert}
    </AppShell>
  );
}
