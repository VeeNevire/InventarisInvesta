<?php

namespace App\Http\Controllers;

use App\Enums\StockTransactionType;
use App\Http\Requests\StoreOutgoingTransactionRequest;
use App\Models\Division;
use App\Models\Employee;
use App\Models\StockTransaction;
use App\Models\StockTransactionLine;
use App\Services\StockLedger;
use App\Support\TransactionFormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OutgoingTransactionController extends Controller
{
    public function create(Request $request, TransactionFormOptions $options): Response
    {
        return Inertia::render('transactions/create', [
            ...$this->formProps(),
            'items' => $options->items(),
            'pics' => $options->pics(),
            'preselectedItem' => $request->string('barang')->value() ?: null,
            'editing' => null,
        ]);
    }

    /**
     * Form prefilled with a recorded outgoing transaction, to fix a data entry mistake.
     */
    public function edit(StockTransaction $transaction, TransactionFormOptions $options): Response
    {
        abort_unless($transaction->type === StockTransactionType::Keluar, 404);

        $transaction->load('lines');

        /** The stock this transaction took out is available again while editing it. */
        $quantitiesTaken = $transaction->lines->mapWithKeys(fn (StockTransactionLine $line): array => [$line->item_id => -$line->quantity]);

        return Inertia::render('transactions/create', [
            ...$this->formProps(),
            'items' => array_map(fn (array $item): array => [
                ...$item,
                'current_stock' => $item['current_stock'] + ($quantitiesTaken[$item['id']] ?? 0),
            ], $options->items()),
            'pics' => $options->pics(),
            'preselectedItem' => null,
            'editing' => [
                'number' => $transaction->number,
                'transacted_on' => $transaction->transacted_on->toDateString(),
                'purchased_on' => $transaction->transacted_on->toDateString(),
                'supplier_name' => '',
                'pic_name' => $transaction->pic_name ?? '',
                'employee_id' => $transaction->employee_id,
                'purpose' => $transaction->purpose ?? '',
                'notes' => $transaction->notes ?? '',
                'receipt_url' => null,
                'lines' => $transaction->lines->map(fn (StockTransactionLine $line): array => [
                    'item_id' => $line->item_id,
                    'quantity' => -$line->quantity,
                    'unit_price' => 0,
                ])->values(),
            ],
        ]);
    }

    public function store(StoreOutgoingTransactionRequest $request, StockLedger $ledger): RedirectResponse
    {
        $transaction = $ledger->record(
            StockTransactionType::Keluar,
            $this->attributes($request),
            $request->validated('lines'),
            $request->user(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Barang keluar {$transaction->number} tersimpan. Stok sudah diperbarui.",
        ]);

        return to_route('transactions.index');
    }

    public function update(StoreOutgoingTransactionRequest $request, StockTransaction $transaction, StockLedger $ledger): RedirectResponse
    {
        abort_unless($transaction->type === StockTransactionType::Keluar, 404);

        $ledger->revise($transaction, $this->attributes($request), $request->validated('lines'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Barang keluar {$transaction->number} diperbarui. Stok sudah dihitung ulang.",
        ]);

        return to_route('transactions.index');
    }

    /**
     * Props shared by the create and edit forms.
     *
     * @return array<string, mixed>
     */
    private function formProps(): array
    {
        return [
            'type' => StockTransactionType::Keluar->value,
            'today' => now()->toDateString(),
            'suppliers' => [],
            'categories' => [],
            'units' => [],
            'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
            'employees' => Employee::query()
                ->where('is_active', true)
                ->with('division')
                ->orderBy('name')
                ->get()
                ->map(fn (Employee $employee): array => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'division' => $employee->division?->name,
                ]),
        ];
    }

    /**
     * Transaction details from the form, adding the recipient as a new employee when needed.
     *
     * @return array<string, mixed>
     */
    private function attributes(StoreOutgoingTransactionRequest $request): array
    {
        return [
            ...$request->safe()->only(['transacted_on', 'purpose', 'notes']),
            'pic_name' => Str::squish($request->validated('pic_name')),
            'employee_id' => $request->filled('employee_id')
                ? $request->integer('employee_id')
                : Employee::findOrCreateByName(
                    $request->string('new_employee_name')->value(),
                    $request->filled('new_employee_division_id') ? $request->integer('new_employee_division_id') : null,
                )->id,
        ];
    }
}
