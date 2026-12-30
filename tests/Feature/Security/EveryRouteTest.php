<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Silber\Bouncer\BouncerFacade;

use function Tests\actingInCompany;
use function Tests\otherCompany;

/**
 * Every route a signed-in user can call, called by the owner of one company
 * with the records of another.
 *
 * Two things must hold for all of them: nothing of the other company comes
 * back, and nothing of it changes. A new route is picked up by itself. When it
 * takes a parameter this file does not know, the first test fails until the
 * parameter is named below. When it only answers that the input is invalid,
 * nothing is proven about whose record it was, and the second test fails until
 * the input it needs is added to a body below.
 */

/** A line of a document that names no catalog item. */
const LINE = ['name' => 'Line', 'quantity' => 1, 'price' => 1, 'discount_type' => 'fixed', 'discount' => 0, 'discount_val' => 0, 'tax' => 0, 'total' => 1];

/** Text that only the other company's records contain. */
const VICTIM = 'VictimOnly';

/** Route parameters that name a record of a company, and its table. */
const COMPANY_RECORDS = [
    'bill' => 'bills',
    'category' => 'expense_categories',
    'company_invitation' => 'company_invitations',
    'custom_field' => 'custom_fields',
    'customer' => 'customers',
    'estimate' => 'estimates',
    'exchange_rate_provider' => 'exchange_rate_providers',
    'expense' => 'expenses',
    'invitation' => 'company_invitations',
    'invoice' => 'invoices',
    'item' => 'items',
    'note' => 'notes',
    'payment' => 'customer_payments',
    'payment_method' => 'payment_methods',
    'recurring_invoice' => 'recurring_invoices',
    'recurringCost' => 'recurring_costs',
    'recurringInvoice' => 'recurring_invoices',
    'role' => 'roles',
    'supplier' => 'suppliers',
    'supplierCredit' => 'supplier_credits',
    'supplierPayment' => 'supplier_payments',
    'supplierRefund' => 'supplier_refunds',
    'tax_type' => 'tax_types',
    'unit' => 'units',
];

/** Route parameters that name something else of the other company or its owner. */
const OTHER_RECORDS = ['attachment', 'company', 'connection', 'hash', 'id', 'kind', 'member', 'notification', 'record', 'user'];

/** Route parameters that name nothing a company owns, and why. */
const NOT_COMPANY_RECORDS = [
    'announcement' => 'written by the installation for everybody',
    'backup' => 'belongs to the installation',
    'currency' => 'shared by every company',
    'disk' => 'belongs to the installation',
    'module' => 'belongs to the installation',
    'package' => 'a font of the installation',
    'role_preset' => 'belongs to the installation',
    'slug' => 'a module; its settings are read for the active company',
];

/** @return array<int, RegisteredRoute> */
function staffRoutes(): array
{
    // The company itself is deleted last, everything else needs it.
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RegisteredRoute $route) => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->sortBy(fn (RegisteredRoute $route) => str_ends_with($route->uri(), 'companies/delete'))
        ->values()
        ->all();
}

/**
 * A row with every required column filled in, and the marker in its text when
 * it is one of the other company's.
 *
 * @param  array<string, mixed>  $values
 */
function rowOf(string $table, array $values): int|string
{
    $marker = ($values['company_id'] ?? null) === test()->company->id ? 'Own' : VICTIM;
    $row = [];

    foreach (Schema::getColumns($table) as $column) {
        $name = $column['name'];

        if (array_key_exists($name, $values)) {
            $row[$name] = $values[$name];
        } elseif ($column['auto_increment']) {
            continue;
        } elseif (in_array($name, ['name', 'notes', 'title', 'reference_number', 'description', 'label'], true)) {
            $row[$name] = $marker.' '.$table;
        } elseif (! $column['nullable'] && $column['default'] === null) {
            $row[$name] = match (true) {
                str_contains($column['type_name'], 'date'), str_contains($name, 'date'), str_ends_with($name, '_at') => '2026-01-01',
                str_contains($column['type_name'], 'int'), str_contains($column['type_name'], 'decimal'), str_contains($column['type_name'], 'numeric') => 1,
                default => $marker.' '.$table,
            };
        }
    }

    return DB::table($table)->insertGetId($row);
}

