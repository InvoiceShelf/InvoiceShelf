<?php

test('the invoice form sends every recurring setting it shows', function () {
    $card = file_get_contents(base_path('resources/scripts/features/company/invoices/components/RecurringFields.vue'));
    $form = file_get_contents(base_path('resources/scripts/features/company/invoices/views/InvoiceCreateView.vue'));

    preg_match_all('/v-model(?::[\w-]+)?="recurringInvoiceStore\.newRecurringInvoice\.(\w+)"/', $card, $shown);
    preg_match('/const recurringData = [\s\S]*?let response/', $form, $payload);
    preg_match_all('/^\s*(\w+): recurringData\.\1\b/m', $payload[0] ?? '', $sent);

    // submitForm() builds the recurring request field by field, so a setting
    // the card shows but the request leaves out is never saved.
    expect($shown[1])->toContain('send_automatically', 'notify_creator')
        ->and($sent[1])->toContain(...array_unique($shown[1]));
});
