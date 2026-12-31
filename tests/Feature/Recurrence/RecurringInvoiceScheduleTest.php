<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Application\DocumentItemService;
use App\Domains\Sales\Application\RecurringInvoiceService;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\RecurringInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\artisan;

/**
 * Recurring invoices on the shared recurrence runner: dated their scheduled
 * day where the company is, generated and moved on in one transaction.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->companyId = $user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($user, ['*']);

    // Midday in UTC is already the next hour in Skopje (UTC+2 in summer).
    Carbon::setTestNow('2026-06-15 12:00:00');
    CompanySetting::setSettings(['time_zone' => 'Europe/Skopje'], $this->companyId);
});

afterEach(fn () => Carbon::setTestNow());

function scheduledInvoice(int $companyId, array $attributes = []): RecurringInvoice
{
    return RecurringInvoice::factory()->create([
        'company_id' => $companyId,
        'status' => RecurringInvoice::ACTIVE,
        'frequency' => '0 0 * * *',
        'limit_by' => RecurringInvoice::NONE,
        'starts_at' => '2026-06-01 00:00:00',
        ...$attributes,
    ]);
}

test('a schedule that missed runs sends one invoice dated the latest of them', function () {
    // Midnight in Skopje on 13 June, as the scheduler stores it (UTC).
    $schedule = scheduledInvoice($this->companyId, ['next_invoice_at' => '2026-06-12 22:00:00']);

    artisan('recurring-invoices:generate')->assertSuccessful();

    $invoices = Invoice::query()->where('recurring_invoice_id', $schedule->id)->get();

    expect($invoices)->toHaveCount(1)
        ->and($invoices->first()->invoice_date)->toBe('2026-06-15')
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-06-15 22:00:00');
});

test('a failed run keeps its occurrence and is not retried every minute', function () {
    $schedule = scheduledInvoice($this->companyId, ['next_invoice_at' => '2026-06-14 22:00:00']);
    $this->mock(DocumentItemService::class, fn ($mock) => $mock->shouldReceive('createItems')->andThrow(new RuntimeException('Broken template')));

    artisan('recurring-invoices:generate')->assertSuccessful();

    // The invoice written before the failure was rolled back with it.
    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(0)
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-06-14 22:00:00');

    Carbon::setTestNow('2026-06-15 12:30:00');
    expect(app(RecurringInvoiceService::class)->generateDue())->toBe(0);
});

test('the frequency preview works in the company time zone and lists the next runs', function () {
    $this->getJson('/api/v1/recurring-invoice-frequency?frequency=0 0 1 * *&starts_at=2026-06-15')
        ->assertOk()
        ->assertJsonPath('next_invoice_at', '2026-06-30 22:00:00')
        ->assertJsonPath('upcoming', ['2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01']);
});

test('the frequency preview counts from now when the form has no start date yet', function () {
    Carbon::setTestNow('2026-06-15 12:30:00');

    $this->getJson('/api/v1/recurring-invoice-frequency?frequency=0 0 1 * *')
        ->assertOk()
        ->assertJsonPath('upcoming.0', '2026-07-01');
});

test('a frequency the scheduler cannot read is a validation error', function () {
    $this->getJson('/api/v1/recurring-invoice-frequency?frequency=every monday&starts_at=2026-06-15')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('frequency');

    $this->postJson('/api/v1/recurring-invoices', ['frequency' => 'every monday'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('frequency');
});

function recurringInvoicePayload(RecurringInvoice $schedule, array $overrides = []): array
{
    return [
        ...$schedule->only(['customer_id', 'discount_type', 'discount', 'discount_val', 'template_name', 'exchange_rate', 'currency_id']),
        'starts_at' => '2026-06-01',
        'frequency' => $schedule->frequency,
        'limit_by' => 'NONE',
        'status' => 'ACTIVE',
        'send_automatically' => false,
        'items' => [['name' => 'Retainer', 'quantity' => 1, 'price' => 1000, 'discount_type' => 'fixed', 'discount' => 0, 'discount_val' => 0, 'tax' => 0, 'total' => 1000]],
        'taxes' => [],
        'sub_total' => 1000,
        'total' => 1000,
        'tax' => 0,
        ...$overrides,
    ];
}

test('saving a schedule works out its first run in the company time zone', function () {
    $schedule = scheduledInvoice($this->companyId);

    $this->putJson('/api/v1/recurring-invoices/'.$schedule->id, recurringInvoicePayload($schedule, ['starts_at' => '2026-06-20']))
        ->assertSuccessful();

    // Midnight on 21 June in Skopje, not in UTC.
    expect($schedule->fresh()->next_invoice_at)->toBe('2026-06-20 22:00:00');
});

test('a schedule shows its next invoice date as the day where the company is', function () {
    // Midnight on 1 July in Skopje, stored in UTC on the evening of 30 June.
    $schedule = scheduledInvoice($this->companyId, ['next_invoice_at' => '2026-06-30 22:00:00']);
    $unscheduled = scheduledInvoice($this->companyId, ['next_invoice_at' => null]);
    $format = CompanySetting::getSetting('carbon_date_format', $this->companyId);

    $this->getJson('/api/v1/recurring-invoices/'.$schedule->id)
        ->assertSuccessful()
        ->assertJsonPath('data.next_invoice_at', '2026-06-30 22:00:00')
        ->assertJsonPath('data.formatted_next_invoice_at', Carbon::parse('2026-07-01')->translatedFormat($format));

    $this->getJson('/api/v1/recurring-invoices/'.$unscheduled->id)
        ->assertSuccessful()
        ->assertJsonPath('data.formatted_next_invoice_at', null);
});

test('editing a schedule keeps its next run, so the period already billed is not billed again', function () {
    $schedule = scheduledInvoice($this->companyId, ['frequency' => '0 0 1 * *', 'next_invoice_at' => '2026-05-31 22:00:00']);
    artisan('recurring-invoices:generate')->assertSuccessful();
    expect($schedule->fresh()->next_invoice_at)->toBe('2026-06-30 22:00:00');

    $this->putJson('/api/v1/recurring-invoices/'.$schedule->id, recurringInvoicePayload($schedule->fresh(), [
        'items' => [['name' => 'Retainer (fixed typo)', 'quantity' => 1, 'price' => 1000, 'discount_type' => 'fixed', 'discount' => 0, 'discount_val' => 0, 'tax' => 0, 'total' => 1000]],
    ]))->assertSuccessful();
    artisan('recurring-invoices:generate')->assertSuccessful();

    expect($schedule->fresh()->next_invoice_at)->toBe('2026-06-30 22:00:00')
        ->and(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(1);
});

test('changing the frequency counts the next run from now', function () {
    $schedule = scheduledInvoice($this->companyId, ['frequency' => '0 0 1 * *', 'next_invoice_at' => '2026-06-30 22:00:00']);

    $this->putJson('/api/v1/recurring-invoices/'.$schedule->id, recurringInvoicePayload($schedule, ['frequency' => '0 0 * * 1']))
        ->assertSuccessful();

    // The Monday after 15 June, midnight in Skopje.
    expect($schedule->fresh()->next_invoice_at)->toBe('2026-06-21 22:00:00');
});

test('a sub-daily schedule far behind still sends a single invoice', function () {
    $schedule = scheduledInvoice($this->companyId, ['frequency' => '* * * * *', 'next_invoice_at' => '2026-05-15 12:00:00']);

    artisan('recurring-invoices:generate')->assertSuccessful();
    artisan('recurring-invoices:generate')->assertSuccessful();

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(1)
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-06-15 12:01:00');
});

test('a start date is read as that day where the company is', function () {
    CompanySetting::setSettings(['time_zone' => 'America/New_York'], $this->companyId);

    $this->getJson('/api/v1/recurring-invoice-frequency?frequency=0 0 * * *&starts_at=2026-09-30')
        ->assertOk()
        ->assertJsonPath('upcoming.0', '2026-10-01');
});

test('a daily invoice at a time the clocks repeat is sent once that day', function () {
    // 02:30 in Skopje happens twice on 25 October 2026: at 00:30 and 01:30 UTC.
    $schedule = scheduledInvoice($this->companyId, ['frequency' => '30 2 * * *', 'next_invoice_at' => '2026-10-25 00:30:00']);

    Carbon::setTestNow('2026-10-25 00:31:00');
    artisan('recurring-invoices:generate')->assertSuccessful();
    Carbon::setTestNow('2026-10-25 01:31:00');
    artisan('recurring-invoices:generate')->assertSuccessful();

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(1)
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-10-26 01:30:00');
});

test('every 2 weeks previews and generates invoices every 14 days from the start date', function () {
    Carbon::setTestNow('2026-10-24 12:00:00');

    $this->getJson('/api/v1/recurring-invoice-frequency?frequency=@every 14d&starts_at=2026-10-26')
        ->assertOk()
        ->assertJsonPath('next_invoice_at', '2026-11-08 23:00:00')
        ->assertJsonPath('upcoming', ['2026-11-09', '2026-11-23', '2026-12-07', '2026-12-21', '2027-01-04']);

    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 1 * *',
        'starts_at' => '2026-10-26 00:00:00',
        'next_invoice_at' => '2026-10-31 23:00:00',
    ]);

    $this->putJson('/api/v1/recurring-invoices/'.$schedule->id, recurringInvoicePayload($schedule, [
        'frequency' => '@every 14d',
        'starts_at' => '2026-10-26',
    ]))->assertSuccessful();

    expect($schedule->fresh()->next_invoice_at)->toBe('2026-11-08 23:00:00');

    foreach (['2026-11-09', '2026-11-23', '2026-12-07', '2026-12-21', '2027-01-04'] as $expectedDate) {
        Carbon::setTestNow($expectedDate.' 08:00:00');
        artisan('recurring-invoices:generate')->assertSuccessful();
    }

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->orderBy('invoice_date')->pluck('invoice_date')->all())
        ->toBe(['2026-11-09', '2026-11-23', '2026-12-07', '2026-12-21', '2027-01-04']);
});

test('a missed every 2 weeks schedule sends one invoice for the latest 14-day step', function () {
    // Scheduled for 2026-10-26 midnight in Skopje (2026-10-25 23:00 UTC).
    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '@every 14d',
        'starts_at' => '2026-10-12 00:00:00',
        'next_invoice_at' => '2026-10-25 23:00:00',
    ]);

    Carbon::setTestNow('2026-11-30 12:00:00');
    artisan('recurring-invoices:generate')->assertSuccessful();

    $invoices = Invoice::query()->where('recurring_invoice_id', $schedule->id)->get();

    expect($invoices)->toHaveCount(1)
        ->and($invoices->first()->invoice_date)->toBe('2026-11-23')
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-12-06 23:00:00');
});

test('resuming a paused every 2 weeks schedule keeps today without losing a day', function () {
    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '@every 14d',
        'status' => RecurringInvoice::ON_HOLD,
        'next_invoice_at' => '2026-05-01 22:00:00',
    ]);

    $this->postJson('/api/v1/recurring-invoices/'.$schedule->id.'/actions', ['action' => 'resume'])
        ->assertSuccessful()
        ->assertJsonPath('data.next_invoice_at', '2026-06-14 22:00:00');

    artisan('recurring-invoices:generate')->assertSuccessful();

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole()->invoice_date)->toBe('2026-06-15')
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-06-28 22:00:00');
});

test('changing a started schedule to every 2 weeks keeps it on the days its preview shows', function () {
    // Today is 15 June; the 14-day steps from 20 May fall on 3 and 17 June.
    $preview = $this->getJson('/api/v1/recurring-invoice-frequency?frequency=@every 14d&starts_at=2026-05-20')
        ->assertOk()
        ->assertJsonPath('upcoming', ['2026-06-03', '2026-06-17', '2026-07-01', '2026-07-15', '2026-07-29'])
        ->json('upcoming');

    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 1 * *',
        'starts_at' => '2026-05-20 00:00:00',
        'next_invoice_at' => '2026-06-30 22:00:00',
    ]);

    $this->putJson('/api/v1/recurring-invoices/'.$schedule->id, recurringInvoicePayload($schedule, [
        'frequency' => '@every 14d',
        'starts_at' => '2026-05-20',
    ]))->assertSuccessful();

    // Midnight on 17 June in Skopje, not 14 days from today.
    expect($schedule->fresh()->next_invoice_at)->toBe('2026-06-16 22:00:00');

    foreach (['2026-06-17', '2026-07-01'] as $day) {
        Carbon::setTestNow($day.' 08:00:00');
        artisan('recurring-invoices:generate')->assertSuccessful();
    }

    $dates = Invoice::query()->where('recurring_invoice_id', $schedule->id)->orderBy('invoice_date')->pluck('invoice_date')->all();

    expect($dates)->toBe(['2026-06-17', '2026-07-01'])
        ->and(array_diff($dates, $preview))->toBe([]);
});

test('resuming a paused every 2 weeks schedule picks up on its 14-day steps', function () {
    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '@every 14d',
        'starts_at' => '2026-06-03 00:00:00',
        'status' => RecurringInvoice::ON_HOLD,
        'next_invoice_at' => '2026-06-02 22:00:00',
    ]);

    // Today is 15 June: the next step after 3 June is 17 June, not today.
    $this->postJson('/api/v1/recurring-invoices/'.$schedule->id.'/actions', ['action' => 'resume'])
        ->assertSuccessful()
        ->assertJsonPath('data.next_invoice_at', '2026-06-16 22:00:00');
});

test('the interval frequency migration converts the old presets and moves their next runs onto the interval', function () {
    // The old presets ran on the 29th (every 2 weeks) and at 05:00 on the 16th (every 15 days).
    $biweeklyInvoice = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 */14 * *',
        'starts_at' => '2026-05-20 00:00:00',
        'next_invoice_at' => '2026-06-28 22:00:00',
    ]);
    $fifteenDayInvoice = scheduledInvoice($this->companyId, [
        'frequency' => '0 5 */15 * *',
        'starts_at' => '2026-06-01 00:00:00',
        'next_invoice_at' => '2026-06-16 03:00:00',
    ]);
    // Starts on 20 June, after today: like a new schedule, one interval after its start date.
    $upcomingInvoice = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 */14 * *',
        'starts_at' => '2026-06-20 00:00:00',
        'next_invoice_at' => '2026-06-28 22:00:00',
    ]);
    $unscheduledInvoice = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 */14 * *',
        'status' => RecurringInvoice::COMPLETED,
        'next_invoice_at' => null,
    ]);
    $monthlyInvoice = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 1 * *',
        'next_invoice_at' => '2026-06-30 22:00:00',
    ]);

    $migration = require base_path('database/migrations/2026_12_05_103204_convert_interval_recurrence_frequencies.php');
    $migration->up();

    // Running schedules: the first 14- or 15-day step from the start date on or after the old next run, never sooner.
    expect($biweeklyInvoice->fresh()->only('frequency', 'next_invoice_at'))->toBe(['frequency' => '@every 14d', 'next_invoice_at' => '2026-06-30 22:00:00'])
        ->and($fifteenDayInvoice->fresh()->only('frequency', 'next_invoice_at'))->toBe(['frequency' => '@every 15d', 'next_invoice_at' => '2026-06-30 22:00:00'])
        ->and($upcomingInvoice->fresh()->only('frequency', 'next_invoice_at'))->toBe(['frequency' => '@every 14d', 'next_invoice_at' => '2026-07-03 22:00:00'])
        ->and($unscheduledInvoice->fresh()->only('frequency', 'next_invoice_at'))->toBe(['frequency' => '@every 14d', 'next_invoice_at' => null])
        ->and($monthlyInvoice->fresh()->only('frequency', 'next_invoice_at'))->toBe(['frequency' => '0 0 1 * *', 'next_invoice_at' => '2026-06-30 22:00:00']);

    $migration->down();

    expect($biweeklyInvoice->fresh()->frequency)->toBe('0 0 */14 * *')
        ->and($fifteenDayInvoice->fresh()->frequency)->toBe('0 5 */15 * *')
        ->and($monthlyInvoice->fresh()->frequency)->toBe('0 0 1 * *');
});

