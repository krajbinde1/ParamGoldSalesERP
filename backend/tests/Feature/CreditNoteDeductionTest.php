<?php

use App\Actions\CreditNotes\CompleteCreditNote;
use App\Actions\Employees\CreateEmployeeWithUserAccount;
use App\Enums\UserRole;
use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\CreditNotes\Pages\ViewCreditNote;
use App\Filament\Resources\CreditNotes\Schemas\CreditNoteCompletionForm;
use App\Models\CreditNote;
use App\Models\CreditNoteCharge;
use App\Models\Dealer;
use App\Models\DealerTallyEntry;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLedger;
use App\Models\User;
use App\Services\CreditNotes\CreditNoteChargeCalculator;
use App\Services\CreditNotes\CreditNoteLineCalculator;
use App\Services\Dealers\DealerLedgerDocumentLinkService;
use App\Services\Dealers\DealerLedgerPostingService;
use App\Services\TallyLedger\TallyDealerLedgerService;
use App\Support\CreditNotes\CreditNotePdfDocument;
use App\Support\IndianCurrency;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function deductEmployee(UserRole $role, string $mobile): Employee
{
    return app(CreateEmployeeWithUserAccount::class)->execute([
        'full_name' => $role->label().' Deduct '.$mobile,
        'mobile' => $mobile,
        'email' => 'deduct.'.$role->value.'.'.$mobile.'@example.com',
        'department' => 'Sales',
        'designation' => $role->label(),
        'joining_date' => '2026-07-01',
        'salary' => 25000,
        'base_location' => 'Aurangabad',
        'daily_allowance' => 300,
        'travel_allowance_type' => 'actual_expense',
        'company_card_issued' => false,
        'monthly_travel_expense_limit' => 500,
        'aadhaar_number' => '3456'.substr($mobile, -8),
        'pan_number' => 'ABCDE'.substr($mobile, -4).'F',
        'bank_name' => 'Test Bank',
        'account_number' => '32345678901'.substr($mobile, -1),
        'ifsc_code' => 'TEST0123456',
        'status' => true,
        'role' => $role->value,
    ])->employee;
}

function deductAdmin(): User
{
    return User::query()->create([
        'name' => 'Deduction Admin',
        'email' => 'deduct.admin.'.uniqid().'@example.com',
        'password' => 'password',
        'role' => UserRole::Director->value,
        'job_role' => 'Admin',
    ]);
}

function deductDealer(Employee $employee, array $overrides = []): Dealer
{
    return Dealer::query()->create(array_merge([
        'firm_name' => 'Deduction Dealer '.$employee->id,
        'owner_name' => 'Owner',
        'mobile' => '97'.str_pad((string) $employee->id, 8, '7', STR_PAD_LEFT),
        'address' => '123 Test Street',
        'state' => 'Maharashtra',
        'district' => 'Pune',
        'taluka' => 'Haveli',
        'pincode' => '411001',
        'village' => 'Test Village',
        'gst_no' => '27AAAAA0000A1Z5',
        'status' => true,
        'assigned_employee_id' => $employee->id,
    ], $overrides));
}

