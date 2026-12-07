const ONES = [
  "", "One", "Two", "Three", "Four", "Five", "Six", "Seven", "Eight", "Nine",
  "Ten", "Eleven", "Twelve", "Thirteen", "Fourteen", "Fifteen", "Sixteen",
  "Seventeen", "Eighteen", "Nineteen",
];

const TENS = [
  "", "", "Twenty", "Thirty", "Forty", "Fifty", "Sixty", "Seventy", "Eighty", "Ninety",
];

function twoDigits(n: number): string {
  if (n < 20) return ONES[n];
  const tens = Math.floor(n / 10);
  const ones = n % 10;
  return TENS[tens] + (ones ? `-${ONES[ones]}` : "");
}

function threeDigits(n: number): string {
  const hundreds = Math.floor(n / 100);
  const rest = n % 100;
  const parts: string[] = [];
  if (hundreds) parts.push(`${ONES[hundreds]} Hundred`);
  if (rest) parts.push(twoDigits(rest));
  return parts.join(" ");
}

/** English words using the Indian numbering system (lakh / crore). */
function integerWords(n: number): string {
  if (n === 0) return "Zero";

  const crore = Math.floor(n / 10000000);
  const lakh = Math.floor((n % 10000000) / 100000);
  const thousand = Math.floor((n % 100000) / 1000);
  const rest = n % 1000;

  const parts: string[] = [];
  if (crore) parts.push(`${integerWords(crore)} Crore`);
  if (lakh) parts.push(`${twoDigits(lakh)} Lakh`);
  if (thousand) parts.push(`${twoDigits(thousand)} Thousand`);
  if (rest) parts.push(threeDigits(rest));

  return parts.join(" ");
}

/**
 * Convert an amount to words for the vendor portal.
 * Example: amountInWords(132000, "BDT") => "BDT One Lakh Thirty-Two Thousand Only"
 */
export function amountInWords(amount: number, currency = "BDT"): string {
  const value = Number.isFinite(Number(amount)) ? Number(amount) : 0;
  const total = Math.round(Math.abs(value) * 100);
  const whole = Math.floor(total / 100);
  const fraction = total % 100;

  let words = `${currency} ${integerWords(whole)}`;
  if (fraction > 0) words += ` and ${fraction}/100`;
  return `${words} Only`;
}