test('recurring invoices fill next-month placeholders from each scheduled invoice date', function () {
    // A late job in January still generates the December occurrence.
    Carbon::setTestNow('2027-01-03 12:00:00');
    CompanySetting::setSettings(['language' => 'fr'], $this->companyId);
    $notes = '<p>Service : {{NEXT_MONTH_NAME}} {{NEXT_MONTH_YEAR}}.</p>';
    $itemName = 'Hébergement {{NEXT_MONTH_NAME}} {{NEXT_MONTH_YEAR}}';
    $description = 'Période {{NEXT_MONTH_NAME}} — {{UNKNOWN}}';
    $schedule = scheduledInvoice($this->companyId, [
        'frequency' => '0 0 31 * *',
        'next_invoice_at' => '2026-12-30 23:00:00',
        'notes' => $notes,
    ]);
    $line = recurringInvoicePayload($schedule)['items'][0];
    app(DocumentItemService::class)->createItems($schedule, [[
        ...$line,
        'name' => $itemName,
        'description' => $description,
    ]]);

    artisan('recurring-invoices:generate')->assertSuccessful();

    $december = Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole();
    expect($december->invoice_date)->toBe('2026-12-31')
        ->and($december->notes)->toBe('<p>Service : janvier 2027.</p>')
        ->and($december->getNotes())->toContain('Service : janvier 2027.')
        ->and($december->items->sole()->name)->toBe('Hébergement janvier 2027')
        ->and($december->items->sole()->description)->toBe('Période janvier — {{UNKNOWN}}');

    Carbon::setTestNow('2027-01-31 12:00:00');
    artisan('recurring-invoices:generate')->assertSuccessful();

    $january = Invoice::query()->where('recurring_invoice_id', $schedule->id)
        ->whereDate('invoice_date', '2027-01-31')->sole();
    expect($january->items->sole()->name)->toBe('Hébergement février 2027')
        ->and($december->fresh()->notes)->toBe('<p>Service : janvier 2027.</p>')
        ->and($schedule->fresh()->notes)->toBe($notes)
        ->and($schedule->fresh()->items->sole()->name)->toBe($itemName)
        ->and($schedule->fresh()->items->sole()->description)->toBe($description);
});

test('a manually generated recurring invoice uses the local date and keeps nullable text', function () {
    // It is already 1 September in Skopje.
    Carbon::setTestNow('2026-08-31 22:30:00');
    $schedule = scheduledInvoice($this->companyId, ['notes' => null]);
    $line = recurringInvoicePayload($schedule)['items'][0];
    app(DocumentItemService::class)->createItems($schedule, [[
        ...$line,
        'name' => 'Hosting {{NEXT_MONTH_NAME}} {{NEXT_MONTH_YEAR}}',
        'description' => null,
    ]]);

    app(RecurringInvoiceService::class)->generateInvoice($schedule);

    $invoice = Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole();
    expect($invoice->invoice_date)->toBe('2026-09-01')
        ->and($invoice->items->sole()->name)->toBe('Hosting October 2026')
        ->and($invoice->items->sole()->description)->toBeNull()
        ->and($invoice->notes)->toBeNull();
});
