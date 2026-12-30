<?php

namespace App\Http\Controllers\V1\Admin\Estimate;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\CompanySetting;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Services\SerialNumberFormatter;
use App\Support\MoneyConversion;
use App\Support\PublicToken;
use App\Support\RequestRows;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class ConvertEstimateController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * @return Response
     */
    public function __invoke(Request $request, Estimate $estimate, Invoice $invoice)
    {
        // Authorize access to the source estimate (tenant isolation) in addition
        // to the ability to create an invoice — otherwise any estimate id from
        // another company could be converted and disclosed.
        $this->authorize('view', $estimate);
        $this->authorize('create', Invoice::class);

        $estimate->load(['items', 'items.taxes', 'customer', 'taxes']);

        $invoice_date = Carbon::now();
        $due_date = null;

        $dueDateEnabled = CompanySetting::getSetting(
            'invoice_set_due_date_automatically',
            $request->header('company')
        );

        if ($dueDateEnabled === 'YES') {
            $dueDateDays = intval(CompanySetting::getSetting(
                'invoice_due_date_days',
                $request->header('company')
            ));
            $due_date = Carbon::now()->addDays($dueDateDays)->format('Y-m-d');
        }

        $serial = (new SerialNumberFormatter)
            ->setModel($invoice)
            ->setCompany($estimate->company_id)
            ->setCustomer($estimate->customer_id)
            ->setNextNumbers();

        $templateName = $estimate->getInvoiceTemplateName();

        $exchange_rate = $estimate->exchange_rate;

        $invoice = Invoice::create([
            'creator_id' => Auth::id(),
            'invoice_date' => $invoice_date->format('Y-m-d'),
            'due_date' => $due_date,
            'invoice_number' => $serial->getNextNumber(),
            'sequence_number' => $serial->nextSequenceNumber,
            'customer_sequence_number' => $serial->nextCustomerSequenceNumber,
            'reference_number' => $serial->getNextNumber(),
            'customer_id' => $estimate->customer_id,
            'company_id' => $request->header('company'),
            'template_name' => $templateName,
            'status' => Invoice::STATUS_DRAFT,
            'paid_status' => Invoice::STATUS_UNPAID,
            'sub_total' => $estimate->sub_total,
            'discount' => $estimate->discount,
            'discount_type' => $estimate->discount_type,
            'discount_val' => $estimate->discount_val,
            'total' => $estimate->total,
            'due_amount' => $estimate->total,
            'tax_per_item' => $estimate->tax_per_item,
            'discount_per_item' => $estimate->discount_per_item,
            'tax' => $estimate->tax,
            'notes' => $estimate->notes,
            'exchange_rate' => $exchange_rate,
            'base_discount_val' => MoneyConversion::toBaseMinor($estimate->discount_val, $exchange_rate),
            'base_sub_total' => MoneyConversion::toBaseMinor($estimate->sub_total, $exchange_rate),
            'base_total' => MoneyConversion::toBaseMinor($estimate->total, $exchange_rate),
            'base_due_amount' => MoneyConversion::toBaseMinor($estimate->total, $exchange_rate),
            'base_tax' => MoneyConversion::toBaseMinor($estimate->tax, $exchange_rate),
            'currency_id' => $estimate->currency_id,
            'sales_tax_type' => $estimate->sales_tax_type,
            'sales_tax_address_type' => $estimate->sales_tax_address_type,
        ]);

        $invoice->unique_hash = PublicToken::make();
        $invoice->save();
        $invoiceItems = $estimate->items->toArray();

        foreach ($invoiceItems as $invoiceItem) {
            $invoiceItem['company_id'] = $request->header('company');
            $invoiceItem['name'] = $invoiceItem['name'];
            $invoiceItem['exchange_rate'] = $exchange_rate;
            $invoiceItem['base_price'] = MoneyConversion::toBaseMinor($invoiceItem['price'], $exchange_rate);
            $invoiceItem['base_discount_val'] = MoneyConversion::toBaseMinor($invoiceItem['discount_val'], $exchange_rate);
            $invoiceItem['base_tax'] = MoneyConversion::toBaseMinor($invoiceItem['tax'], $exchange_rate);
            $invoiceItem['base_total'] = MoneyConversion::toBaseMinor($invoiceItem['total'], $exchange_rate);

            $item = $invoice->items()->create(RequestRows::item($invoiceItem));

            if (array_key_exists('taxes', $invoiceItem) && $invoiceItem['taxes']) {
                foreach ($invoiceItem['taxes'] as $tax) {
                    $tax['company_id'] = $request->header('company');
                    $tax['exchange_rate'] = $exchange_rate;
                    $tax['base_amount'] = MoneyConversion::toBaseMinor($tax['amount'], $exchange_rate);

                    if ($tax['amount']) {
                        $item->taxes()->create(RequestRows::tax($tax));
                    }
                }
            }
        }

        if ($estimate->taxes) {
            foreach ($estimate->taxes->toArray() as $tax) {
                $tax['company_id'] = $request->header('company');
                $tax['exchange_rate'] = $exchange_rate;
                $tax['base_amount'] = MoneyConversion::toBaseMinor($tax['amount'], $exchange_rate);
                $tax['currency_id'] = $estimate->currency_id;

                $invoice->taxes()->create(RequestRows::tax($tax));
            }
        }

        $estimate->checkForEstimateConvertAction();

        $invoice = Invoice::find($invoice->id);

        return new InvoiceResource($invoice);
    }
}
