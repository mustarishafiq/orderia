<?php

namespace App\Support\Invoice;

use App\Models\Invoice;
use Illuminate\Support\Str;

/** Dokumen UBL 2.1 dalam JSON, versi 1.0 LHDN (tanpa tandatangan digital). */
class Ubl
{
    public static function json(Invoice $i): string
    {
        $at = $i->issued_at->copy()->utc();
        $lines = $i->data['lines'];
        $sum = array_sum(array_column($lines, 'sum'));
        $doc = array_filter([
            'ID' => self::v($i->number),
            'IssueDate' => self::v($at->format('Y-m-d')),
            'IssueTime' => self::v($at->format('H:i:s\Z')),
            'InvoiceTypeCode' => self::v(Invoice::KINDS[$i->kind][0], ['listVersionID' => '1.0']),
            'DocumentCurrencyCode' => self::v('MYR'),
            'TaxCurrencyCode' => self::v('MYR'),
            'BillingReference' => $i->parent ? [['InvoiceDocumentReference' => [['ID' => self::v($i->parent->number), 'UUID' => self::v($i->parent->uuid)]]]] : null,
            'AccountingSupplierParty' => [['Party' => [self::party($i->data['seller'], true)]]],
            'AccountingCustomerParty' => [['Party' => [self::party($i->data['buyer'], false)]]],
            'PaymentMeans' => $i->pay ? [['PaymentMeansCode' => self::v($i->pay)]] : null,
            'AllowanceCharge' => $i->discount ? [['ChargeIndicator' => self::v(false), 'AllowanceChargeReason' => self::v('Discount'), 'Amount' => self::rm($i->discount)]] : null,
            'TaxTotal' => self::tax($sum - $i->discount),
            'LegalMonetaryTotal' => [[
                'LineExtensionAmount' => self::rm($sum), 'TaxExclusiveAmount' => self::rm($sum - $i->discount), 'TaxInclusiveAmount' => self::rm($sum - $i->discount),
                'AllowanceTotalAmount' => self::rm($i->discount), 'ChargeTotalAmount' => self::rm(0), 'PayableRoundingAmount' => self::rm(0), 'PayableAmount' => self::rm($sum - $i->discount),
            ]],
            'InvoiceLine' => array_map(fn ($l, $n) => [
                'ID' => self::v((string) ($n + 1)), 'InvoicedQuantity' => self::v($l['qty'], ['unitCode' => 'C62']), 'LineExtensionAmount' => self::rm($l['sum']),
                'TaxTotal' => self::tax($l['sum']),
                'Item' => [['CommodityClassification' => [['ItemClassificationCode' => self::v($l['code'], ['listID' => 'CLASS'])]], 'Description' => self::v(Str::limit($l['text'], 297)), 'OriginCountry' => [['IdentificationCode' => self::v('MYS')]]]],
                'Price' => [['PriceAmount' => self::rm($l['price'])]], 'ItemPriceExtension' => [['Amount' => self::rm($l['sum'])]],
            ], $lines, array_keys($lines)),
        ], fn ($v) => $v !== null);
        $ns = 'urn:oasis:names:specification:ubl:schema:xsd:';

        return json_encode(['_D' => $ns.'Invoice-2', '_A' => $ns.'CommonAggregateComponents-2', '_B' => $ns.'CommonBasicComponents-2', 'Invoice' => [$doc]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Orderia belum mengira cukai jualan, jadi semua baris ialah "tidak berkenaan" (06). */
    private static function tax(int $sen): array
    {
        return [['TaxAmount' => self::rm(0), 'TaxSubtotal' => [['TaxableAmount' => self::rm($sen), 'TaxAmount' => self::rm(0), 'TaxCategory' => [['ID' => self::v('06'), 'TaxScheme' => [['ID' => self::v('OTH', ['schemeID' => 'UN/ECE 5153', 'schemeAgencyID' => '6'])]]]]]]]];
    }

    private static function party(array $p, bool $seller): array
    {
        $ids = [['TIN', $p['tin']], [$p['id_type'], $p['id_no']], ['SST', $p['sst'] ?: 'NA']];
        $seller && $ids[] = ['TTX', 'NA'];
        // Tiga baris alamat, setiap satu paling panjang 150 huruf.
        $a = array_slice(explode("\n", wordwrap($p['address'], 150, "\n", true)), 0, 3) + ['', '', ''];

        return array_filter([
            'IndustryClassificationCode' => $seller ? self::v($p['msic'], ['name' => $p['activity']]) : null,
            'PartyIdentification' => array_map(fn ($x) => ['ID' => self::v($x[1], ['schemeID' => $x[0]])], $ids),
            'PostalAddress' => [['CityName' => self::v($p['city']), 'PostalZone' => self::v($p['postcode']), 'CountrySubentityCode' => self::v(self::state($p['state'])),
                'AddressLine' => array_map(fn ($l) => ['Line' => self::v($l)], $a), 'Country' => [['IdentificationCode' => self::v('MYS', ['listID' => 'ISO3166-1', 'listAgencyID' => '6'])]]]],
            'PartyLegalEntity' => [['RegistrationName' => self::v($p['name'])]],
            'Contact' => [array_filter(['Telephone' => self::v($p['phone'] === 'NA' ? 'NA' : '+'.$p['phone']), 'ElectronicMail' => ($p['email'] ?? '') !== '' ? self::v($p['email']) : null])],
        ]);
    }

    /** Kod negeri LHDN sama dengan ISO 3166-2 tanpa "MY-". 17 bermaksud tidak berkenaan. */
    private static function state(string $name): string
    {
        return substr(config('orderia.state_codes')[$name] ?? 'MY-17', 3);
    }

    private static function v(mixed $v, array $x = []): array
    {
        return [['_' => $v] + $x];
    }

    private static function rm(int $sen): array
    {
        return self::v($sen / 100, ['currencyID' => 'MYR']);
    }
}
