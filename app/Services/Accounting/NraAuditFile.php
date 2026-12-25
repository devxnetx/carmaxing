<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Money;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;

/**
 * Standardised audit file for an online shop without a cash register (Annex 38 to Наредба Н-18).
 * It goes to the NRA portal between the 1st and the 15th of the next month, signed with a КЕП.
 */
class NraAuditFile
{
    /**
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditNote>  $notes
     */
    public function build(CompanySetting $settings, int $year, int $month, Collection $invoices, Collection $notes): string
    {
        $xml = new DOMDocument('1.0', 'windows-1251');
        $xml->formatOutput = true;
        $audit = $xml->appendChild($xml->createElement('audit'));

        $this->add($audit, 'eik', (string) $settings->company_eik);
        $this->add($audit, 'e_shop_n', (string) $settings->nra_eshop_number);
        $this->add($audit, 'domain_name', parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        $this->add($audit, 'e_shop_type', (string) config('invoicing.nra.eshop_type'));
        $this->add($audit, 'creation_date', now('Europe/Sofia')->format('Y-m-d'));
        $this->add($audit, 'mon', sprintf('%02d', $month));
        $this->add($audit, 'god', (string) $year);

        $orders = $audit->appendChild($xml->createElement('order'));

        foreach ($invoices as $invoice) {
            $this->order($orders, $invoice);
        }

        $this->add($audit, 'r_ord', (string) $notes->count());
        $returns = $audit->appendChild($xml->createElement('rorder'));

        foreach ($notes as $note) {
            $row = $returns->appendChild($xml->createElement('rorderenum'));
            $this->add($row, 'r_ord_n', (string) $note->invoice->order_number);
            $this->add($row, 'r_amount', Money::amount((int) $note->gross_cents));
            $this->add($row, 'r_date', (string) $note->issue_date?->format('Y-m-d'));
            $this->add($row, 'r_paym', (string) config('invoicing.nra.refund_codes.'.$note->invoice->payment_method, 4));
        }

        $this->add($audit, 'r_total', Money::amount((int) $notes->sum('gross_cents')));

        return (string) $xml->saveXML();
    }

    private function order(DOMElement $orders, Invoice $invoice): void
    {
        $xml = $orders->ownerDocument;
        $order = $orders->appendChild($xml->createElement('orderenum'));
        $net = Money::amount((int) $invoice->net_cents);
        $vat = Money::amount((int) $invoice->vat_cents);
        $gross = Money::amount((int) $invoice->gross_cents);
        $card = ! $invoice->isBankTransfer();

        $this->add($order, 'ord_n', (string) $invoice->order_number);
        $this->add($order, 'ord_d', (string) $invoice->tax_event_date?->format('Y-m-d'));
        $this->add($order, 'doc_n', (string) $invoice->number);
        $this->add($order, 'doc_date', (string) $invoice->issue_date?->format('Y-m-d'));

        $line = $order->appendChild($xml->createElement('art'))->appendChild($xml->createElement('artenum'));
        $this->add($line, 'art_name', FiscalDocument::LINE);
        $this->add($line, 'art_quant', '1');
        $this->add($line, 'art_price', $net);
        $this->add($line, 'art_vat_rate', (string) (int) $invoice->vat_rate);
        $this->add($line, 'art_vat', $vat);
        $this->add($line, 'art_sum', $gross);

        $this->add($order, 'ord_total1', $net);
        $this->add($order, 'ord_disc', '0.00');
        $this->add($order, 'ord_vat', $vat);
        $this->add($order, 'ord_total2', $gross);
        $this->add($order, 'paym', (string) config('invoicing.nra.payment_codes.'.$invoice->payment_method, 5));
        $this->add($order, 'pos_n', $card ? (string) ($invoice->seller['pos'] ?? '') : '');
        $this->add($order, 'trans_n', $invoice->transactionReference());
        $this->add($order, 'proc_id', $card ? (string) config('invoicing.nra.processor') : '');
    }

    private function add(DOMElement $parent, string $name, string $value): void
    {
        $parent->appendChild($parent->ownerDocument->createElement($name))
            ->appendChild($parent->ownerDocument->createTextNode($value));
    }
}
