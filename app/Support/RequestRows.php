<?php

namespace App\Support;

use Illuminate\Support\Arr;

/**
 * What a line item, a tax or an address may carry when it is written.
 *
 * The rows of a document arrive as nested arrays and are saved as they are, so
 * everything that decides whose row it is has to stay out of them: the document
 * it hangs from is set by the relation, the company by the caller.
 */
class RequestRows
{
    private const ITEM = [
        'item_id',
        'name',
        'description',
        'unit_name',
        'price',
        'quantity',
        'discount_type',
        'discount',
        'discount_val',
        'tax',
        'total',
        // Written by the caller, never taken from the request.
        'company_id',
        'exchange_rate',
        'base_price',
        'base_discount_val',
        'base_tax',
        'base_total',
    ];

    private const TAX = [
        'tax_type_id',
        'name',
        'amount',
        'percent',
        'compound_tax',
        'calculation_type',
        'fixed_amount',
        // Written by the caller, never taken from the request.
        'company_id',
        'exchange_rate',
        'base_amount',
        'currency_id',
    ];

    private const ADDRESS = [
        'name',
        'address_street_1',
        'address_street_2',
        'city',
        'state',
        'country_id',
        'zip',
        'phone',
        'fax',
    ];

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function item(array $row): array
    {
        return Arr::only($row, self::ITEM);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function tax(array $row): array
    {
        return Arr::only($row, self::TAX);
    }

    /**
     * @return array<string, mixed>
     */
    public static function address(mixed $address): array
    {
        return is_array($address) ? Arr::only($address, self::ADDRESS) : [];
    }
}