/** @return array<string, string> the column that names the company, by table */
function ownedTables(): array
{
    static $owned = null;

    if ($owned === null) {
        $owned = ['companies' => 'id', 'roles' => 'scope'];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'company_id')) {
                $owned[$table] = 'company_id';
            }
        }
    }

    return $owned;
}

/** @return array<string, mixed> every row of the other company, by table */
function rowsOf(int $companyId): array
{
    $rows = [];

    foreach (ownedTables() as $table => $owner) {
        $rows[$table] = DB::table($table)->where($owner, $companyId)->get()->map(fn ($row) => json_encode($row))->sort()->values()->all();
    }

    return $rows;
}

/**
 * The same input with names and numbers no earlier request has used.
 *
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function unique(array $input, int $request): array
{
    foreach (['name', 'title', 'label', 'key', 'invoice_number', 'estimate_number', 'payment_number'] as $field) {
        $input[$field] = "Sweep-{$request}";
    }

    return ['email' => "sweep{$request}@example.com"] + $input;
}

/** @return array<int, string> records of anybody else that hang from one of the other company's */
function straysOf(int $companyId, array $records): array
{
    $strays = [];

    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        if (! Schema::hasColumn($table, 'company_id')) {
            continue;
        }

        foreach (Schema::getColumnListing($table) as $column) {
            $target = Str::plural(Str::beforeLast($column, '_id'));

            if (str_ends_with($column, '_id') && isset($records[$target])
                && DB::table($table)->where($column, $records[$target])->where(fn ($query) => $query->where('company_id', '<>', $companyId)->orWhereNull('company_id'))->exists()) {
                $strays[] = "{$table}.{$column} of another company points at a record of this one";
            }
        }
    }

    return $strays;
}

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Mail::fake();
    Http::fake();
    test()->withoutMiddleware(ThrottleRequests::class);

    $this->company = Company::first();

    // The other company, with one record of every kind in it.
    [$this->theirs, $this->theirOwner] = otherCompany(VICTIM.' Company');
    $this->theirOwner->forceFill(['name' => VICTIM.' Owner'])->save();

    $common = [
        'company_id' => $this->theirs->id,
        'creator_id' => $this->theirOwner->id,
        'user_id' => $this->theirOwner->id,
        'invited_by' => $this->theirOwner->id,
        'currency_id' => 1,
        'exchange_rate' => 1,
        'scope' => $this->theirs->id,
        'enabled' => true,
        'active' => false,
        'type' => 'GENERAL',
        'transaction_type' => 'SALES',
        'email' => 'victim@example.com',
        'expires_at' => now()->addWeek(),
        'frequency' => '0 0 * * 0',
        'template' => '{}',
        'template_name' => 'invoice1',
        'driver' => 'currency_freak',
        'currencies' => '[]',
        'status' => 'DRAFT',
        'paid_status' => 'UNPAID',
        'model_type' => 'Customer',
    ];
    $kinds = [
        'invoices' => ['type' => 'INVOICE', 'due_amount' => 100, 'total' => 100, 'status' => 'SENT', 'unique_hash' => 'victim-invoice'],
        'estimates' => ['status' => 'SENT', 'unique_hash' => 'victim-estimate', 'template_name' => 'estimate1'],
        'customer_payments' => ['unique_hash' => 'victim-payment'],
        'custom_fields' => ['type' => 'Input', 'slug' => 'CUSTOM_CUSTOMER_VICTIM', 'options' => null],
        'notes' => ['type' => 'Invoice'],
        'recurring_invoices' => ['status' => 'ACTIVE', 'limit_by' => 'NONE'],
        'recurring_costs' => ['status' => 'ACTIVE', 'limit_by' => 'NONE', 'mode' => 'BILL'],
        'company_invitations' => ['status' => 'pending', 'token' => 'victim-token'],
    ];

    $this->records = [];

    // Contacts first, so that the documents can name them.
    foreach (array_unique(['roles', 'customers', 'suppliers', 'expense_categories', ...array_values(COMPANY_RECORDS)]) as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }

        $this->records[$table] = rowOf($table, ($kinds[$table] ?? []) + $common + [
            'role_id' => $this->records['roles'] ?? null,
            'customer_id' => $this->records['customers'] ?? null,
            'supplier_id' => $this->records['suppliers'] ?? null,
            'expense_category_id' => $this->records['expense_categories'] ?? null,
        ]);
    }

    $this->user = User::factory()->create(['role' => 'user']);
    $this->user->companies()->attach($this->company->id);
    $this->company->update(['owner_id' => $this->user->id]);

    // Without the role every route would refuse them, for the wrong reason.
    BouncerFacade::scope()->to($this->company->id);
    BouncerFacade::sync($this->user)->roles(['owner']);
    BouncerFacade::refresh();
});

