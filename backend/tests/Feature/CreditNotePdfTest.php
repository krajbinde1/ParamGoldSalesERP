<?php

use App\Actions\Employees\CreateEmployeeWithUserAccount;
use App\Enums\StockItemType;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Exports\CreditNotes\CreditNotePdfExporter;
use App\Filament\Resources\CreditNotes\Pages\ViewCreditNote;
use App\Models\CreditNote;
use App\Models\Dealer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StockLedger;
use App\Models\User;
use App\Services\CreditNotes\CreditNoteLineCalculator;
use App\Support\CreditNotes\CreditNotePdfDocument;
use App\Support\IndianCurrency;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function pdfCreditEmployee(UserRole $role, string $mobile): Employee
{
    return app(CreateEmployeeWithUserAccount::class)->execute([
        'full_name' => $role->label().' Pdf '.$mobile,
        'mobile' => $mobile,
        'email' => 'pdf.'.$role->value.'.'.$mobile.'@example.com',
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
        'account_number' => '22345678901'.substr($mobile, -1),
        'ifsc_code' => 'TEST0123456',
        'status' => true,
        'role' => $role->value,
    ])->employee;
}

function pdfCreditAdmin(): User
{
    return User::query()->create([
        'name' => 'Credit Note Admin',
        'email' => 'pdf.admin.'.uniqid().'@example.com',
        'password' => 'password',
        'role' => UserRole::Director->value,
        'job_role' => 'Admin',
    ]);
}