function deductProduct(): Product
{
    static $sequence = 1;

    return Product::query()->create([
        'product_name' => 'ParamGold Deduction',
        'product_code' => 'DED'.str_pad((string) $sequence++, 6, '0', STR_PAD_LEFT),
        'category' => 'General',
        'hsn_code' => '38089390',
        'uom' => 'Litre',
        'pack_size' => '1 Ltr',
        'nos_per_case' => 1,
        'gst_percentage' => 18,
        'dealer_price' => 100,
        'current_finished_stock' => 25,
        'status' => true,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $items
 */
function deductApprovedNote(Employee $employee, Dealer $dealer, string $type, array $items, array $overrides = []): CreditNote
{
    $calculated = app(CreditNoteLineCalculator::class)->calculate($type, $items);
    $note = CreditNote::query()->create(array_merge([
        'type' => $type,
        'move_to' => $type === CreditNote::TYPE_SALES_RETURN ? CreditNote::MOVE_TO_FACTORY : null,
        'dealer_id' => $dealer->id,
        'sales_employee_id' => $employee->id,
        'bill_reference' => 'INV-DED-1',
        'credit_note_date' => '2026-11-26',
        'amount' => $calculated['amount'],
        'remarks' => 'Approved credit',
        'status' => CreditNote::STATUS_APPROVED,
        'approved_at' => '2026-11-26 10:00:00',
    ], $overrides, [
        'amount' => $overrides['amount'] ?? $calculated['amount'],
    ]));

    foreach ($calculated['items'] as $item) {
        $note->items()->create($item);
    }

    return $note->fresh(['items', 'dealer']);
}

/**
 * @param  list<array<string, mixed>>  $charges
 */
function deductComplete(CreditNote $note, User $admin, array $charges = []): CreditNote
{
    return app(CompleteCreditNote::class)->execute($note, $admin, 'Completed with deductions', $charges);
}

function deductLedger(CreditNote $note): ?DealerTallyEntry
{
    return DealerTallyEntry::query()
        ->where('dealer_id', $note->dealer_id)
        ->where('voucher_no', $note->credit_note_no)
        ->where('voucher_type', 'Credit Note')
        ->first();
}

it('calculates optional custom charges and rejects invalid rows', function (): void {
    $calculator = app(CreditNoteChargeCalculator::class);

    expect($calculator->normalize(30828, []))->toMatchArray([
        'charges' => [],
        'total' => 0.0,
        'net' => 30828.0,
    ]);

    $added = CreditNoteCompletionForm::displayTotals(30828, [
        ['particulars' => 'Transportation Charges', 'amount' => 500],
    ]);
    $edited = CreditNoteCompletionForm::displayTotals(30828, [
        ['particulars' => 'Transportation Charges', 'amount' => 700],
        ['particulars' => 'Damaged Material Charges', 'amount' => 300],
    ]);
    $removed = CreditNoteCompletionForm::displayTotals(30828, [
        ['particulars' => 'Damaged Material Charges', 'amount' => 300],
    ]);

    expect($added)->toBe(['total' => '500.00', 'net' => '30328.00'])
        ->and($edited)->toBe(['total' => '1000.00', 'net' => '29828.00'])
        ->and($removed)->toBe(['total' => '300.00', 'net' => '30528.00']);

    $valid = $calculator->normalize(30828, [
        ['particulars' => ' Transportation Charges ', 'amount' => '500'],
        ['particulars' => 'Damaged Material Charges', 'amount' => '300.00'],
        ['particulars' => 'Loading and Unloading Charges', 'amount' => 200],
    ]);

    expect($valid['total'])->toBe(1000.0)
        ->and($valid['net'])->toBe(29828.0)
        ->and($valid['charges'][0]['particulars'])->toBe('Transportation Charges');

    expect($calculator->normalize(100, [
        ['particulars' => 'Full deduction', 'amount' => 100],
    ])['net'])->toBe(0.0);

    expect(fn () => $calculator->normalize(100, [
        ['particulars' => '   ', 'amount' => 10],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $calculator->normalize(100, [
        ['particulars' => 'Zero', 'amount' => 0],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $calculator->normalize(100, [
        ['particulars' => 'Negative', 'amount' => -5],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $calculator->normalize(100, [
        ['particulars' => 'Too precise', 'amount' => '1.235'],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $calculator->normalize(100, [
        ['particulars' => 'Too high', 'amount' => 100.01],
    ]))->toThrow(ValidationException::class);
});

it('posts the original amount when a credit note is completed without charges', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000001');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 1,
        'original_rate' => 1500,
        'revised_rate' => 0,
    ]]);
    $original = (float) $note->amount;
    $stock = (float) $product->current_finished_stock;

    $completed = deductComplete($note, $admin);

    expect($completed->status)->toBe(CreditNote::STATUS_COMPLETED)
        ->and((float) $completed->amount)->toBe($original)
        ->and((float) $completed->total_deduction_charges)->toBe(0.0)
        ->and((float) $completed->final_net_amount)->toBe($original)
        ->and($completed->charges)->toHaveCount(0)
        ->and($completed->completed_by)->toBe($admin->id)
        ->and($completed->completed_at)->not->toBeNull()
        ->and((float) $product->fresh()->current_finished_stock)->toBe($stock)
        ->and(StockLedger::query()->count())->toBe(0);

    $entry = deductLedger($completed);
    expect($entry)->not->toBeNull()
        ->and($entry->source)->toBe(DealerTallyEntry::SOURCE_CREDIT_NOTE)
        ->and((int) $entry->source_id)->toBe($completed->id)
        ->and((float) $entry->debit)->toBe(0.0)
        ->and((float) $entry->credit)->toBe($original)
        ->and($entry->voucher_no)->toBe($completed->credit_note_no)
        ->and(DealerTallyEntry::query()->where('voucher_no', $completed->credit_note_no)->count())->toBe(1)
        ->and(app(TallyDealerLedgerService::class)->signedCurrentOutstanding($dealer->fresh()))->toBe(-1 * $original);

    app(DealerLedgerPostingService::class)->syncCompletedCreditNote($completed, $original);

    expect(DealerTallyEntry::query()->where('voucher_no', $completed->credit_note_no)->count())->toBe(1)
        ->and((float) deductLedger($completed)->credit)->toBe($original);

    expect(fn () => deductComplete($completed->fresh(), $admin))
        ->toThrow(AuthorizationException::class);
    expect(DealerTallyEntry::query()->where('voucher_no', $completed->credit_note_no)->count())->toBe(1);
});

it('posts only the final net for one or many manually entered charges', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000002');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 1,
        'original_rate' => 30828,
        'revised_rate' => 0,
    ]], ['credit_note_no' => 'CN000308']);
    $itemBefore = $note->items->first()->only(['quantity', 'original_rate', 'revised_rate', 'gst_amount', 'amount']);

    $completed = deductComplete($note, $admin, [
        ['particulars' => 'Transportation Charges', 'amount' => 500],
        ['particulars' => 'Damaged Material Charges', 'amount' => 300],
        ['particulars' => 'Loading and Unloading Charges', 'amount' => 200],
    ]);

    expect((float) $completed->amount)->toBe(30828.0)
        ->and((float) $completed->total_deduction_charges)->toBe(1000.0)
        ->and((float) $completed->final_net_amount)->toBe(29828.0)
        ->and($completed->items->first()->only(['quantity', 'original_rate', 'revised_rate', 'gst_amount', 'amount']))->toBe($itemBefore)
        ->and($completed->charges->pluck('particulars')->all())->toBe([
            'Transportation Charges',
            'Damaged Material Charges',
            'Loading and Unloading Charges',
        ])
        ->and($completed->charges->map(fn (CreditNoteCharge $charge): float => (float) $charge->amount)->all())->toBe([500.0, 300.0, 200.0]);

    $entry = deductLedger($completed);
    expect(DealerTallyEntry::query()->where('dealer_id', $dealer->id)->count())->toBe(1)
        ->and((float) $entry->credit)->toBe(29828.0)
        ->and((float) $entry->debit)->toBe(0.0)
        ->and($entry->voucher_no)->toBe('CN000308')
        ->and(app(TallyDealerLedgerService::class)->signedCurrentOutstanding($dealer->fresh()))->toBe(-29828.0);

    $document = app(CreditNotePdfDocument::class)->build($completed->fresh(['charges', 'items.product', 'dealer']));
    $html = view('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])->render();

    expect($document['summary']['original'])->toBe(30828.0)
        ->and($document['summary']['deduction'])->toBe(1000.0)
        ->and($document['summary']['net'])->toBe(29828.0)
        ->and($document['summary']['net'])->toBe((float) $entry->credit)
        ->and($document['summary']['charges'])->toHaveCount(3)
        ->and($document['summary']['net_in_words'])->toBe(IndianCurrency::inWords(29828))
        ->and($html)->toContain('Transportation Charges')
        ->and($html)->toContain('Damaged Material Charges')
        ->and($html)->toContain('Loading and Unloading Charges')
        ->and($html)->toContain('Original Credit Note Amount')
        ->and($html)->toContain('Total Deduction Charges')
        ->and($html)->toContain('Final Net Credit Note Amount')
        ->and($html)->toContain($document['summary']['net_in_words']);

    $singleDealer = deductDealer($employee, ['firm_name' => 'Single Charge Dealer', 'mobile' => '9700000091']);
    $single = deductApprovedNote($employee, $singleDealer, CreditNote::TYPE_SALES_RETURN, [[
        'product_id' => $product->id,
        'case_quantity' => 1,
        'rate_per_no' => 1000,
        'discount_percentage' => 0,
        'gst_percentage' => 18,
    ]], ['move_to' => CreditNote::MOVE_TO_FACTORY]);
    $gstBefore = (float) $single->items->first()->gst_amount;
    $amountBefore = (float) $single->amount;

    $singleCompleted = deductComplete($single, $admin, [
        ['particulars' => 'Transportation Charges', 'amount' => 118],
    ]);

    expect((float) $singleCompleted->amount)->toBe($amountBefore)
        ->and((float) $singleCompleted->items->first()->gst_amount)->toBe($gstBefore)
        ->and((float) $singleCompleted->final_net_amount)->toBe(round($amountBefore - 118, 2))
        ->and((float) deductLedger($singleCompleted)->credit)->toBe(round($amountBefore - 118, 2))
        ->and(deductLedger($singleCompleted)->source)->toBe(DealerTallyEntry::SOURCE_CREDIT_NOTE)
        ->and(StockLedger::query()->count())->toBe(0);
});

it('allows a deduction equal to the original amount and posts a zero credit once', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000003');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 2,
        'original_rate' => 250,
        'revised_rate' => 0,
    ]]);

    $completed = deductComplete($note, $admin, [
        ['particulars' => 'Full adjustment', 'amount' => (float) $note->amount],
    ]);

    expect((float) $completed->final_net_amount)->toBe(0.0)
        ->and((float) $completed->amount)->toBe((float) $note->amount)
        ->and(DealerTallyEntry::query()->where('voucher_no', $completed->credit_note_no)->count())->toBe(1)
        ->and((float) deductLedger($completed)->credit)->toBe(0.0)
        ->and(app(TallyDealerLedgerService::class)->signedCurrentOutstanding($dealer->fresh()))->toBe(0.0);
});