/** The value of a route parameter that names a record of the other company. */
function theirValue(string $parameter, RegisteredRoute $route): int|string
{
    $records = test()->records;

    if (isset(COMPANY_RECORDS[$parameter])) {
        $field = $route->bindingFieldFor($parameter);

        return $field ? DB::table(COMPANY_RECORDS[$parameter])->where('id', $records[COMPANY_RECORDS[$parameter]])->value($field) : $records[COMPANY_RECORDS[$parameter]];
    }

    return match ($parameter) {
        'company' => test()->theirs->id,
        'member', 'user' => test()->theirOwner->id,
        'hash' => (string) test()->theirs->unique_hash,
        'kind' => 'bills',
        'record' => $records['bills'] ?? 1,
        default => 1,
    };
}

test('every parameter of a staff route is known here', function () {
    $known = [...array_keys(COMPANY_RECORDS), ...OTHER_RECORDS, ...array_keys(NOT_COMPANY_RECORDS)];
    $unknown = collect(staffRoutes())->flatMap(fn (RegisteredRoute $route) => array_map(
        fn (string $name) => in_array($name, $known, true) ? null : "{$name} in {$route->uri()}",
        $route->parameterNames()
    ))->filter()->unique()->values()->all();

    expect($unknown)->toBe([]);
});

test('no filter of a list brings in the records of another company', function () {
    $filters = ['company_id' => $this->theirs->id, 'user_id' => $this->theirOwner->id, 'creator_id' => $this->theirOwner->id, 'search' => VICTIM];

    foreach (COMPANY_RECORDS as $name => $table) {
        $filters[Str::snake($name).'_id'] = $this->records[$table] ?? 1;
    }

    $leaks = [];
    $lists = 0;

    foreach (staffRoutes() as $route) {
        if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true)) {
            continue;
        }

        actingInCompany($this->user, $this->company);
        $response = $this->getJson($route->uri());

        if (! $response->isOk() || ! is_array(json_decode((string) $response->baseResponse->getContent(), true)['data'] ?? null)) {
            continue;
        }

        $lists++;

        // One at a time: together, one filter hides what another lets in.
        foreach ($filters as $name => $value) {
            $response = $this->getJson($route->uri().'?'.http_build_query([$name => $value, 'limit' => 100]));

            if ($response->status() >= 500 || str_contains((string) $response->baseResponse->getContent(), VICTIM)) {
                $leaks[] = "{$route->uri()}?{$name}= ({$response->status()})";
            }
        }
    }

    expect($lists)->toBeGreaterThan(10)->and($leaks)->toBe([]);
});