function pdfCreditDealer(Employee $employee, array $overrides = []): Dealer
{
    return Dealer::query()->create(array_merge([
        'firm_name' => 'Returning Dealer '.$employee->id,
        'owner_name' => 'Owner',
        'mobile' => '96'.str_pad((string) $employee->id, 8, '6', STR_PAD_LEFT),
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

function pdfCreditProduct(array $overrides = []): Product
{
    static $sequence = 1;

    return Product::query()->create(array_merge([
        'product_name' => 'ParamGold 1 Litre',
        'product_code' => 'PDF'.str_pad((string) $sequence++, 6, '0', STR_PAD_LEFT),
        'category' => 'General',
        'hsn_code' => '38089390',
        'uom' => 'Litre',
        'pack_size' => '1 Ltr',
        'nos_per_case' => 20,
        'gst_percentage' => 18,
        'dealer_price' => 150,
        'status' => true,
    ], $overrides));
}

/**
 * @param  list<array<string, mixed>>  $items
 */
function pdfStoreCreditNote(Employee $employee, Dealer $dealer, string $type, array $items, array $overrides = []): CreditNote
{
    $calculated = app(CreditNoteLineCalculator::class)->calculate($type, $items);

    $note = CreditNote::query()->create(array_merge([
        'type' => $type,
        'move_to' => $type === CreditNote::TYPE_SALES_RETURN ? CreditNote::MOVE_TO_FACTORY : null,
        'dealer_id' => $dealer->id,
        'sales_employee_id' => $employee->id,
        'bill_reference' => 'INV-1001',
        'credit_note_date' => '2026-11-26',
        'amount' => $calculated['amount'],
        'remarks' => 'Damaged packing on the original bill. Please credit the full return.',
        'status' => CreditNote::STATUS_PENDING_APPROVAL,
    ], $overrides, [
        'amount' => $overrides['amount'] ?? $calculated['amount'],
    ]));

    foreach ($calculated['items'] as $item) {
        $note->items()->create($item);
    }

    return $note->fresh(['items']);
}

function pdfMoney(float $amount): string
{
    return str_replace(["\u{20B9}", '₹'], '', IndianCurrency::formatExact($amount));
}

function pdfAssertFitsA4($pdf): void
{
    $canvas = $pdf->getDomPDF()->getCanvas();
    $margin = 10 * 72 / 25.4;
    $right = $canvas->get_width() - $margin + 1.25;
    $overflow = [];

    $walk = function ($frame) use (&$walk, &$overflow, $right): void {
        $box = $frame->get_border_box();
        $edge = ($box['x'] ?? 0) + ($box['w'] ?? 0);
        if (($box['w'] ?? 0) > 2 && $edge > $right) {
            $node = $frame->get_node();
            $overflow[] = trim(($node->nodeName ?? 'frame').' '.round($edge, 1));
        }

        foreach ($frame->get_children() as $child) {
            $walk($child);
        }
    };

    $walk($pdf->getDomPDF()->getTree()->get_root());

    expect($overflow)->toBe([])
        ->and(round($canvas->get_width(), 2))->toBe(595.28)
        ->and(round($canvas->get_height(), 2))->toBe(841.89);
}

beforeEach(function (): void {
    config([
        'company.legal_name' => 'ParamGold Agritech Pvt. Ltd.',
        'company.address' => null,
        'company.gstin' => null,
        'company.state' => null,
        'company.logo' => null,
    ]);
});

it('prints a sales return moved to the factory with saved item totals', function (): void {
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000001');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct([
        'product_name' => 'ParamGold 1 Litre',
        'hsn_code' => '38089390',
        'pack_size' => '1 Ltr',
        'uom' => 'Litre',
        'nos_per_case' => 20,
        'gst_percentage' => 18,
        'dealer_price' => 150,
    ]);
    $second = pdfCreditProduct([
        'product_name' => 'ParamGold 500 ml',
        'hsn_code' => '31010099',
        'pack_size' => '500 ml',
        'uom' => 'Kg',
        'nos_per_case' => 1,
        'gst_percentage' => 5,
        'dealer_price' => 80,
    ]);

    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        [
            'product_id' => $product->id,
            'case_quantity' => 1,
            'rate_per_no' => 150,
            'discount_percentage' => 10,
            'gst_percentage' => 18,
            'reason' => 'Leaking bottles',
        ],
        [
            'product_id' => $second->id,
            'case_quantity' => 2,
            'rate_per_no' => 80,
            'discount_percentage' => 0,
            'gst_percentage' => 5,
            'reason' => 'Short shipment',
        ],
    ], [
        'credit_note_no' => 'CN000037',
        'move_to' => CreditNote::MOVE_TO_FACTORY,
        'bill_reference' => 'INV-FACTORY-37',
    ]);

    StockLedger::query()->create([
        'transaction_date' => '2026-11-26',
        'transaction_type' => StockTransactionType::Return,
        'item_type' => StockItemType::FinishedProduct,
        'product_id' => $product->id,
        'reference_type' => CreditNote::class,
        'reference_id' => $note->id,
        'reference_number' => $note->credit_note_no,
        'batch_number' => 'BATCH-37',
        'quantity_in' => 20,
        'rate' => 10,
    ]);

    $note->refresh();
    $document = app(CreditNotePdfDocument::class)->build($note);
    $storedGross = round((float) $note->items->sum('base_amount'), 2);
    $storedDiscount = round((float) $note->items->sum('discount_amount'), 2);
    $storedTaxable = round((float) $note->items->sum('taxable_amount'), 2);
    $storedGst = round((float) $note->items->sum('gst_amount'), 2);
    $storedFinal = round((float) $note->items->sum(fn ($item) => (float) ($item->final_amount ?? $item->amount)), 2);

    expect($document['summary']['net'])->toBe((float) $note->amount)
        ->and($document['summary']['gross'])->toBe($storedGross)
        ->and($document['summary']['discount'])->toBe($storedDiscount)
        ->and($document['summary']['taxable'])->toBe($storedTaxable)
        ->and($document['summary']['total_gst'])->toBe($storedGst)
        ->and(round($document['summary']['cgst'] + $document['summary']['sgst'], 2))->toBe($storedGst)
        ->and($document['summary']['igst'])->toBeNull()
        ->and($document['summary']['round_off'])->toBe(round((float) $note->amount - $storedFinal, 2))
        ->and($document['summary']['line_total'])->toBe($storedFinal)
        ->and($document['summary']['total_items'])->toBe(2)
        ->and($document['summary']['total_quantity'])->toBe('20 Litre, 2 Kg')
        ->and($document['lines'][0]['batch'])->toBe('BATCH-37')
        ->and($document['lines'][1]['batch'])->toBe(CreditNotePdfDocument::UNAVAILABLE)
        ->and($document['lines'][0]['code_hsn'])->toBe($product->product_code.' / 38089390')
        ->and($document['lines'][0]['packing'])->toBe('1 Ltr')
        ->and($document['lines'][0]['final_raw'])->toBe(round((float) $note->items[0]->final_amount, 2))
        ->and($document['header']['bill_date'])->toBe(CreditNotePdfDocument::UNAVAILABLE)
        ->and($document['header']['move_to'])->toBe('Move to Factory')
        ->and($document['header']['show_receiving'])->toBeFalse()
        ->and($document['company']['gstin'])->toBe(CreditNotePdfDocument::UNAVAILABLE);

    $html = view('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])->render();

    expect($html)->toContain('ParamGold Agritech Pvt. Ltd.')
        ->toContain('CN000037')
        ->toContain('Sales Return')
        ->toContain('Move to Factory')
        ->toContain('INV-FACTORY-37')
        ->toContain('Unavailable')
        ->toContain('ParamGold 1 Litre')
        ->toContain('ParamGold 500 ml')
        ->toContain('Leaking bottles')
        ->toContain('38089390')
        ->toContain('Credit Amt.')
        ->toContain('Taxable Amt.')
        ->toContain('27AAAAA0000A1Z5')
        ->toContain('123 Test Street')
        ->toContain(pdfMoney((float) $note->amount))
        ->toContain($document['summary']['net_in_words'])
        ->toContain('CGST Amount')
        ->toContain('SGST Amount')
        ->toContain('IGST Amount')
        ->toContain('Pending for Manager Approval')
        ->not->toContain('Receiving Dealer')
        ->not->toContain('sidebar')
        ->not->toContain('>Packing<')
        ->not->toContain('>Batch<')
        ->not->toContain('BATCH-37')
        ->toContain('size: A4 portrait')
        ->toContain('margin: 10mm')
        ->toContain('table-layout: fixed')
        ->toContain('width: 11%');

    $pdf = Pdf::loadView('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])
        ->setPaper('a4', 'portrait')
        ->setOption('isPhpEnabled', true);
    $binary = $pdf->output();

    expect($binary)->toStartWith('%PDF')
        ->and($pdf->getDomPDF()->getCanvas()->get_page_count())->toBe(1);

    pdfAssertFitsA4($pdf);
});

it('prints a sales return moved to another dealer with receiving details', function (): void {
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000002');
    $dealer = pdfCreditDealer($employee);
    $destination = pdfCreditDealer($employee, [
        'firm_name' => 'Receiving Dealer House',
        'address' => '456 Market Road',
        'village' => 'Hadapsar',
        'gst_no' => '27BBBBB0000B1Z8',
        'mobile' => '9600000099',
    ]);
    $product = pdfCreditProduct();

    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ], [
        'move_to' => CreditNote::MOVE_TO_DEALER,
        'destination_dealer_id' => $destination->id,
        'bill_reference' => 'INV-DEALER-9',
    ]);

    $document = app(CreditNotePdfDocument::class)->build($note->fresh());

    expect($document['header']['move_to'])->toBe('Move to Dealer')
        ->and($document['header']['show_receiving'])->toBeTrue()
        ->and($document['header']['receiving']['name'])->toBe('Receiving Dealer House')
        ->and($document['header']['receiving']['gstin'])->toBe('27BBBBB0000B1Z8')
        ->and($document['header']['receiving']['address'])->toContain('456 Market Road')
        ->and($document['summary']['net'])->toBe((float) $note->amount);

    $html = view('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])->render();
    expect($html)->toContain('Receiving Dealer House')
        ->toContain('27BBBBB0000B1Z8')
        ->toContain('Move to Dealer')
        ->toContain(pdfMoney((float) $note->amount));
});

it('prints a rate difference credit note without inventing gst', function (): void {
    $manager = pdfCreditEmployee(UserRole::Manager, '9400000003');
    $dealer = pdfCreditDealer($manager, ['gst_no' => null]);
    $first = pdfCreditProduct(['product_name' => 'Rate Product A', 'uom' => 'Nos', 'pack_size' => '10 Nos']);
    $second = pdfCreditProduct(['product_name' => 'Rate Product B', 'uom' => 'Box', 'pack_size' => null, 'hsn_code' => null]);

    $note = pdfStoreCreditNote($manager, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [
        [
            'product_id' => $first->id,
            'quantity' => 10,
            'original_rate' => 150,
            'revised_rate' => 140,
            'reason' => 'Rate correction',
        ],
        [
            'product_id' => $second->id,
            'quantity' => 4,
            'original_rate' => 80,
            'revised_rate' => 70,
        ],
    ], [
        'bill_reference' => 'INV-RATE-2',
    ]);

    $document = app(CreditNotePdfDocument::class)->build($note->fresh());

    expect($document['layout'])->toBe('rate_difference')
        ->and($document['summary']['net'])->toBe(140.0)
        ->and($document['summary']['net'])->toBe((float) $note->amount)
        ->and($document['summary']['gross'])->toBeNull()
        ->and($document['summary']['total_gst'])->toBeNull()
        ->and($document['summary']['gst_mode'])->toBe('unavailable')
        ->and($document['lines'][0]['rate_difference'])->toBe(pdfMoney(10))
        ->and($document['lines'][0]['final_raw'])->toBe(100.0)
        ->and($document['lines'][1]['final_raw'])->toBe(40.0)
        ->and($document['lines'][0]['gst_percent'])->toBe(CreditNotePdfDocument::UNAVAILABLE)
        ->and($document['lines'][1]['code_hsn'])->toBe($second->product_code)
        ->and($document['summary']['total_quantity'])->toBe('10 Nos, 4 Box')
        ->and($document['header']['returning']['gstin'])->toBe(CreditNotePdfDocument::UNAVAILABLE)
        ->and($document['header']['move_to'])->toBe(CreditNotePdfDocument::NOT_APPLICABLE);

    $html = view('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])->render();
    expect($html)->toContain('Rate Difference')
        ->toContain('Rate Product A')
        ->toContain('Rate Product B')
        ->toContain('Orig. Rate')
        ->toContain('Rev. Rate')
        ->toContain('Credit Amt.')
        ->toContain(pdfMoney(140))
        ->toContain('Rupees One Hundred Forty Only')
        ->not->toContain('Returned Qty')
        ->not->toContain('>Packing<');

    $ratePdf = Pdf::loadView('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])
        ->setPaper('a4', 'portrait')
        ->setOption('isPhpEnabled', true);
    $ratePdf->output();
    pdfAssertFitsA4($ratePdf);
});

it('uses igst when the dealer state differs from the configured company state', function (): void {
    config(['company.state' => 'Maharashtra']);
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000004');
    $dealer = pdfCreditDealer($employee, ['state' => 'Karnataka']);
    $product = pdfCreditProduct();
    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150, 'gst_percentage' => 18],
    ]);

    $document = app(CreditNotePdfDocument::class)->build($note->fresh());
    $gst = round((float) $note->items->sum('gst_amount'), 2);

    expect($document['summary']['gst_mode'])->toBe('igst')
        ->and($document['summary']['igst'])->toBe($gst)
        ->and($document['summary']['cgst'])->toBeNull()
        ->and($document['summary']['cgst_label'])->toBe(CreditNotePdfDocument::NOT_APPLICABLE)
        ->and($document['summary']['net'])->toBe((float) $note->amount);
});

