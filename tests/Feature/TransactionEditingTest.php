<?php

use App\Enums\StockTransactionType;
use App\Models\Employee;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inventory.transaction_editing' => true]);

    $this->seed(DatabaseSeeder::class);
    $this->secretary = User::query()->where('email', 'sekretaris@inventarisinvesta.test')->firstOrFail();
    $this->calendar = Item::query()->where('code', 'INVESTA-PLK-2026-PRM-KAL-001')->firstOrFail();
    $this->otherItem = Item::query()->whereKeyNot($this->calendar->id)->where('current_stock', '>', 0)->firstOrFail();
    $this->employee = Employee::query()->where('name', 'Budi Santoso')->firstOrFail();

    $this->recordOutgoing = fn (int $quantity): StockTransaction => app(StockLedger::class)->record(
        StockTransactionType::Keluar,
        ['transacted_on' => now()->toDateString(), 'employee_id' => $this->employee->id, 'purpose' => 'Hampers klien', 'pic_name' => 'Ayu Lestari'],
        [['item_id' => $this->calendar->id, 'quantity' => $quantity]],
        $this->secretary,
    );
});

test('the edit form is prefilled and counts the taken stock as available again', function () {
    $transaction = ($this->recordOutgoing)(30);

    $this->actingAs($this->secretary)
        ->get(route('transactions.outgoing.edit', $transaction->number))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('transactions/create')
            ->where('type', 'keluar')
            ->where('editing.number', $transaction->number)
            ->where('editing.employee_id', $this->employee->id)
            ->where('editing.lines.0.quantity', 30)
            ->where('items', fn ($items) => collect($items)->firstWhere('id', $this->calendar->id)['current_stock'] === 78)
        );
});

test('editing an outgoing transaction replaces its lines and recalculates stock', function () {
    $transaction = ($this->recordOutgoing)(30);

    $this->actingAs($this->secretary)
        ->put(route('transactions.outgoing.update', $transaction->number), [
            'pic_name' => 'Ayu Lestari',
            'transacted_on' => now()->toDateString(),
            'employee_id' => $this->employee->id,
            'purpose' => 'Hampers klien VIP',
            'lines' => [
                ['item_id' => $this->calendar->id, 'quantity' => 10],
                ['item_id' => $this->otherItem->id, 'quantity' => 1],
            ],
        ])
        ->assertRedirect(route('transactions.index'))
        ->assertInertiaFlash('toast.type', 'success');

    $transaction->refresh();

    expect($this->calendar->refresh()->current_stock)->toBe(68)
        ->and($transaction->purpose)->toBe('Hampers klien VIP')
        ->and($transaction->lines()->count())->toBe(2)
        ->and(StockTransaction::query()->where('number', $transaction->number)->count())->toBe(1);
});

test('an edit that would make stock negative is rejected and changes nothing', function () {
    $transaction = ($this->recordOutgoing)(30);

    $this->actingAs($this->secretary)
        ->put(route('transactions.outgoing.update', $transaction->number), [
            'pic_name' => 'Ayu Lestari',
            'transacted_on' => now()->toDateString(),
            'employee_id' => $this->employee->id,
            'purpose' => 'Hampers klien',
            'lines' => [['item_id' => $this->calendar->id, 'quantity' => 79]],
        ])
        ->assertSessionHasErrors('lines.0.quantity');

    expect($this->calendar->refresh()->current_stock)->toBe(48)
        ->and($transaction->lines()->sole()->quantity)->toBe(-30);
});

test('editing an incoming transaction keeps its receipt when no new photo is chosen', function () {
    Storage::fake('local');

    $this->actingAs($this->secretary)->post(route('transactions.incoming.store'), [
        'transacted_on' => now()->toDateString(),
        'purchased_on' => now()->toDateString(),
        'supplier_name' => 'CV Cetak Prima',
        'pic_name' => 'Ayu Lestari',
        'receipt' => UploadedFile::fake()->image('nota.jpg'),
        'lines' => [['item_id' => $this->calendar->id, 'quantity' => 22, 'unit_price' => 7000]],
    ]);

    $transaction = StockTransaction::query()->latest('id')->firstOrFail();

    $this->actingAs($this->secretary)
        ->put(route('transactions.incoming.update', $transaction->number), [
            'transacted_on' => now()->toDateString(),
            'purchased_on' => now()->toDateString(),
            'supplier_name' => 'CV Cetak Prima',
            'pic_name' => 'Ayu Lestari',
            'lines' => [['item_id' => $this->calendar->id, 'quantity' => 2, 'unit_price' => 7000]],
        ])
        ->assertRedirect(route('transactions.index'));

    expect($this->calendar->refresh()->current_stock)->toBe(80)
        ->and($transaction->refresh()->receipt_path)->not->toBeNull();

    Storage::disk('local')->assertExists($transaction->receipt_path);
});

test('transactions cannot be edited once editing is switched off', function () {
    config(['inventory.transaction_editing' => false]);
    $transaction = ($this->recordOutgoing)(30);

    $this->actingAs($this->secretary)
        ->get(route('transactions.outgoing.edit', $transaction->number))
        ->assertForbidden();

    $this->actingAs($this->secretary)
        ->get(route('transactions.index'))
        ->assertInertia(fn (Assert $page) => $page->where('transactions.0.edit_url', null));
});

test('cancelled transactions cannot be edited', function () {
    $transaction = ($this->recordOutgoing)(30);
    app(StockLedger::class)->cancel($transaction, 'Salah input');

    $this->actingAs($this->secretary)
        ->get(route('transactions.outgoing.edit', $transaction->number))
        ->assertForbidden();
});

test('a transaction is only edited through the form of its own type', function () {
    $transaction = ($this->recordOutgoing)(30);

    $this->actingAs($this->secretary)
        ->get(route('transactions.incoming.edit', $transaction->number))
        ->assertNotFound();
});
