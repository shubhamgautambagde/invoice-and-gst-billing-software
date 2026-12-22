<?php
declare(strict_types=1);
/**
 * GST calculation engine. ALL money is integer paise (₹1 = 100 paise).
 * Tax rates are basis points (18% = 1800). Quantities are milli-units (1.5 = 1500).
 * Discounts are basis points of the line gross. Rounding is half-up at each
 * documented step; CGST+SGST always sum exactly to the line tax.
 */
final class Gst
{
    public const STATES = [
        '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
        '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
        '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
        '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
        '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh','24'=>'Gujarat',
        '26'=>'Dadra & Nagar Haveli and Daman & Diu','27'=>'Maharashtra','28'=>'Andhra Pradesh (old)',
        '29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu',
        '34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana','37'=>'Andhra Pradesh','38'=>'Ladakh',
    ];

    /** Half-up division for non-negative integers: round($num/$den). */
    public static function divRound(int $num, int $den): int
    {
        if ($den <= 0) throw new InvalidArgumentException('denominator');
        if ($num < 0) return -self::divRound(-$num, $den);
        return intdiv($num * 2 + $den, $den * 2);
    }

    /** Format-check only (NOT GST-portal verification). Returns error or null. */
    public static function gstinError(string $gstin): ?string
    {
        $gstin = strtoupper(trim($gstin));
        if ($gstin === '') return null; // optional (unregistered buyer)
        if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
            return 'GSTIN format invalid (expected 15 chars, e.g. 27ABCDE1234F1Z5 — format check only, not portal-verified).';
        }
        if (!isset(self::STATES[substr($gstin, 0, 2)])) return 'GSTIN state code (first 2 digits) is not a known state code.';
        return null;
    }

    /**
     * One line.
     * @return array{taxable:int,cgst:int,sgst:int,igst:int,tax:int,total:int,intra:bool}
     * total = taxable + tax (before invoice round-off).
     */
    public static function line(int $qtyMilli, int $unitPricePaise, int $discountBp, int $taxRateBp, bool $includesTax, bool $intraState): array
    {
        if ($qtyMilli <= 0) throw new InvalidArgumentException('Quantity must be > 0');
        if ($unitPricePaise < 0 || $discountBp < 0 || $discountBp > 10000 || $taxRateBp < 0 || $taxRateBp > 10000) {
            throw new InvalidArgumentException('Invalid price/discount/tax rate');
        }
        $gross = self::divRound($qtyMilli * $unitPricePaise, 1000);
        $afterDiscount = $gross - self::divRound($gross * $discountBp, 10000);
        if ($includesTax) {
            // afterDiscount = taxable * (1 + rate)
            $taxable = self::divRound($afterDiscount * 10000, 10000 + $taxRateBp);
            $tax = $afterDiscount - $taxable;
        } else {
            $taxable = $afterDiscount;
            $tax = self::divRound($taxable * $taxRateBp, 10000);
        }
        $cgst = $sgst = $igst = 0;
        if ($intraState) {
            $cgst = self::divRound($tax, 2);   // half rate
            $sgst = $tax - $cgst;              // guarantees cgst+sgst == tax
        } else {
            $igst = $tax;
        }
        return ['taxable'=>$taxable,'cgst'=>$cgst,'sgst'=>$sgst,'igst'=>$igst,'tax'=>$tax,
                'total'=>$taxable + $tax,'intra'=>$intraState];
    }

    /**
     * Whole document. $lines: list of [qty_milli, unit_price_paise, discount_bp, tax_rate_bp, includes_tax]
     * Place of supply decides intra (CGST+SGST) vs inter (IGST).
     * Round-off: payable rounded to nearest rupee; round_off in [-50, +50] paise.
     */
    public static function document(array $lines, string $sellerState, string $placeOfSupply): array
    {
        if (!isset(self::STATES[$sellerState])) throw new InvalidArgumentException('Unknown seller state');
        if (!isset(self::STATES[$placeOfSupply])) throw new InvalidArgumentException('Unknown place of supply');
        $intra = ($sellerState === $placeOfSupply);
        $out = ['lines'=>[],'taxable'=>0,'cgst'=>0,'sgst'=>0,'igst'=>0,'tax'=>0,'intra'=>$intra];
        foreach ($lines as $l) {
            $r = self::line((int)$l['qty_milli'], (int)$l['unit_price_paise'], (int)($l['discount_bp'] ?? 0),
                            (int)$l['tax_rate_bp'], !empty($l['includes_tax']), $intra);
            $out['lines'][] = $r;
            foreach (['taxable','cgst','sgst','igst','tax'] as $k) $out[$k] += $r[$k];
        }
        $grand = $out['taxable'] + $out['tax'];
        $payable = self::divRound($grand, 100) * 100;
        $out['grand'] = $grand;
        $out['round_off'] = $payable - $grand;
        $out['payable'] = $payable;
        return $out;
    }

    public static function rupeesToPaise(string $s): int
    {
        $s = trim(str_replace([',', '₹', ' '], '', $s));
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $s)) throw new InvalidArgumentException('Invalid amount: ' . $s);
        $neg = str_starts_with($s, '-'); $s = ltrim($s, '-');
        [$r, $p] = array_pad(explode('.', $s), 2, '');
        $v = (int)$r * 100 + (int)str_pad($p, 2, '0');
        return $neg ? -$v : $v;
    }

    public static function fmt(int $paise): string
    {
        $neg = $paise < 0; $paise = abs($paise);
        return ($neg ? '-' : '') . '₹' . number_format(intdiv($paise, 100), 0, '.', ',')
             . '.' . str_pad((string)($paise % 100), 2, '0', STR_PAD_LEFT);
    }
}