it('prints configured company address and gstin and embeds a supporting image', function (): void {
    config([
        'company.address' => 'MIDC Waluj, Aurangabad',
        'company.gstin' => '27CCCCC0000C1Z1',
    ]);
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('public')->put('credit-note-docs/proof.png', $png);

    $employee = pdfCreditEmployee(UserRole::Employee, '9400000005');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct(['hsn_code' => null]);
    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ], [
        'supporting_document_path' => 'credit-note-docs/proof.png',
    ]);

    $document = app(CreditNotePdfDocument::class)->build($note->fresh());

    expect($document['company']['address'])->toBe('MIDC Waluj, Aurangabad')
        ->and($document['company']['gstin'])->toBe('27CCCCC0000C1Z1')
        ->and($document['supporting']['present'])->toBeTrue()
        ->and($document['supporting']['is_image'])->toBeTrue()
        ->and($document['supporting']['src'])->toStartWith('data:image/')
        ->and($document['lines'][0]['code_hsn'])->toBe($product->product_code);

    $html = view('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])->render();
    expect($html)->toContain('MIDC Waluj, Aurangabad')
        ->toContain('27CCCCC0000C1Z1')
        ->toContain('data:image/')
        ->toContain('proof.png');
});

it('names a non-image supporting file without embedding it', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('credit-note-docs/claim.pdf', '%PDF-1.4 supporting');

    $employee = pdfCreditEmployee(UserRole::Employee, '9400000006');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct();
    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ], [
        'supporting_document_path' => 'credit-note-docs/claim.pdf',
    ]);

    $document = app(CreditNotePdfDocument::class)->build($note->fresh());
    expect($document['supporting']['is_image'])->toBeFalse()
        ->and($document['supporting']['src'])->toBeNull()
        ->and($document['supporting']['filename'])->toBe('claim.pdf')
        ->and($document['supporting']['note'])->toContain('cannot be printed inline');
});