it('does not save charges or complete the note when validation fails', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000004');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 1,
        'original_rate' => 800,
        'revised_rate' => 0,
    ]]);

    $attempts = [
        [['particulars' => '', 'amount' => 10]],
        [['particulars' => 'Zero charge', 'amount' => 0]],
        [['particulars' => 'Negative charge', 'amount' => -20]],
        [['particulars' => 'Too much', 'amount' => 800.01]],
    ];

    foreach ($attempts as $charges) {
        expect(fn () => deductComplete($note->fresh(), $admin, $charges))->toThrow(ValidationException::class);
    }

    $fresh = $note->fresh();
    expect($fresh->status)->toBe(CreditNote::STATUS_APPROVED)
        ->and($fresh->total_deduction_charges)->toBeNull()
        ->and($fresh->final_net_amount)->toBeNull()
        ->and($fresh->completed_at)->toBeNull()
        ->and(CreditNoteCharge::query()->where('credit_note_id', $note->id)->count())->toBe(0)
        ->and(DealerTallyEntry::query()->count())->toBe(0);
});

it('rolls back charges and completion when the ledger post fails', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000005');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [[
        'product_id' => $product->id,
        'case_quantity' => 1,
        'rate_per_no' => 400,
        'gst_percentage' => 18,
    ]], ['move_to' => CreditNote::MOVE_TO_FACTORY]);

    $failLedger = true;
    DealerTallyEntry::creating(function () use (&$failLedger): void {
        if ($failLedger) {
            $failLedger = false;
            throw new RuntimeException('ledger failed');
        }
    });

    try {
        expect(fn () => app(CompleteCreditNote::class)->execute($note, $admin, null, [
            ['particulars' => 'Transportation Charges', 'amount' => 50],
        ]))->toThrow(RuntimeException::class);
    } finally {
        $failLedger = false;
    }

    $fresh = $note->fresh();
    expect($fresh->status)->toBe(CreditNote::STATUS_APPROVED)
        ->and($fresh->total_deduction_charges)->toBeNull()
        ->and($fresh->final_net_amount)->toBeNull()
        ->and($fresh->completed_by)->toBeNull()
        ->and(CreditNoteCharge::query()->count())->toBe(0)
        ->and(DealerTallyEntry::query()->count())->toBe(0);
});

