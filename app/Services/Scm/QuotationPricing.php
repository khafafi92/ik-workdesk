<?php

namespace App\Services\Scm;

use Illuminate\Validation\ValidationException;

class QuotationPricing
{
    public static function calculate(array $data, ?int $defaultVatPercent, ?bool $registeredNonPkp): array
    {
        $automatic = $defaultVatPercent !== null;
        $nonPkp = $automatic ? ($registeredNonPkp ?? (bool) ($data['non_pkp'] ?? false)) : null;
        $rate = null;
        if ($automatic) {
            $rate = $defaultVatPercent * 100;
            if (! $nonPkp && array_key_exists('vat_percent', $data)) {
                if (blank($data['vat_percent'])) {
                    throw ValidationException::withMessages(['scm' => __('Isi tarif PPN antara 0 dan 100 persen.')]);
                }
                $rate = Decimal::parse($data['vat_percent']);
            }
            if ($rate < 0 || $rate > 10000) {
                throw ValidationException::withMessages(['scm' => __('Isi tarif PPN antara 0 dan 100 persen.')]);
            }
        }
        $effectiveRate = $nonPkp ? 0 : $rate;
        $extra = Decimal::parse($data['extra'] ?? null);
        $net = 0;
        $tax = 0;
        $lines = [];
        foreach ($data['lines'] as $line) {
            $qty = Decimal::parse($line['quantity'] ?? null, 3);
            $price = Decimal::parse($line['price'] ?? null);
            $gross = Decimal::gross($qty, $price);
            $discount = Decimal::parse($line['discount'] ?? null);
            if ($discount > $gross) {
                throw ValidationException::withMessages(['scm' => __('Diskon nominal tidak boleh melebihi nilai bruto baris.')]);
            }
            $lineNet = $gross - $discount;
            $net = self::add($net, $lineNet);
            $lineTax = $automatic ? Decimal::percentageOf($net, $effectiveRate) - $tax : Decimal::parse($line['tax'] ?? null);
            $tax = self::add($tax, $lineTax);
            $lines[] = ['request_item_id' => $line['request_item_id'], 'description' => trim($line['description'] ?? ''), 'quantity_milli' => $qty,
                'unit' => trim($line['unit'] ?? ''), 'price_minor' => $price, 'discount_minor' => $discount, 'tax_minor' => $lineTax,
                'total_minor' => self::add($lineNet, $lineTax)];
        }
        $net = self::add($net, $extra);
        $totalTax = $automatic ? Decimal::percentageOf($net, $effectiveRate) : $tax;

        return ['lines' => $lines, 'net_minor' => $net, 'tax_minor' => $totalTax, 'header' => [
            'extra_minor' => $extra, 'total_minor' => self::add($net, $totalTax), 'vat_basis_points' => $rate,
            'non_pkp' => $nonPkp, 'extra_tax_minor' => $automatic ? $totalTax - $tax : null,
        ]];
    }

    private static function add(int $a, int $b): int
    {
        if ($b > PHP_INT_MAX - $a) {
            throw ValidationException::withMessages(['scm' => __('Total penawaran melebihi batas penyimpanan.')]);
        }

        return $a + $b;
    }
}
