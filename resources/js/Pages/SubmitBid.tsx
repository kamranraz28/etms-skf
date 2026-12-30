import { useMemo, useRef, useState } from "react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Head, router } from "@inertiajs/react";
import { ArrowLeft, Gavel, Building2, FileText, Paperclip, X } from "lucide-react";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { amountInWords } from "@/lib/numberToWords";

const ATTACHMENT_EXT = /\.(pdf|jpe?g|png|webp|docx?|xlsx?)$/i;
const ATTACHMENT_MAX = 10 * 1024 * 1024;
const ATTACHMENT_TOTAL_MAX = 40 * 1024 * 1024;

export default function SubmitBid({ tender, vendor }: any) {
  const allItems = (tender.pr?.items ?? []) as any[];
  const vendorCategoryIds = (vendor?.categories ?? []).map((c: any) => c.id.toString());

  const itemCategoryMap = useMemo(() => {
    const map: Record<number, string[]> = {};
    (tender.item_categories ?? []).forEach((ic: any) => {
      if (!map[ic.item_index]) map[ic.item_index] = [];
      map[ic.item_index].push(ic.vendor_category_id.toString());
    });
    return map;
  }, [tender.item_categories]);

  const items = useMemo(() => {
    if (vendorCategoryIds.length === 0) return [];
    return allItems
      .map((it, idx) => ({ ...it, item_index: idx }))
      .filter(({ item_index }) => {
        const allowedCats = itemCategoryMap[item_index];
        if (!allowedCats || allowedCats.length === 0) return true;
        return allowedCats.some((catId) => vendorCategoryIds.includes(catId));
      });
  }, [allItems, itemCategoryMap, vendorCategoryIds]);

  const [prices, setPrices] = useState<Record<string, string>>({});
  const [remarks, setRemarks] = useState<Record<string, string>>({});
  const [notes, setNotes] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const sa = useSweetAlert();
  const [submitting, setSubmitting] = useState(false);

  const fileSizeLabel = (bytes: number) => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  };

  const addFiles = (list: FileList | null) => {
    if (!list) return;
    const incoming = Array.from(list);
    const invalid = incoming.find((f) => !ATTACHMENT_EXT.test(f.name) || f.size > ATTACHMENT_MAX);
    if (invalid) {
      sa.alert("Invalid file", `"${invalid.name}" must be a PDF, image, Word or Excel file of 10 MB or less.`, "error");
      return;
    }
    const merged = [...files];
    incoming.forEach((f) => {
      if (!merged.some((m) => m.name === f.name && m.size === f.size)) merged.push(f);
    });
    if (merged.length > 10) {
      sa.alert("Too many files", "You can attach at most 10 files.", "warning");
      return;
    }
    if (merged.reduce((sum, f) => sum + f.size, 0) > ATTACHMENT_TOTAL_MAX) {
      sa.alert("Files too large", "The total size of all attachments must be 40 MB or less.", "error");
      return;
    }
    setFiles(merged);
  };
  const total = items.reduce((s, it, i) => s + Number(prices[`${it.name}_${i}`] || 0) * it.qty, 0);
  const prCurrency = useMemo(() => {
    const counts: Record<string, number> = {};
    allItems.forEach((it: any) => { const c = it.currency || "BDT"; counts[c] = (counts[c] ?? 0) + 1; });
    return Object.entries(counts).sort((a, b) => b[1] - a[1])[0]?.[0] ?? "BDT";
  }, [allItems]);
  const [currency, setCurrency] = useState("");
  const [leadTime, setLeadTime] = useState("");
  const bidCurrency = currency || prCurrency;
  const purchaseType = tender.purchase_type ?? "";
  const isImport = purchaseType === "9006";
  // VAT mode is tender-wise: every vendor quotes on the same basis.
  // Import purchases carry Incoterms + Shipment Schedule instead of VAT.
  const inclusive = isImport ? false : !!tender.vat_inclusive;
  const vatRate = isImport ? 0 : Number(tender.vat_percent ?? 0);
  const taxRate = isImport ? 0 : Number(tender.tax_percent ?? 0);
  const vatAmt = total * vatRate / 100;
  const taxAmt = total * taxRate / 100;
  const grand = inclusive ? total : total + vatAmt + taxAmt;
  const formatDate = (value: any) => {
    if (!value) return "—";
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}/${m[2]}/${m[1]}` : String(value);
  };

  if (!vendor)
    return (
      <AppShell>
        <div className="panel p-6">
          <div className="text-destructive font-medium mb-2">No vendor profile linked to your account.</div>
        </div>
      </AppShell>
    );

  const submit = () => {
    const missingPrices = items.filter((it, i) => !prices[`${it.name}_${i}`] || Number(prices[`${it.name}_${i}`]) < 0);
    if (missingPrices.length > 0) { sa.alert("Prices required", "Enter a unit price (0 or more) for every item.", "error"); return; }
    if (total <= 0) { sa.alert("Empty bid", "Your total bid value must be greater than zero.", "error"); return; }
    if (!leadTime || !Number.isInteger(Number(leadTime)) || Number(leadTime) < 1) {
      sa.alert("Lead time required", "Enter lead time in days (1 or more).", "error");
      return;
    }
    const invalidFile = files.find((f) => !ATTACHMENT_EXT.test(f.name) || f.size > ATTACHMENT_MAX);
    if (invalidFile) { sa.alert("Invalid file", `"${invalidFile.name}" must be a PDF, image, Word or Excel file of 10 MB or less.`, "error"); return; }
    if (files.reduce((sum, f) => sum + f.size, 0) > ATTACHMENT_TOTAL_MAX) { sa.alert("Files too large", "The total size of all attachments must be 40 MB or less.", "error"); return; }
    setSubmitting(true);
    const fd = new FormData();
    items.forEach((it, i) => {
      fd.append(`item_prices[${i}][name]`, it.name);
      fd.append(`item_prices[${i}][item_index]`, String(it.item_index));
      fd.append(`item_prices[${i}][qty]`, String(it.qty));
      fd.append(`item_prices[${i}][unit]`, it.unit);
      fd.append(`item_prices[${i}][unit_price]`, String(Number(prices[`${it.name}_${i}`] || 0)));
      if (remarks[`${it.name}_${i}`]) fd.append(`item_prices[${i}][remarks]`, remarks[`${it.name}_${i}`]);
    });
    if (notes) fd.append("notes", notes);
    files.forEach((f, i) => fd.append(`documents[${i}]`, f));
    fd.append("currency", bidCurrency);
    fd.append("lead_time", String(Number(leadTime)));
    sa.confirmAction(
      "Submit this bid?",
      `Total quoted amount: ${bidCurrency} ${grand.toFixed(2)} (${amountInWords(grand, bidCurrency)}) for ${items.length} item(s). Lead time: ${Number(leadTime)} day(s). After submission your bid is sealed and cannot be changed.`,
      "Submit bid",
    ).then((confirmed) => {
      if (!confirmed) {
        setSubmitting(false);
        return;
      }
      router.post(`/app/my-tenders/${tender.id}/bid`, fd, {
        onSuccess: () => sa.alert("Bid submitted", "Your bid has been submitted successfully.", "success"),
        onError: (e) => sa.alert("Error", Object.values(e).join(", "), "error"),
        onFinish: () => setSubmitting(false),
        forceFormData: true,
      });
    });
  };

  return (
    <AppShell>
      <Head title={`Submit bid · ${tender.title}`} />
      <Button variant="ghost" size="sm" onClick={() => history.back()} className="mb-3">
        <ArrowLeft className="h-4 w-4 mr-1" /> Back
      </Button>
      <PageHeader
        title={`Submit bid · ${tender.title}`}
        description={`${tender.tender_number} · Deadline ${new Date(tender.deadline).toLocaleString()}`}
      />
      <div className="grid lg:grid-cols-3 gap-6">
        <div className="lg:col-span-2 panel p-6 space-y-5">
          {purchaseType && (
            <div className="rounded-xl border border-border/60 bg-muted/20 p-4 text-xs space-y-2">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold uppercase tracking-wide text-foreground/70">Purchase Type</span>
                <span className="font-bold text-foreground">
                  {isImport ? "9006, Import Purchase" : purchaseType === "8006" ? "8006, Local Purchase" : purchaseType}
                </span>
              </div>
              {isImport ? (
                <div className="flex flex-wrap gap-x-6 gap-y-1 text-foreground">
                  <span>Incoterms: <span className="font-semibold">{tender.incoterms || "—"}</span></span>
                  <span>Shipment Schedule: <span className="font-semibold">{formatDate(tender.shipment_schedule)}</span></span>
                </div>
              ) : (
                <div className="flex flex-wrap gap-x-6 gap-y-1 text-foreground">
                  <span>VAT Mode: <span className="font-semibold">{tender.vat_inclusive ? "VAT Inclusive" : "VAT Exclusive"}</span></span>
                  <span>VAT: <span className="font-semibold">{Number(tender.vat_percent ?? 0)}%</span></span>
                  <span>TAX: <span className="font-semibold">{Number(tender.tax_percent ?? 0)}%</span></span>
                </div>
              )}
            </div>
          )}
          <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
            <Gavel className="h-4.5 w-4.5 text-accent" /> Item-wise pricing
          </div>
          {!isImport && (
            <div className="rounded-xl border-2 border-warning/40 bg-warning/10 p-4 text-sm font-bold text-foreground">
              {inclusive
                ? `Quote your unit prices INCLUDING VAT${vatRate > 0 ? ` (${vatRate}%)` : ""}. Do not add VAT on top — your quoted price is the final price.`
                : `Quote your unit prices EXCLUSIVE of VAT${vatRate > 0 ? ` (${vatRate}% VAT will be added on top of your total)` : ""}. Do not include VAT in your unit prices.`}
            </div>
          )}
          {items.length === 0 && (
            <div className="text-sm text-foreground py-4 bg-muted/20 rounded-lg p-4 border border-border/40">
              Your vendor category has not been invited for any items in this tender.
            </div>
          )}
          {items.length > 0 && (
            <>
              <div className="overflow-x-auto rounded-xl border border-border/60">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="bg-gradient-to-r from-muted/40 to-muted/20">
                      <th className="px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Item</th>
                      <th className="px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Qty</th>
                      <th className="px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Unit</th>
                      <th className="px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Unit price ({bidCurrency})</th>
                      <th className="px-4 py-3.5 text-right text-xs font-semibold uppercase tracking-wider text-foreground/80">Line total</th>
                      <th className="px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Remarks</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border/30">
                    {items.map((it, i) => (
                      <tr key={i} className="hover:bg-muted/20 transition-colors">
                        <td className="px-4 py-3 font-medium">{it.name}</td>
                        <td className="px-4 py-3">{it.qty}</td>
                        <td className="px-4 py-3">{it.unit}</td>
                        <td className="px-4 py-3">
                          <Input type="number" min="0" step="0.01" className="h-9 w-32"
                            value={prices[`${it.name}_${i}`] ?? ""}
                            onChange={(e) => setPrices({ ...prices, [`${it.name}_${i}`]: e.target.value })} />
                        </td>
                        <td className="px-4 py-3 text-right font-mono font-medium">
                          {(Number(prices[`${it.name}_${i}`] || 0) * it.qty).toFixed(2)}
                        </td>
                        <td className="px-4 py-3">
                          <Input type="text" className="h-9 w-36"
                            value={remarks[`${it.name}_${i}`] ?? ""}
                            onChange={(e) => setRemarks({ ...remarks, [`${it.name}_${i}`]: e.target.value })} placeholder="Optional" />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="font-bold bg-gradient-to-r from-muted/30 to-muted/10">
                      <td colSpan={4} className="text-right px-4 py-3.5 text-sm text-foreground">Total bid value</td>
                      <td className="text-right font-mono px-4 py-3.5 text-lg">{total.toFixed(2)} {bidCurrency}</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1.5">
                    <Label>Currency</Label>
                    <select value={bidCurrency} onChange={(e) => setCurrency(e.target.value)}
                      className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent/25">
                      {["BDT", "USD", "EUR", "GBP", "INR"].map((c) => <option key={c} value={c}>{c}{c === prCurrency ? " (PR currency)" : ""}</option>)}
                    </select>
                  </div>
                  <div className="space-y-1.5">
                    <Label>Lead Time (Days) <span className="text-destructive">*</span></Label>
                    <Input
                      type="number"
                      min="1"
                      step="1"
                      inputMode="numeric"
                      value={leadTime}
                      onChange={(e) => setLeadTime(e.target.value)}
                      placeholder="e.g. 30"
                    />
                    <p className="text-[10px] text-foreground/60">Required. Total delivery lead time in days.</p>
                  </div>
                </div>
              <div className="rounded-xl border border-border/60 bg-muted/20 p-4 text-sm space-y-1.5">
                <div className="flex justify-between text-foreground"><span>Base total</span><span className="font-mono font-semibold">{total.toFixed(2)} {bidCurrency}</span></div>
                {!isImport && (
                  <>
                    <div className="flex justify-between text-foreground"><span>VAT ({vatRate}%){inclusive ? " included" : ""}</span><span className="font-mono font-semibold">{vatAmt.toFixed(2)} {bidCurrency}</span></div>
                    <div className="flex justify-between text-foreground"><span>TAX ({taxRate}%){inclusive ? " included" : ""}</span><span className="font-mono font-semibold">{taxAmt.toFixed(2)} {bidCurrency}</span></div>
                  </>
                )}
                <div className="flex justify-between text-foreground font-bold text-base pt-1.5 border-t border-border/40"><span>Grand total</span><span className="font-mono">{grand.toFixed(2)} {bidCurrency}</span></div>
                <div className="text-[11px] text-foreground/70 italic leading-relaxed pt-1">
                  In words: {amountInWords(grand, bidCurrency)}
                </div>
              </div>
              <div className="space-y-2">
                <Label>Quotation documents (optional)</Label>
                <input
                  ref={fileInputRef}
                  type="file"
                  multiple
                  className="hidden"
                  accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"
                  onChange={(e) => { addFiles(e.target.files); e.target.value = ""; }}
                />
                <div
                  onClick={() => fileInputRef.current?.click()}
                  className="rounded-xl border border-dashed border-border/70 bg-muted/10 px-4 py-4 text-center cursor-pointer hover:border-accent/50 hover:bg-accent/[0.03] transition-colors"
                >
                  <Paperclip className="h-5 w-5 text-foreground/40 mx-auto mb-1" />
                  <div className="text-xs font-semibold text-foreground">Click to attach quotation / supporting files</div>
                  <div className="text-[10px] text-foreground/60 mt-0.5">PDF, image, Word or Excel · 10 MB each · 40 MB total · up to 10 files</div>
                </div>
                {files.length > 0 && (
                  <div className="space-y-2">
                    {files.map((f, i) => (
                      <div key={`${f.name}-${i}`} className="flex items-center justify-between gap-2 rounded-lg border border-border/50 bg-card px-3 py-2">
                        <div className="min-w-0 flex items-center gap-2">
                          <FileText className="h-3.5 w-3.5 text-primary shrink-0" />
                          <span className="text-xs font-medium text-foreground truncate">{f.name}</span>
                          <span className="text-[10px] text-foreground/60 whitespace-nowrap">{fileSizeLabel(f.size)}</span>
                        </div>
                        <button
                          type="button"
                          onClick={() => setFiles((prev) => prev.filter((_, idx) => idx !== i))}
                          className="h-6 w-6 rounded-md flex items-center justify-center text-foreground/50 hover:text-destructive hover:bg-destructive/10"
                          title="Remove file"
                        >
                          <X className="h-3.5 w-3.5" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
              <div className="space-y-1.5">
                <Label>Notes</Label>
                <Textarea rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Delivery time, terms, etc." />
              </div>
              <div className="flex justify-end gap-3 pt-2">
                <Button variant="outline" onClick={() => history.back()}>Cancel</Button>
                <Button onClick={submit} disabled={submitting}>{submitting ? "Submitting…" : "Submit bid"}</Button>
              </div>
            </>
          )}
        </div>
        <div className="panel p-5 h-fit space-y-3">
          <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
            <Building2 className="h-4 w-4 text-accent" /> Bidder
          </div>
          <div className="text-sm font-medium">{vendor.name}</div>
          <div className="text-xs text-foreground">{vendor.email}</div>
          {(vendor.categories ?? []).length > 0 && (
            <div className="text-xs">Categories: <span className="font-medium">{(vendor.categories ?? []).map((c: any) => c.name).join(', ')}</span></div>
          )}
          <div className="text-xs mt-1">ERP: <span className="font-mono">{vendor.erp_code ?? <span className="text-warning">not yet assigned</span>}</span></div>
          <div className="text-xs text-foreground leading-relaxed pt-3 border-t border-border/40">
            You are invited to bid on {items.length} of {allItems.length} items based on your vendor categories.
          </div>
        </div>
      </div>
      {sa.SweetAlert}
    </AppShell>
  );
}