it('does not change a reconciled ledger row or a historical completed credit note', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000006');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 1,
        'original_rate' => 900,
        'revised_rate' => 0,
    ]]);

    DealerTallyEntry::query()->create([
        'dealer_id' => $dealer->id,
        'entry_date' => '2026-11-26',
        'particulars' => 'Credit Note '.$note->credit_note_no,
        'voucher_type' => 'Credit Note',
        'voucher_no' => $note->credit_note_no,
        'debit' => 0,
        'credit' => 900,
        'source' => DealerTallyEntry::SOURCE_CREDIT_NOTE,
        'source_id' => $note->id,
        'fingerprint' => DealerTallyEntry::makeSourceFingerprint(DealerTallyEntry::SOURCE_CREDIT_NOTE, $note->id),
        'tally_voucher_no' => 'TALLY-LOCKED-1',
        'tally_reconciled_at' => '2026-11-26 12:00:00',
    ]);

    expect(fn () => deductComplete($note, $admin, [
        ['particulars' => 'Transportation Charges', 'amount' => 100],
    ]))->toThrow(ValidationException::class);

    expect($note->fresh()->status)->toBe(CreditNote::STATUS_APPROVED)
        ->and(CreditNoteCharge::query()->count())->toBe(0)
        ->and((float) deductLedger($note)->credit)->toBe(900.0)
        ->and(deductLedger($note)->tally_voucher_no)->toBe('TALLY-LOCKED-1');

    $historical = CreditNote::query()->create([
        'credit_note_no' => 'CN000099',
        'type' => CreditNote::TYPE_SALES_RETURN,
        'move_to' => CreditNote::MOVE_TO_FACTORY,
        'dealer_id' => $dealer->id,
        'sales_employee_id' => $employee->id,
        'bill_reference' => 'INV-OLD',
        'credit_note_date' => '2026-10-01',
        'amount' => 4500,
        'status' => CreditNote::STATUS_COMPLETED,
        'completed_by' => $admin->id,
        'completed_at' => '2026-10-02 09:30:00',
    ]);
    $historicalEntry = DealerTallyEntry::query()->create([
        'dealer_id' => $dealer->id,
        'entry_date' => '2026-10-01',
        'particulars' => 'Imported credit',
        'voucher_type' => 'Credit Note',
        'voucher_no' => 'CN000099',
        'debit' => 0,
        'credit' => 4500,
        'source' => DealerTallyEntry::SOURCE_TALLY_IMPORT,
        'fingerprint' => 'historical-cn-000099',
    ]);

    expect(fn () => deductComplete($historical, $admin))->toThrow(AuthorizationException::class);

    $document = app(CreditNotePdfDocument::class)->build($historical->fresh());
    expect($historical->fresh()->total_deduction_charges)->toBeNull()
        ->and($historical->fresh()->final_net_amount)->toBeNull()
        ->and($document['summary']['net'])->toBe(4500.0)
        ->and($document['summary']['original'])->toBe(4500.0)
        ->and($document['summary']['charges'])->toBe([])
        ->and((float) $historicalEntry->fresh()->credit)->toBe(4500.0)
        ->and($historicalEntry->fresh()->source)->toBe(DealerTallyEntry::SOURCE_TALLY_IMPORT);
});

