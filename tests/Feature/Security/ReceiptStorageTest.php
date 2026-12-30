<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Purchases\Models\Expense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    Storage::fake('public');
    Storage::fake('local');

    $this->admin = User::where('role', 'super admin')->first();
    $this->expense = Expense::factory()->create(['company_id' => $this->admin->companies()->first()->id]);
});

/** A receipt filed the way it was before receipts moved to the private disk. */
function receiptOnPublicDisk(Expense $expense): string
{
    $media = $expense->addMedia(UploadedFile::fake()->image('receipt.png'))->toMediaCollection('receipts', 'public');
    $media->forceFill(['disk' => 'public', 'conversions_disk' => 'public'])->save();
    $path = $media->getPathRelativeToRoot();

    if (! Storage::disk('public')->exists($path)) {
        Storage::disk('public')->put($path, Storage::disk('local')->get($path));
        Storage::disk('local')->delete($path);
    }

    return $path;
}

test('a new receipt is not stored where anybody can open it', function () {
    $media = $this->expense->addMedia(UploadedFile::fake()->image('receipt.png'))->toMediaCollection('receipts');

    expect($media->disk)->toBe('local');
    Storage::disk('public')->assertMissing($media->getPathRelativeToRoot());
});

test('receipts uploaded earlier move to the private disk and still open', function () {
    $path = receiptOnPublicDisk($this->expense);
    $content = Storage::disk('public')->get($path);

    artisan('media:secure')->assertSuccessful();

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertDirectoryEmpty('/');
    expect(Storage::disk('local')->get($path))->toBe($content);

    // A link opened in the browser names no company, so none is active yet.
    BouncerFacade::scope()->remove();
    actingAs($this->admin, 'web')->get("/reports/expenses/{$this->expense->id}/download-receipt")->assertOk()->assertDownload('receipt.png');

    artisan('media:secure')->expectsOutputToContain('No receipts or bill attachments on the public disk')->assertSuccessful();
});

test('a dry run leaves everything where it is', function () {
    $path = receiptOnPublicDisk($this->expense);

    artisan('media:secure --dry-run')->expectsOutputToContain($path)->assertSuccessful();

    Storage::disk('public')->assertExists($path);
    Storage::disk('local')->assertMissing($path);
    expect($this->expense->fresh()->getFirstMedia('receipts')->disk)->toBe('public');
});

test('a receipt whose file is gone keeps its record', function () {
    Storage::disk('public')->delete(receiptOnPublicDisk($this->expense));

    artisan('media:secure')->expectsOutputToContain('not found on disk: 1')->assertSuccessful();

    expect($this->expense->fresh()->getFirstMedia('receipts')->disk)->toBe('public');
});
