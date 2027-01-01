<?php

use App\Platform\Mcp\Models\McpConnection;
use App\Platform\Mcp\Tools\Purchases\ListSuppliersTool;
use Tests\Support\McpTesting;

test('a read connection lists supplier details without contact data', function () {
    purchaseFixtures($this);
    McpTesting::actAs($this->user, $this->companyId, McpConnection::ACCESS_READ);

    $result = McpTesting::call($this->user, ListSuppliersTool::class);

    expect($result['suppliers'])->toBe([[
        'id' => $this->supplier->id,
        'name' => 'Acme supplier',
        'enabled' => true,
        'currency_id' => $this->currencyId,
        'payment_terms' => 30,
    ]]);
});