it('reduces the existing move-to-dealer ledger credit to the final net without a second entry', function (): void {
    $manager = deductEmployee(UserRole::Manager, '9420000007');
    $employee = deductEmployee(UserRole::Employee, '9420000008');
    $employee->update(['reporting_manager_id' => $manager->id]);
    $returning = deductDealer($employee, ['firm_name' => 'Returning House']);
    $destination = deductDealer($employee, [
        'firm_name' => 'Receiving House',
        'mobile' => '9700000088',
    ]);
    $product = deductProduct();
    $product->update(['gst_percentage' => 5, 'dealer_price' => 1000, 'nos_per_case' => 1]);
    $admin = deductAdmin();

    $this->actingAs($employee->user, 'sanctum')
        ->postJson('/api/employee/credit-notes', [
            'type' => CreditNote::TYPE_SALES_RETURN,
            'move_to' => CreditNote::MOVE_TO_DEALER,
            'dealer_id' => $returning->id,
            'destination_dealer_id' => $destination->id,
            'bill_reference' => 'INV-MOVE-DED',
            'credit_note_date' => '2026-11-26',
            'remarks' => 'Move with later deduction',
            'items' => [[
                'product_id' => $product->id,
                'case_quantity' => 1,
                'rate_per_no' => 1000,
                'gst_percentage' => 5,
                'reason' => 'Transfer',
            ]],
        ])
        ->assertCreated();

    $note = CreditNote::query()->firstOrFail();
    $original = (float) $note->amount;

    $this->actingAs($manager->user, 'sanctum')
        ->postJson("/api/manager/credit-notes/{$note->id}/approve")
        ->assertOk();

    $approvedEntry = DealerTallyEntry::query()->where('source', DealerTallyEntry::SOURCE_CREDIT_NOTE_ORDER)->firstOrFail();
    expect((float) $approvedEntry->credit)->toBe($original)
        ->and($approvedEntry->voucher_no)->toBe($note->credit_note_no)
        ->and(DealerTallyEntry::query()->count())->toBe(1);

    $completed = deductComplete($note->fresh(), $admin, [
        ['particulars' => 'Transportation Charges', 'amount' => 50],
        ['particulars' => 'Loading and Unloading Charges', 'amount' => 25.5],
    ]);
    $net = round($original - 75.5, 2);

    expect($completed->status)->toBe(CreditNote::STATUS_COMPLETED)
        ->and((float) $completed->amount)->toBe($original)
        ->and((float) $completed->final_net_amount)->toBe($net)
        ->and(DealerTallyEntry::query()->count())->toBe(1)
        ->and(DealerTallyEntry::query()->where('source', DealerTallyEntry::SOURCE_CREDIT_NOTE)->count())->toBe(0)
        ->and((float) $approvedEntry->fresh()->credit)->toBe($net)
        ->and($approvedEntry->fresh()->voucher_no)->toBe($note->credit_note_no)
        ->and($approvedEntry->fresh()->source)->toBe(DealerTallyEntry::SOURCE_CREDIT_NOTE_ORDER);

    $sourceOrder = Order::query()->where('credit_note_link_role', Order::CREDIT_NOTE_LINK_SOURCE)->firstOrFail();
    app(DealerLedgerPostingService::class)->syncSourceCreditOrder($sourceOrder->fresh());

    expect(DealerTallyEntry::query()->count())->toBe(1)
        ->and((float) $approvedEntry->fresh()->credit)->toBe($net)
        ->and(app(TallyDealerLedgerService::class)->signedCurrentOutstanding($returning->fresh()))->toBe(-1 * $net);
});