it('downloads a read-only pdf for pending approved completed and rejected notes', function (): void {
    $admin = pdfCreditAdmin();
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000007');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct();
    $payload = [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ];

    $pending = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [
        ['product_id' => $product->id, 'quantity' => 2, 'original_rate' => 50, 'revised_rate' => 40],
    ], ['credit_note_no' => 'CN000037']);

    $approved = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [
        ['product_id' => $product->id, 'quantity' => 2, 'original_rate' => 50, 'revised_rate' => 40],
    ]);
    $approved->approve($admin->id, 'Rates checked');

    $completed = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [
        ['product_id' => $product->id, 'quantity' => 2, 'original_rate' => 50, 'revised_rate' => 40],
    ]);
    $completed->approve($admin->id, 'Rates checked');
    $completed->complete($admin->id, 'Generated in books');

    $rejected = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, $payload);
    $rejected->reject($admin->id, 'Original bill does not match', CreditNote::REJECTED_BY_ROLE_SALES_MANAGER);

    $beforeStatus = $pending->status;
    $beforeAmount = (float) $pending->amount;
    $beforeUpdated = $pending->fresh()->updated_at?->toDateTimeString();
    $ledgerCount = StockLedger::query()->count();

    $response = $this->actingAs($admin)->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $pending->id]));

    $pending->refresh();
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('Credit_Note_CN000037.pdf')
        ->and($response->getContent())->toStartWith('%PDF')
        ->and($pending->status)->toBe($beforeStatus)
        ->and((float) $pending->amount)->toBe($beforeAmount)
        ->and($pending->updated_at?->toDateTimeString())->toBe($beforeUpdated)
        ->and(StockLedger::query()->count())->toBe($ledgerCount);

    foreach ([
        [$approved->fresh(), 'Approved by Sales Manager'],
        [$completed->fresh(), 'Credit Note Generated'],
        [$rejected->fresh(), 'Rejected by Sales Manager'],
    ] as [$note, $label]) {
        $document = app(CreditNotePdfDocument::class)->build($note);
        expect($document['header']['status'])->toBe($label)
            ->and($document['summary']['net'])->toBe((float) $note->amount);

        $this->actingAs($admin)
            ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $note->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    $completedDocument = app(CreditNotePdfDocument::class)->build($completed->fresh());
    $rejectedDocument = app(CreditNotePdfDocument::class)->build($rejected->fresh());

    expect($completedDocument['signatures']['authorized']['name'])->toBe('Credit Note Admin')
        ->and($completedDocument['signatures']['verified'])->not->toBeEmpty()
        ->and($rejectedDocument['rejection_reason'])->toBe('Original bill does not match');
});