test('no route shows or changes the records of another company', function () {
    $before = rowsOf($this->theirs->id);
    $theirs = [
        'company_id' => $this->theirs->id,
        'companies' => [['id' => $this->theirs->id, 'role' => 'owner']],
        'users' => [$this->theirOwner->id],
        'user_id' => $this->theirOwner->id,
        'ids' => array_values($this->records),
        'allocations' => [['invoice_id' => $this->records['invoices'], 'amount' => 1]],
        'items' => [['item_id' => $this->records['items'], 'taxes' => [['tax_type_id' => $this->records['tax_types'], 'amount' => 1]]] + LINE],
        'taxes' => [['tax_type_id' => $this->records['tax_types'], 'name' => 'Tax', 'amount' => 1, 'percent' => 1]],
    ];

    foreach (COMPANY_RECORDS as $name => $table) {
        $theirs[Str::snake($name).'_id'] = $this->records[$table] ?? 1;
    }

    $theirs['expense_category_id'] = $this->records['expense_categories'];
    unset($theirs['category_id'], $theirs['id']);

    // The same, but for the record in the address everything is their own.
    $own = ['company_id' => $this->company->id, 'companies' => [['id' => $this->company->id, 'role' => 'owner']]] + array_fill_keys(array_keys($theirs), null);
    $own['customer_id'] = rowOf('customers', ['company_id' => $this->company->id, 'currency_id' => 1, 'name' => 'Own']);
    $own['expense_category_id'] = rowOf('expense_categories', ['company_id' => $this->company->id, 'name' => 'Own']);
    $invoice = rowOf('invoices', ['company_id' => $this->company->id, 'customer_id' => $own['customer_id'], 'currency_id' => 1, 'type' => 'INVOICE', 'status' => 'SENT', 'paid_status' => 'UNPAID', 'template_name' => 'invoice1', 'total' => 100, 'due_amount' => 100]);
    $own['allocations'] = [['invoice_id' => $invoice, 'payment_id' => rowOf('customer_payments', ['company_id' => $this->company->id, 'customer_id' => $own['customer_id'], 'currency_id' => 1, 'amount' => 100, 'exchange_rate' => 1, 'type' => 'PAYMENT']), 'amount' => 1]];

    // Rows are saved as they arrive, so whose they are must not come from them.
    $links = array_filter($theirs, fn (string $field) => str_ends_with($field, '_id') && ! in_array($field, ['item_id', 'tax_type_id'], true), ARRAY_FILTER_USE_KEY);
    $tax = ['tax_type_id' => rowOf('tax_types', ['company_id' => $this->company->id, 'name' => 'Own', 'type' => 'GENERAL', 'transaction_type' => 'SALES']), 'name' => 'Tax', 'amount' => 1, 'percent' => 1] + $links;
    $own['taxes'] = [$tax];
    $own['items'] = [LINE + ['taxes' => [$tax]] + $links];
    $own['billing'] = $own['shipping'] = ['name' => 'Own', 'country_id' => 1] + $links;
    $own = array_filter($own, fn ($value) => $value !== null);

    $valid = [
        'name' => 'Sweep', 'title' => 'Sweep', 'label' => 'Sweep', 'email' => 'sweep@example.com', 'notes' => 'Sweep', 'key' => 'sweep',
        'type' => 'Invoice', 'model_type' => 'Customer', 'order' => 1, 'is_required' => false, 'is_default' => true, 'role' => 'owner',
        'price' => 1, 'percent' => 1, 'calculation_type' => 'percentage', 'currency_id' => 1, 'exchange_rate' => 1, 'amount' => 1,
        'discount' => 0, 'discount_val' => 0, 'sub_total' => 1, 'total' => 1, 'tax' => 0,
        'invoice_date' => '2026-01-01', 'invoice_number' => 'SWEEP-1', 'estimate_date' => '2026-01-01', 'estimate_number' => 'SWEEP-1',
        'payment_date' => '2026-01-01', 'payment_number' => 'SWEEP-1', 'expense_date' => '2026-01-01',
        'starts_at' => '2026-01-01', 'send_automatically' => false, 'frequency' => '0 0 * * 0', 'limit_by' => 'NONE',
        'address' => ['country_id' => 1], 'settings' => ['currency' => 2], 'driver' => 'currency_freak',
        'abilities' => [['ability' => 'view-invoice', 'model' => 'App\Models\Invoice']],
        'from' => 'a@example.com', 'to' => 'b@example.com', 'subject' => 'Sweep', 'body' => 'Sweep', 'paused' => true, 'action' => 'pause',
        'from_date' => '2025-01-01', 'to_date' => '2025-12-31', 'file' => UploadedFile::fake()->create('sweep.pdf', 1, 'application/pdf'),
    ];

    // What the fields of the same name mean differs from one route to the next.
    $specific = [
        'statement/send' => ['type' => 'activity'],
        'credit-note' => ['items' => []],
        'expenses' => ['taxes' => []],
        'recurring-invoices' => ['status' => 'ACTIVE'],
        'estimates' => ['template_name' => 'estimate1', 'status' => 'SENT'],
        '' => ['template_name' => 'invoice1', 'status' => 'SENT'],
    ];

    $queries = [
        [],
        ['search' => VICTIM, 'display_name' => VICTIM, 'limit' => 'all'],
        array_filter($theirs, 'is_scalar') + ['limit' => 'all'],
        ['from_date' => '2025-01-01', 'to_date' => '2025-12-31', 'type' => 'all', 'from' => 'a@example.com', 'to' => 'b@example.com', 'subject' => 'Sweep', 'body' => 'Sweep'],
        ['from_date' => '2025-01-01', 'to_date' => '2025-12-31', 'type' => 'activity'],
    ];
    $leaks = [];
    $accepted = 0;
    $request = 0;

    foreach (staffRoutes() as $route) {
        $uri = $route->uri();
        $foreign = array_diff($route->parameterNames(), array_keys(NOT_COMPANY_RECORDS)) !== [];

        foreach ($route->parameterNames() as $name) {
            $value = isset(NOT_COMPANY_RECORDS[$name]) ? 1 : theirValue($name, $route);
            $uri = preg_replace('/\{'.$name.'(:\w+)?\??\}/', (string) $value, $uri);
        }

        $meaning = collect($specific)->first(fn (array $fields, string $part) => $part === '' || str_contains($uri, $part));

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $statuses = [];

            foreach ($method === 'GET' ? $queries : [$meaning + $theirs + $valid, $meaning + $own + $valid] as $input) {
                actingInCompany($this->user, $this->company);
                $input = $method === 'GET' ? $input : unique($input, ++$request);

                $level = ob_get_level();
                $response = $this->json($method, $method === 'GET' && $input ? $uri.'?'.http_build_query($input) : $uri, $method === 'GET' ? [] : $input);

                while (ob_get_level() > $level) {
                    ob_end_clean();
                }

                $content = (string) $response->baseResponse->getContent();

                $refused = $response->status() >= 400 || str_contains($content, '"success":false');
                $accepted += $refused ? 0 : 1;
                $statuses[] = str_contains($content, 'BadMethodCallException') ? 404 : $response->status();

                if (str_contains($content, VICTIM)) {
                    $leaks[] = "{$method} {$route->uri()} showed a record of the other company: ".Str::excerpt($content, VICTIM, ['radius' => 90]);
                } elseif ($foreign && ! $refused) {
                    $leaks[] = "{$method} {$route->uri()} accepted a record of the other company ({$response->status()})";
                }
            }

            if ($foreign && array_diff($statuses, [422, 500]) === []) {
                $leaks[] = "{$method} {$route->uri()} proves nothing: ".Str::limit($content, 300);
            }

            $after = rowsOf($this->theirs->id);

            if ($after !== $before) {
                $changed = implode(', ', array_keys(array_filter($after, fn ($rows, $table) => $rows !== ($before[$table] ?? null), ARRAY_FILTER_USE_BOTH)));
                $leaks[] = "{$method} {$route->uri()} changed the other company ({$changed})";
                $before = $after;
            }
        }
    }

    // The sweep only means something when their own records do get through.
    expect($accepted)->toBeGreaterThan(100);
    expect(array_values(array_unique([...$leaks, ...straysOf($this->theirs->id, $this->records)])))->toBe([]);
});