it('blocks anyone except an admin from entering charges or completing the note', function (): void {
    $admin = deductAdmin();
    $manager = deductEmployee(UserRole::Manager, '9420000009');
    $employee = deductEmployee(UserRole::Employee, '9420000010');
    $employee->update(['reporting_manager_id' => $manager->id]);
    $production = deductEmployee(UserRole::ProductionSupervisor, '9420000011');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [[
        'product_id' => $product->id,
        'case_quantity' => 1,
        'rate_per_no' => 100,
        'gst_percentage' => 18,
    ]], ['move_to' => CreditNote::MOVE_TO_FACTORY]);

    expect(fn () => app(CompleteCreditNote::class)->execute($note, $manager->user, null, [
        ['particulars' => 'Transportation Charges', 'amount' => 10],
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => app(CompleteCreditNote::class)->execute($note->fresh(), $production->user))
        ->toThrow(AuthorizationException::class);

    expect($note->fresh()->status)->toBe(CreditNote::STATUS_APPROVED)
        ->and(CreditNoteCharge::query()->count())->toBe(0)
        ->and(DealerTallyEntry::query()->count())->toBe(0);

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::actingAs($manager->user)
        ->test(ViewCreditNote::class, ['record' => $note->getKey()])
        ->assertSuccessful()
        ->assertActionHidden('complete');

    $this->flushSession();

    Livewire::actingAs($admin)
        ->test(ViewCreditNote::class, ['record' => $note->getKey()])
        ->assertActionVisible('complete')
        ->mountAction('complete')
        ->assertActionDataSet([
            'credit_note_no' => $note->credit_note_no,
            'dealer_name' => $dealer->firm_name,
            'original_amount' => number_format((float) $note->amount, 2, '.', ''),
            'charges' => [],
            'total_deduction_display' => '0.00',
            'final_net_display' => number_format((float) $note->amount, 2, '.', ''),
        ])
        ->setActionData([
            'charges' => [
                ['particulars' => 'Not saved', 'amount' => 15],
            ],
        ]);

    expect($note->fresh()->status)->toBe(CreditNote::STATUS_APPROVED)
        ->and(CreditNoteCharge::query()->count())->toBe(0);

    $this->flushSession();

    Livewire::actingAs($admin)
        ->test(ViewCreditNote::class, ['record' => $note->getKey()])
        ->callAction('complete', data: [
            'charges' => [
                ['particulars' => 'Transportation Charges', 'amount' => 20],
                ['particulars' => 'Damaged Material Charges', 'amount' => 10],
            ],
            'completion_remark' => 'Modal completion',
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Transportation Charges')
        ->assertSee('Damaged Material Charges')
        ->assertSee('Deduction Admin');

    $saved = $note->fresh(['charges']);
    expect($saved->status)->toBe(CreditNote::STATUS_COMPLETED)
        ->and((float) $saved->total_deduction_charges)->toBe(30.0)
        ->and($saved->completion_remark)->toBe('Modal completion')
        ->and((float) deductLedger($saved)->credit)->toBe(round((float) $saved->amount - 30, 2));

    $listNote = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 4,
        'original_rate' => 50,
        'revised_rate' => 25,
    ]]);

    Livewire::actingAs($admin)
        ->test(ListCreditNotes::class)
        ->callTableAction('complete', $listNote, data: [
            'charges' => [
                ['particulars' => 'Loading and Unloading Charges', 'amount' => 12.5],
            ],
        ])
        ->assertHasNoTableActionErrors();

    expect($listNote->fresh()->status)->toBe(CreditNote::STATUS_COMPLETED)
        ->and((float) $listNote->fresh()->total_deduction_charges)->toBe(12.5)
        ->and($listNote->fresh()->charges()->first()->particulars)->toBe('Loading and Unloading Charges');
});

it('links a completed factory credit note ledger row back to the credit note', function (): void {
    $admin = deductAdmin();
    $employee = deductEmployee(UserRole::Employee, '9420000012');
    $dealer = deductDealer($employee);
    $product = deductProduct();
    $note = deductApprovedNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [[
        'product_id' => $product->id,
        'quantity' => 1,
        'original_rate' => 80,
        'revised_rate' => 30,
    ]]);
    $completed = deductComplete($note, $admin);
    $entry = deductLedger($completed);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs($admin);

    $enriched = app(DealerLedgerDocumentLinkService::class)->enrich($dealer, [[
        'source' => $entry->source,
        'source_id' => $entry->source_id,
        'voucher_no' => $entry->voucher_no,
        'is_opening' => false,
    ]]);

    expect($enriched[0]['document_id'])->toBe($completed->id)
        ->and($enriched[0]['is_clickable'])->toBeTrue()
        ->and($enriched[0]['transaction_type'])->toBe(DealerLedgerDocumentLinkService::TRANSACTION_CREDIT_NOTE);
});
