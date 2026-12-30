import { useState } from "react";
import { Head, router } from "@inertiajs/react";
import { AppShell } from "@/components/AppShell";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { useSweetAlert } from "@/components/ui/extended/SweetAlert";
import { amountInWords } from "@/lib/numberToWords";
import { ArrowLeft, CheckCircle2, XCircle, Handshake, Send, FileText, Paperclip, Download, ExternalLink } from "lucide-react";

export default function MyBidDetail({ bid, attachments = [] }: any) {
  const sa = useSweetAlert();
  const [counterPrices, setCounterPrices] = useState<Record<number, string>>({});
  const [comments, setComments] = useState<Record<number, string>>({});
  const [pending, setPending] = useState<Record<number, string | null>>({});

  const bidsTotal = bid?.total_price ?? 0;
  const negotiations = bid?.negotiations ?? [];

  const respond = (n: any, action: "accept" | "reject" | "counter") => {
    const confused = () => setPending((p) => ({ ...p, [n.id]: null }));
    const ok = (label: string) => {
      sa.alert("Done", label, "success");
      confused();
    };

    if (action === "accept") {
      sa.confirmAction(
        "Accept settled price?",
        `Your unit price for "${n.item_name}" will be updated to ${Number(n.offered_price).toLocaleString()} BDT.`,
        "Accept",
      ).then((yes) => {
        if (!yes) return;
        setPending((p) => ({ ...p, [n.id]: "accept" }));
        router.post(`/app/offers/${n.id}/accept`, {}, {
          onSuccess: () => ok("Offer accepted. Your bid price was updated."),
          onError: (e) => { sa.alert("Error", Object.values(e).join(", "), "error"); confused(); },
        });
      });
      return;
    }

    if (action === "reject") {
      sa.confirmAction(
        "Deny settled price?",
        "Your original bid price will stay unchanged.",
        "Deny",
      ).then((yes) => {
        if (!yes) return;
        setPending((p) => ({ ...p, [n.id]: "reject" }));
        router.post(`/app/offers/${n.id}/reject`, { vendor_comment: comments[n.id] ?? "" }, {
          onSuccess: () => ok("Offer denied. Original price kept."),
          onError: (e) => { sa.alert("Error", Object.values(e).join(", "), "error"); confused(); },
        });
      });
      return;
    }

    const price = Number(counterPrices[n.id]);
    if (!price || price <= 0) {
      sa.alert("Enter a price", "Provide your counter offer price.", "warning");
      return;
    }
    sa.confirmAction(
      "Send counter offer?",
      `Your unit price for "${n.item_name}" will be updated to ${price.toLocaleString()} BDT.`,
      "Send",
    ).then((yes) => {
      if (!yes) return;
      setPending((p) => ({ ...p, [n.id]: "counter" }));
      router.post(`/app/offers/${n.id}/counter`, { counter_price: price, vendor_comment: comments[n.id] ?? "" }, {
        onSuccess: () => ok("Counter offer submitted. Your bid price was updated."),
        onError: (e) => { sa.alert("Error", Object.values(e).join(", "), "error"); confused(); },
      });
    });
  };

  if (!bid) {
    return (
      <AppShell>
        <div className="panel p-6 text-sm text-foreground">Bid not found.</div>
      </AppShell>
    );
  }

  const statusLabel: Record<string, { text: string; cls: string }> = {
    pending: { text: "Awaiting your response", cls: "bg-accent/10 text-accent" },
    accepted: { text: "Accepted", cls: "bg-success/10 text-success" },
    rejected: { text: "Denied", cls: "bg-destructive/10 text-destructive" },
    counter: { text: "Counter offer sent", cls: "bg-info/10 text-info" },
  };

  const fileSizeLabel = (bytes: number | null | undefined) => {
    if (!bytes) return "—";
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  };

  return (
    <AppShell>
      <Head title={`Bid · ${bid.tender?.tender_number ?? ""}`} />
      <Button variant="ghost" size="sm" onClick={() => history.back()} className="mb-3">
        <ArrowLeft className="h-4 w-4 mr-1" /> Back
      </Button>
      <PageHeader
        title={bid.tender?.title ?? "Bid"}
        description={`${bid.tender?.tender_number ?? ""} · Total bid ${Number(bidsTotal).toLocaleString()} ${bid.currency ?? "BDT"}${bid.price_includes_tax ? " (incl. VAT/TAX)" : ""}`}
        actions={<StatusBadge status={bid.tender?.status ?? "open"} />}
      />

      <div className="grid lg:grid-cols-3 gap-6">
        <div className="lg:col-span-2 space-y-6 min-w-0">
          <div className="panel overflow-hidden">
            <div className="panel-header bg-gradient-to-r from-card to-muted/20">
              <div className="panel-title"><FileText className="h-4.5 w-4.5 text-primary" /> Your bid prices</div>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gradient-to-r from-muted/40 to-muted/20">
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Item</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-foreground/80">Qty</th>
                    <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-foreground/80">Unit price ({bid.currency ?? "BDT"})</th>
                    <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-foreground/80">Line total</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border/30">
                  {(bid.item_prices ?? []).map((it: any, i: number) => (
                    <tr key={i} className="hover:bg-muted/20 transition-colors">
                      <td className="px-4 py-3 font-medium">{it.name}</td>
                      <td className="px-4 py-3">{it.qty}</td>
                      <td className="px-4 py-3 text-right font-mono">{Number(it.unit_price).toLocaleString()}</td>
                      <td className="px-4 py-3 text-right font-mono">{(Number(it.unit_price) * Number(it.qty)).toLocaleString()}</td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr className="font-bold bg-gradient-to-r from-muted/30 to-muted/10">
                    <td colSpan={3} className="text-right px-4 py-3 text-sm text-foreground">Total bid value</td>
                    <td className="text-right font-mono px-4 py-3">{Number(bidsTotal).toLocaleString()} {bid.currency ?? "BDT"}</td>
                  </tr>
                  <tr className="bg-muted/20">
                    <td colSpan={4} className="px-4 py-2 text-[10px] text-foreground/70 italic leading-relaxed">
                      In words: {amountInWords(Number(bidsTotal), bid.currency ?? "BDT")}
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>

          {attachments.length > 0 && (
            <div className="panel overflow-hidden">
              <div className="panel-header bg-gradient-to-r from-card to-muted/20">
                <div className="panel-title"><Paperclip className="h-4.5 w-4.5 text-primary" /> Submitted documents ({attachments.length})</div>
              </div>
              <ul className="divide-y divide-border/30">
                {attachments.map((a: any) => (
                  <li key={a.id} className="px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5 min-w-0">
                      <FileText className="h-4 w-4 text-primary shrink-0" />
                      <div className="min-w-0">
                        <div className="text-sm font-semibold text-foreground truncate">{a.name}</div>
                        <div className="text-[10px] text-foreground/60">
                          {fileSizeLabel(a.file_size)}
                          {a.created_at ? ` · ${new Date(a.created_at).toLocaleString()}` : ""}
                        </div>
                      </div>
                    </div>
                    <div className="flex items-center gap-2 self-end sm:self-auto shrink-0">
                      <a href={a.url} target="_blank" rel="noreferrer">
                        <Button size="sm" variant="outline" className="h-8 text-xs gap-1.5">
                          <ExternalLink className="h-3.5 w-3.5" /> Preview
                        </Button>
                      </a>
                      <a href={a.download_url}>
                        <Button size="sm" variant="outline" className="h-8 text-xs gap-1.5">
                          <Download className="h-3.5 w-3.5" /> Download
                        </Button>
                      </a>
                    </div>
                  </li>
                ))}
              </ul>
            </div>
          )}

          <div className="panel overflow-hidden">
            <div className="panel-header bg-gradient-to-r from-card to-muted/20">
              <div className="panel-title"><Handshake className="h-4.5 w-4.5 text-accent" /> Settled price offers ({negotiations.length})</div>
            </div>
            {negotiations.length === 0 && (
              <div className="px-5 py-6 text-center text-xs text-foreground">
                No settled-price offers from the authority yet.
              </div>
            )}
            <div className="divide-y divide-border/40">
              {negotiations.map((n: any) => {
                const st = statusLabel[n.status] ?? statusLabel.pending;
                return (
                  <div key={n.id} className="px-5 py-4">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-sm">{n.item_name}{n.item_index != null && <span className="ml-1.5 text-[10px] font-mono text-foreground/50 align-middle">#{n.item_index + 1}</span>}</div>
                        <div className="text-xs text-foreground mt-1 space-x-2">
                          <span>Your price: <span className="font-mono">{Number(n.old_price).toLocaleString()}</span></span>
                          <span className="text-foreground/70">→</span>
                          <span>Authority offers: <span className="font-mono font-semibold">{Number(n.offered_price).toLocaleString()}</span></span>
                        </div>
                        {n.status === "counter" && n.counter_price != null && (
                          <div className="text-xs text-info mt-0.5">Your counter: <span className="font-mono font-semibold">{Number(n.counter_price).toLocaleString()}</span></div>
                        )}
                        {n.vendor_comment && <div className="text-xs text-foreground italic mt-0.5">"{(n as any).vendor_comment}"</div>}
                      </div>
                      <span className={`text-[10px] px-2 py-1 rounded-full font-medium ${st.cls}`}>{st.text}</span>
                    </div>

                    {n.status === "pending" && (
                      <div className="mt-3 space-y-2.5 border-t border-border/40 pt-3">
                        <div className="flex flex-wrap items-center gap-2">
                          <Input
                            type="number" min="0" step="0.01"
                            className="h-8 w-32 font-mono"
                            placeholder="Counter price"
                            value={counterPrices[n.id] ?? ""}
                            onChange={(e) => setCounterPrices({ ...counterPrices, [n.id]: e.target.value })}
                          />
                          <Input
                            className="h-8 flex-1 min-w-[160px]"
                            placeholder="Comment (optional)"
                            value={comments[n.id] ?? ""}
                            onChange={(e) => setComments({ ...comments, [n.id]: e.target.value })}
                          />
                        </div>
                        <div className="flex flex-wrap gap-2">
                          <Button size="sm" onClick={() => respond(n, "accept")} disabled={pending[n.id] === "accept"}>
                            <CheckCircle2 className="h-3.5 w-3.5 mr-1" /> Accept {pending[n.id] === "accept" ? "…" : ""}
                          </Button>
                          <Button size="sm" variant="outline" onClick={() => respond(n, "reject")} disabled={!!pending[n.id]}>
                            <XCircle className="h-3.5 w-3.5 mr-1" /> Deny
                          </Button>
                          <Button size="sm" variant="outline" onClick={() => respond(n, "counter")} disabled={!!pending[n.id]}>
                            <Send className="h-3.5 w-3.5 mr-1" /> Send counter {pending[n.id] === "counter" ? "…" : ""}
                          </Button>
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        </div>

        <div className="space-y-6">
          {(bid.tender?.purchase_type || bid.lead_time != null) && (() => {
            const isImport = bid.tender?.purchase_type === "9006";
            const formatDate = (value: any) => {
              if (!value) return "—";
              const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
              return m ? `${m[3]}/${m[2]}/${m[1]}` : String(value);
            };
            return (
              <div className="panel p-5 text-xs text-foreground space-y-2">
                <div className="flex items-center gap-2 text-sm font-semibold text-foreground mb-1">
                  <FileText className="h-4 w-4 text-accent" /> Purchase Details
                </div>
                {bid.tender?.purchase_type && (
                  <>
                    <div className="flex justify-between gap-3">
                      <span className="text-foreground/65">Purchase Type</span>
                      <span className="font-semibold text-right">
                        {isImport ? "9006, Import Purchase" : "8006, Local Purchase"}
                      </span>
                    </div>
                    {isImport ? (
                      <>
                        <div className="flex justify-between gap-3">
                          <span className="text-foreground/65">Incoterms</span>
                          <span className="font-semibold">{bid.tender.incoterms || "—"}</span>
                        </div>
                        <div className="flex justify-between gap-3">
                          <span className="text-foreground/65">Shipment Schedule</span>
                          <span className="font-semibold">{formatDate(bid.tender.shipment_schedule)}</span>
                        </div>
                      </>
                    ) : (
                      <>
                        <div className="flex justify-between gap-3">
                          <span className="text-foreground/65">VAT Mode</span>
                          <span className="font-semibold">{bid.tender.vat_inclusive ? "VAT Inclusive" : "VAT Exclusive"}</span>
                        </div>
                        <div className="flex justify-between gap-3">
                          <span className="text-foreground/65">VAT</span>
                          <span className="font-semibold">{Number(bid.tender.vat_percent ?? 0)}%</span>
                        </div>
                        <div className="flex justify-between gap-3">
                          <span className="text-foreground/65">TAX</span>
                          <span className="font-semibold">{Number(bid.tender.tax_percent ?? 0)}%</span>
                        </div>
                      </>
                    )}
                  </>
                )}
                <div className="flex justify-between gap-3">
                  <span className="text-foreground/65">Lead Time</span>
                  <span className="font-semibold">{bid.lead_time != null ? `${bid.lead_time} day(s)` : "—"}</span>
                </div>
              </div>
            );
          })()}
          <div className="panel p-5 text-xs text-foreground space-y-1.5">
            <div className="flex items-center gap-2 text-sm font-semibold text-foreground mb-2">
              <Handshake className="h-4 w-4 text-accent" /> How offers work
            </div>
            <p className="leading-relaxed">
              The authority may propose a settled price lower than your bid. You can <span className="text-success font-medium">accept</span> it,
              <span className="text-destructive font-medium"> deny</span> it (your original price stays), or
              <span className="text-info font-medium"> send a counter offer</span>. Accepted or countered prices replace your bid price in the comparison.
            </p>
            <p className="leading-relaxed">You must respond before the authority closes the tender.</p>
          </div>
        </div>
      </div>
      {sa.SweetAlert}
    </AppShell>
  );
}