it('extends to extra pages when the item list does not fit on one page', function (): void {
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000008');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct([
        'product_name' => 'ParamGold Agricultural Growth Promoter Concentrate Pack',
    ]);
    $items = [];
    for ($i = 0; $i < 28; $i++) {
        $items[] = [
            'product_id' => $product->id,
            'case_quantity' => 1,
            'rate_per_no' => 150,
            'reason' => 'Line '.$i.' returned after dealer inspection of damaged outer packing and inner seal.',
        ];
    }

    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, $items, [
        'remarks' => str_repeat('Office copy remark. ', 40),
    ]);
    $document = app(CreditNotePdfDocument::class)->build($note->fresh());
    expect($document['lines'])->toHaveCount(28)
        ->and($document['summary']['net'])->toBe((float) $note->amount);

    $pdf = Pdf::loadView('filament.resources.credit-notes.credit-note-pdf', ['document' => $document])
        ->setPaper('a4', 'portrait')
        ->setOption('isPhpEnabled', true);
    $pdf->output();

    expect($pdf->getDomPDF()->getCanvas()->get_page_count())->toBeGreaterThan(1);
    pdfAssertFitsA4($pdf);
});

it('blocks guests and users who cannot view the credit note', function (): void {
    $owner = pdfCreditEmployee(UserRole::Manager, '9400000009');
    $outsider = pdfCreditEmployee(UserRole::Manager, '9400000010');
    $production = pdfCreditEmployee(UserRole::ProductionSupervisor, '9400000011');
    $dealer = pdfCreditDealer($owner);
    $product = pdfCreditProduct();

    $factory = pdfStoreCreditNote($owner, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ], ['move_to' => CreditNote::MOVE_TO_FACTORY]);

    $rate = pdfStoreCreditNote($owner, $dealer, CreditNote::TYPE_RATE_DIFFERENCE, [
        ['product_id' => $product->id, 'quantity' => 3, 'original_rate' => 20, 'revised_rate' => 10],
    ]);

    $dealerMove = pdfStoreCreditNote($owner, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ], [
        'move_to' => CreditNote::MOVE_TO_DEALER,
        'destination_dealer_id' => pdfCreditDealer($owner, [
            'firm_name' => 'Other House',
            'mobile' => '9600000088',
        ])->id,
    ]);

    $this->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $factory->id]))
        ->assertRedirect();

    $this->flushSession();
    $this->actingAs($outsider->user)
        ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $factory->id]))
        ->assertForbidden();

    $this->flushSession();
    $this->actingAs($production->user)
        ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $rate->id]))
        ->assertForbidden();

    $this->flushSession();
    $this->actingAs($production->user)
        ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $dealerMove->id]))
        ->assertForbidden();

    $this->flushSession();
    $this->actingAs($owner->user)
        ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $factory->id]))
        ->assertOk();

    $this->flushSession();
    $this->actingAs($production->user)
        ->get(route('filament.admin.credit-notes.pdf', ['creditNote' => $factory->id]))
        ->assertOk();
});

