<?php

namespace App\Platform\Mcp\Tools\Purchases;

use App\Domains\Purchases\Models\Supplier;
use App\Platform\Mcp\McpContext;
use App\Platform\Mcp\Tools\Concerns\Paginates;
use App\Platform\Mcp\Tools\McpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_suppliers')]
#[Title('List suppliers')]
#[Description('List suppliers in the connected company by name, including status, currency ID and payment terms in days.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ListSuppliersTool extends McpTool
{
    use Paginates;

    protected function ability(McpContext $context): ?array
    {
        return ['viewAny', Supplier::class];
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->pageSchema($schema);
    }

    public function handle(Request $request, McpContext $context): ResponseFactory
    {
        $query = Supplier::query()
            ->forCompany($context->company->id)
            ->orderBy('name')
            ->orderBy('id');

        $page = $this->page($query, $request, fn (Supplier $supplier) => [
            'id' => (int) $supplier->id,
            'name' => $supplier->name,
            'enabled' => $supplier->enabled,
            'currency_id' => (int) $supplier->currency_id,
            'payment_terms' => $supplier->payment_terms,
        ]);

        return Response::structured(['suppliers' => $page['rows'], 'page' => $page['page'], 'has_more' => $page['has_more']]);
    }
}
