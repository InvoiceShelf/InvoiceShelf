# Generic SDK host contracts

This document records the host implementations for the proposed Module API
1.8 contracts.

## Backend adapters

The host bindings are registered in
`App\\Platform\\Modules\\ModuleServiceProvider`.

| SDK contract | Host adapter | Host behavior |
| --- | --- | --- |
| `DocumentReader` | `EloquentDocumentReader` | Reads invoice and estimate snapshots by company, batches IDs, and searches with a bounded result limit. |
| `DocumentWriter` | `HostDocumentWriter` | Creates invoices and estimates through the existing domain services. |
| `DocumentDelivery` | `HostDocumentDelivery` | Sends invoices and estimates through the existing mail services. |
| `AssetUrlResolver` | `ModuleAssetUrlResolver` | Resolves absolute URLs for module scripts, styles, and API paths. |
| `FinancialDataReader` | `EloquentFinancialDataReader` | Returns invoice, customer balance, expense, payable, and supplier balance aggregates grouped by currency. |

Document reads include the company ID and return SDK `DocumentSnapshot` data.
Money is represented in integer minor units. Financial aggregate rows retain
their currency codes.

## Lifecycle events

- `InvoiceBalanceService` dispatches `DocumentBalanceChanged` after the balance
  transaction commits.
- `PaymentService` dispatches `PaymentChanged` after payment creation, update,
  and deletion.

## Frontend list extensions

`resources/scripts/extensions/runtime.ts` registers entity list views, row
metadata, columns, and filters. `InvoiceIndexView.vue` renders contributed
invoice views and row metadata.

Column and filter declarations are registered by the frontend runtime, but no
host list currently renders those contributions or applies their filters to
server queries.

## SDK compatibility

The host is pinned to SDK 3.7.0. Bindings for the proposed backend contracts are
guarded until those interfaces are available from the installed SDK package.
The proposed contract types currently have source definitions in the editable
SDK checkout; they are not yet present under `vendor/invoiceshelf/modules`.