it('places a download pdf action before the workflow buttons on the view page', function (): void {
    $admin = pdfCreditAdmin();
    $employee = pdfCreditEmployee(UserRole::Employee, '9400000012');
    $dealer = pdfCreditDealer($employee);
    $product = pdfCreditProduct();
    $note = pdfStoreCreditNote($employee, $dealer, CreditNote::TYPE_SALES_RETURN, [
        ['product_id' => $product->id, 'case_quantity' => 1, 'rate_per_no' => 150],
    ]);
    $note->approve($admin->id, 'Approved for stock');

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::actingAs($admin)
        ->test(ViewCreditNote::class, ['record' => $note->getKey()])
        ->assertSuccessful()
        ->assertSee('Download PDF')
        ->assertActionVisible('downloadPdf');

    $method = new ReflectionMethod(ViewCreditNote::class, 'getHeaderActions');
    $method->setAccessible(true);
    $names = array_map(
        fn ($action): string => $action->getName(),
        $method->invoke($page->instance()),
    );

    expect($names[0])->toBe('downloadPdf')
        ->and(array_search('downloadPdf', $names, true))->toBeLessThan(array_search('complete', $names, true))
        ->and(array_search('downloadPdf', $names, true))->toBeLessThan(array_search('reject', $names, true))
        ->and(CreditNotePdfExporter::filename($note))->toBe('Credit_Note_'.$note->credit_note_no.'.pdf');
});
