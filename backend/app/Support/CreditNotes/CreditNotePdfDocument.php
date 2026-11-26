<?php

namespace App\Support\CreditNotes;

use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Dealer;
use App\Models\StockLedger;
use App\Support\IndianCurrency;
use App\Support\PublicMediaUrl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only print model for a credit note.
 * Amounts are taken from saved credit note and item columns. Missing values
 * stay "Unavailable". GST is split for display the same way sales orders
 * already print CGST and SGST (half and remainder), or as IGST when the
 * configured company state and the dealer state are both known and differ.
 */
final class CreditNotePdfDocument
{
    public const UNAVAILABLE = 'Unavailable';

    public const NOT_APPLICABLE = '—';

    /**
     * @return array<string, mixed>
     */
    public function build(CreditNote $creditNote): array
    {
        $creditNote->loadMissing([
            'dealer' => fn ($query) => $query->withTrashed(),
            'destinationDealer' => fn ($query) => $query->withTrashed(),
            'salesEmployee:id,full_name,employee_code,designation',
            'items.product' => fn ($query) => $query->withTrashed(),
            'charges',
            'approvedByUser:id,name,role,job_role,employee_id',
            'approvedByUser.employee:id,full_name,designation',
            'productionApprovedByUser:id,name,role,job_role,employee_id',
            'productionApprovedByUser.employee:id,full_name,designation',
            'completedByUser:id,name,role,job_role,employee_id',
            'completedByUser.employee:id,full_name,designation',
        ]);

        $items = $creditNote->items->values();
        $batches = $this->batchesByProduct($creditNote);
        $salesReturn = $creditNote->isSalesReturn();
        $lines = $items->map(function (CreditNoteItem $item, int $index) use ($salesReturn, $batches): array {
            return $salesReturn
                ? $this->salesReturnLine($item, $index + 1, $batches)
                : $this->rateDifferenceLine($item, $index + 1);
        })->all();

        return [
            'company' => $this->company(),
            'header' => $this->header($creditNote),
            'layout' => $salesReturn ? 'sales_return' : 'rate_difference',
            'lines' => $lines,
            'summary' => $this->summary($creditNote, $items),
            'remarks' => filled($creditNote->remarks) ? trim((string) $creditNote->remarks) : self::UNAVAILABLE,
            'timeline' => $this->timeline($creditNote),
            'rejection_reason' => $creditNote->status === CreditNote::STATUS_REJECTED
                ? (filled($creditNote->rejection_remark) ? trim((string) $creditNote->rejection_remark) : self::UNAVAILABLE)
                : null,
            'signatures' => $this->signatures($creditNote),
            'supporting' => $this->supporting($creditNote),
        ];
    }

    /**
     * @return array{name: string, address: string, gstin: string, logo: ?string}
     */
    private function company(): array
    {
        $name = trim((string) config('company.legal_name'));
        if ($name === '') {
            $name = trim((string) config('app.name', 'ParamGold ERP'));
        }

        return [
            'name' => $name !== '' ? $name : self::UNAVAILABLE,
            'address' => $this->text(config('company.address')),
            'gstin' => $this->text(config('company.gstin')),
            'logo' => $this->logoDataUri(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function header(CreditNote $creditNote): array
    {
        $showReceiving = $creditNote->isMoveToDealer();

        return [
            'number' => $this->text($creditNote->credit_note_no),
            'date' => $this->date($creditNote->credit_note_date),
            'type' => $creditNote->typeLabel(),
            'status' => $creditNote->displayStatusLabel(),
            'move_to' => $creditNote->moveToLabel() ?? self::NOT_APPLICABLE,
            'created_at' => $this->dateTime($creditNote->created_at),
            'bill_number' => $this->text($creditNote->bill_reference),
            'bill_date' => self::UNAVAILABLE,
            'employee' => $this->text($creditNote->salesEmployee?->full_name),
            'returning' => $this->party($creditNote->dealer),
            'show_receiving' => $showReceiving,
            'receiving' => $showReceiving ? $this->party($creditNote->destinationDealer) : null,
        ];
    }

    /**
     * @param  Collection<int, string>  $batches
     * @return array<string, mixed>
     */
    private function salesReturnLine(CreditNoteItem $item, int $serial, Collection $batches): array
    {
        $product = $item->product;
        $quantity = $item->total_quantity_nos !== null
            ? (float) $item->total_quantity_nos
            : ($item->quantity !== null ? (float) $item->quantity : null);
        $rate = $item->rate_per_no ?? $item->rate;
        $final = $item->final_amount ?? $item->amount;
        $batch = $batches->get($item->product_id);

        return [
            'sr' => $serial,
            'product' => $this->text($product?->product_name),
            'code_hsn' => $this->codeAndHsn($product?->product_code, $product?->hsn_code),
            'packing' => $this->text($product?->pack_size),
            'batch' => filled($batch) ? (string) $batch : self::UNAVAILABLE,
            'quantity' => $this->quantity($quantity),
            'quantity_raw' => $quantity,
            'uom' => $this->text($product?->uom),
            'rate' => $this->money($rate !== null ? (float) $rate : null),
            'discount' => $this->discount($item->discount_percentage, $item->discount_amount),
            'taxable' => $this->money($item->taxable_amount !== null ? (float) $item->taxable_amount : null),
            'gst_percent' => $this->percent($item->gst_percentage !== null ? (float) $item->gst_percentage : null),
            'gst_amount' => $this->money($item->gst_amount !== null ? (float) $item->gst_amount : null),
            'final' => $this->money($final !== null ? (float) $final : null),
            'final_raw' => $final !== null ? round((float) $final, 2) : null,
            'reason' => filled($item->reason) ? trim((string) $item->reason) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rateDifferenceLine(CreditNoteItem $item, int $serial): array
    {
        $product = $item->product;
        $final = $item->final_amount ?? $item->amount;
        $difference = ($item->original_rate !== null && $item->revised_rate !== null)
            ? round(abs((float) $item->original_rate - (float) $item->revised_rate), 2)
            : null;

        return [
            'sr' => $serial,
            'product' => $this->text($product?->product_name),
            'code_hsn' => $this->codeAndHsn($product?->product_code, $product?->hsn_code),
            'quantity' => $this->quantity($item->quantity !== null ? (float) $item->quantity : null),
            'quantity_raw' => $item->quantity !== null ? (float) $item->quantity : null,
            'uom' => $this->text($product?->uom),
            'original_rate' => $this->money($item->original_rate !== null ? (float) $item->original_rate : null),
            'revised_rate' => $this->money($item->revised_rate !== null ? (float) $item->revised_rate : null),
            'rate_difference' => $this->money($difference),
            'taxable' => $this->money($item->taxable_amount !== null ? (float) $item->taxable_amount : null),
            'gst_percent' => $this->percent($item->gst_percentage !== null ? (float) $item->gst_percentage : null),
            'gst_amount' => $this->money($item->gst_amount !== null ? (float) $item->gst_amount : null),
            'final' => $this->money($final !== null ? (float) $final : null),
            'final_raw' => $final !== null ? round((float) $final, 2) : null,
            'reason' => filled($item->reason) ? trim((string) $item->reason) : null,
        ];
    }

    /**
     * @param  Collection<int, CreditNoteItem>  $items
     * @return array<string, mixed>
     */
    private function summary(CreditNote $creditNote, Collection $items): array
    {
        $gross = $this->sumWhenComplete($items, 'base_amount');
        $discount = $this->sumWhenComplete($items, 'discount_amount');
        $taxable = $this->sumWhenComplete($items, 'taxable_amount');
        $gst = $this->sumWhenComplete($items, 'gst_amount');
        $lineTotal = round($items->sum(fn (CreditNoteItem $item): float => (float) ($item->final_amount ?? $item->amount ?? 0)), 2);
        $original = round((float) $creditNote->amount, 2);
        $creditNote->loadMissing('charges');
        $charges = $creditNote->charges
            ->map(fn ($charge): array => [
                'particulars' => (string) $charge->particulars,
                'amount' => round((float) $charge->amount, 2),
                'amount_label' => $this->money(round((float) $charge->amount, 2)),
            ])
            ->values()
            ->all();
        $deduction = $creditNote->total_deduction_charges !== null
            ? round((float) $creditNote->total_deduction_charges, 2)
            : round(array_sum(array_column($charges, 'amount')), 2);
        $net = $creditNote->final_net_amount !== null
            ? round((float) $creditNote->final_net_amount, 2)
            : round($original - $deduction, 2);
        $roundOff = round($original - $lineTotal, 2);
        $tax = $this->taxSplit($gst, $items, $creditNote->dealer?->state);

        return [
            'total_items' => $items->count(),
            'total_quantity' => $this->quantitySummary($items),
            'gross' => $gross,
            'gross_label' => $this->money($gross),
            'discount' => $discount,
            'discount_label' => $this->money($discount),
            'taxable' => $taxable,
            'taxable_label' => $this->money($taxable),
            'cgst' => $tax['cgst'],
            'cgst_label' => $tax['cgst_label'],
            'sgst' => $tax['sgst'],
            'sgst_label' => $tax['sgst_label'],
            'igst' => $tax['igst'],
            'igst_label' => $tax['igst_label'],
            'gst_mode' => $tax['mode'],
            'total_gst' => $gst,
            'total_gst_label' => $this->money($gst),
            'round_off' => $roundOff,
            'round_off_label' => $this->money($roundOff),
            'line_total' => $lineTotal,
            'original' => $original,
            'original_label' => $this->money($original),
            'charges' => $charges,
            'deduction' => $deduction,
            'deduction_label' => $this->money($deduction),
            'net' => $net,
            'net_label' => $this->money($net),
            'net_in_words' => IndianCurrency::inWords($net),
        ];
    }

    /**
     * @param  Collection<int, CreditNoteItem>  $items
     * @return array{mode: string, cgst: ?float, sgst: ?float, igst: ?float, cgst_label: string, sgst_label: string, igst_label: string}
     */
    private function taxSplit(?float $gst, Collection $items, ?string $dealerState): array
    {
        if ($gst === null) {
            return [
                'mode' => 'unavailable',
                'cgst' => null,
                'sgst' => null,
                'igst' => null,
                'cgst_label' => self::UNAVAILABLE,
                'sgst_label' => self::UNAVAILABLE,
                'igst_label' => self::UNAVAILABLE,
            ];
        }

        $interstate = $this->isInterstate($dealerState);
        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        foreach ($items as $item) {
            $lineGst = round((float) $item->gst_amount, 2);
            if ($interstate) {
                $igst += $lineGst;

                continue;
            }

            $half = round($lineGst / 2, 2);
            $cgst += $half;
            $sgst += round($lineGst - $half, 2);
        }

        $cgst = round($cgst, 2);
        $sgst = round($sgst, 2);
        $igst = round($igst, 2);

        if ($interstate) {
            return [
                'mode' => 'igst',
                'cgst' => null,
                'sgst' => null,
                'igst' => $igst,
                'cgst_label' => self::NOT_APPLICABLE,
                'sgst_label' => self::NOT_APPLICABLE,
                'igst_label' => $this->money($igst),
            ];
        }

        return [
            'mode' => 'cgst_sgst',
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => null,
            'cgst_label' => $this->money($cgst),
            'sgst_label' => $this->money($sgst),
            'igst_label' => self::NOT_APPLICABLE,
        ];
    }

    private function isInterstate(?string $dealerState): bool
    {
        $companyState = trim((string) config('company.state'));
        $dealer = trim((string) $dealerState);

        if ($companyState === '' || $dealer === '') {
            return false;
        }

        return strcasecmp($companyState, $dealer) !== 0;
    }

    /**
     * @param  Collection<int, CreditNoteItem>  $items
     */
    private function sumWhenComplete(Collection $items, string $column): ?float
    {
        if ($items->isEmpty() || $items->contains(fn (CreditNoteItem $item): bool => $item->{$column} === null)) {
            return null;
        }

        return round($items->sum(fn (CreditNoteItem $item): float => (float) $item->{$column}), 2);
    }

    /**
     * @param  Collection<int, CreditNoteItem>  $items
     */
    private function quantitySummary(Collection $items): string
    {
        if ($items->isEmpty()) {
            return self::UNAVAILABLE;
        }

        /** @var array<string, float> $groups */
        $groups = [];
        foreach ($items as $item) {
            $quantity = $item->total_quantity_nos !== null
                ? (float) $item->total_quantity_nos
                : ($item->quantity !== null ? (float) $item->quantity : null);
            if ($quantity === null) {
                return self::UNAVAILABLE;
            }

            $unit = filled($item->product?->uom) ? (string) $item->product->uom : 'unit unavailable';
            $groups[$unit] = ($groups[$unit] ?? 0) + $quantity;
        }

        $parts = [];
        foreach ($groups as $unit => $quantity) {
            $parts[] = $this->quantity($quantity).' '.$unit;
        }

        return implode(', ', $parts);
    }

    /**
     * @return Collection<int, string>
     */
    private function batchesByProduct(CreditNote $creditNote): Collection
    {
        if (! $creditNote->isSalesReturn()) {
            return collect();
        }

        return StockLedger::query()
            ->where('reference_type', CreditNote::class)
            ->where('reference_id', $creditNote->id)
            ->whereNotNull('batch_number')
            ->where('batch_number', '!=', '')
            ->orderBy('id')
            ->get(['product_id', 'batch_number'])
            ->groupBy('product_id')
            ->map(fn (Collection $rows): string => $rows
                ->pluck('batch_number')
                ->map(fn ($batch): string => trim((string) $batch))
                ->filter()
                ->unique()
                ->implode(', '));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function timeline(CreditNote $creditNote): array
    {
        return array_map(function (array $step): array {
            return [
                'label' => $this->text($step['label'] ?? null),
                'actor' => $this->text($step['actor'] ?? null),
                'role' => $this->text($step['actor_role'] ?? null),
                'at' => $this->text($step['at'] ?? null),
                'status' => $this->text($step['status_text'] ?? null),
                'remark' => filled($step['remark'] ?? null) ? trim((string) $step['remark']) : self::NOT_APPLICABLE,
            ];
        }, $creditNote->workflowTimeline());
    }

    /**
     * @return array<string, mixed>
     */
    private function signatures(CreditNote $creditNote): array
    {
        $employee = $creditNote->salesEmployee;
        $verified = [];

        if (filled($creditNote->approved_at)) {
            $verified[] = [
                'name' => $this->text($creditNote->approvedByUser?->name),
                'role' => $creditNote->displayActorRole($creditNote->approvedByUser) ?? 'Sales Manager',
                'at' => $this->dateTime($creditNote->approved_at),
            ];
        }

        if (filled($creditNote->production_approved_at)) {
            $verified[] = [
                'name' => $this->text($creditNote->productionApprovedByUser?->name),
                'role' => 'Production Manager',
                'at' => $this->dateTime($creditNote->production_approved_at),
            ];
        }

        $authorizedName = filled($creditNote->completed_at)
            ? $this->text($creditNote->completedByUser?->name)
            : '';
        $authorizedRole = filled($creditNote->completed_at)
            ? ($creditNote->displayActorRole($creditNote->completedByUser) ?? 'Admin')
            : 'Authorized Signatory';

        return [
            'prepared' => [
                'name' => $this->text($employee?->full_name),
                'role' => filled($employee?->designation) ? (string) $employee->designation : 'Sales Employee',
                'at' => $this->dateTime($creditNote->created_at),
            ],
            'verified' => $verified,
            'authorized' => [
                'name' => $authorizedName,
                'role' => $authorizedRole,
                'at' => filled($creditNote->completed_at) ? $this->dateTime($creditNote->completed_at) : '',
            ],
        ];
    }

    /**
     * @return array{present: bool, is_image: bool, src: ?string, filename: ?string, note: string}
     */
    private function supporting(CreditNote $creditNote): array
    {
        if (blank($creditNote->supporting_document_path)) {
            return [
                'present' => false,
                'is_image' => false,
                'src' => null,
                'filename' => null,
                'note' => '',
            ];
        }

        $relative = PublicMediaUrl::normalizePublicPath($creditNote->supporting_document_path);
        $filename = $relative !== null ? basename($relative) : basename((string) $creditNote->supporting_document_path);
        $absolute = $this->supportingAbsolutePath($creditNote->supporting_document_path, $relative);

        if ($absolute === null) {
            return [
                'present' => true,
                'is_image' => $creditNote->documentIsImage(),
                'src' => null,
                'filename' => $filename,
                'note' => 'Supporting document file is unavailable.',
            ];
        }

        if (! $creditNote->documentIsImage()) {
            return [
                'present' => true,
                'is_image' => false,
                'src' => null,
                'filename' => $filename,
                'note' => 'This file is not an image and cannot be printed inline.',
            ];
        }

        return [
            'present' => true,
            'is_image' => true,
            'src' => $this->imageDataUri($absolute),
            'filename' => $filename,
            'note' => '',
        ];
    }

    private function supportingAbsolutePath(?string $path, ?string $relative): ?string
    {
        if ($relative !== null && Storage::disk('public')->exists($relative)) {
            return Storage::disk('public')->path($relative);
        }

        if (filled($path) && is_file($path)) {
            return $path;
        }

        return null;
    }

    private function imageDataUri(string $absolute): ?string
    {
        $binary = @file_get_contents($absolute);
        if ($binary === false || $binary === '') {
            return null;
        }

        $mime = mime_content_type($absolute) ?: 'image/jpeg';
        if (! function_exists('imagecreatefromstring') || strlen($binary) < 250000) {
            return 'data:'.$mime.';base64,'.base64_encode($binary);
        }

        $source = @imagecreatefromstring($binary);
        if ($source === false) {
            return 'data:'.$mime.';base64,'.base64_encode($binary);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(900 / max($width, 1), 700 / max($height, 1), 1);
        if ($scale >= 1) {
            imagedestroy($source);

            return 'data:'.$mime.';base64,'.base64_encode($binary);
        }

        $newWidth = max(1, (int) floor($width * $scale));
        $newHeight = max(1, (int) floor($height * $scale));
        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        ob_start();
        imagejpeg($canvas, null, 72);
        $resized = ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        if (! is_string($resized) || $resized === '') {
            return 'data:'.$mime.';base64,'.base64_encode($binary);
        }

        return 'data:image/jpeg;base64,'.base64_encode($resized);
    }

    private function logoDataUri(): ?string
    {
        $configured = trim((string) config('company.logo'));
        $candidates = [];

        if ($configured !== '') {
            $candidates[] = $this->isAbsolutePath($configured) ? $configured : public_path($configured);
            $candidates[] = storage_path('app/public/'.ltrim($configured, '/\\'));
        }

        foreach ([
            public_path('images/company-logo.png'),
            public_path('images/logo.png'),
            public_path('logo.png'),
        ] as $fallback) {
            $candidates[] = $fallback;
        }

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $this->imageDataUri($path);
            }
        }

        return null;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
    }

    /**
     * @return array{name: string, address: string, gstin: string}
     */
    private function party(?Dealer $dealer): array
    {
        if ($dealer === null) {
            return [
                'name' => self::UNAVAILABLE,
                'address' => self::UNAVAILABLE,
                'gstin' => self::UNAVAILABLE,
            ];
        }

        $address = collect([
            $dealer->address,
            $dealer->village,
            $dealer->taluka,
            $dealer->district,
            $dealer->state,
            $dealer->pincode,
        ])->map(fn ($part): string => trim((string) $part))
            ->filter()
            ->implode(', ');

        return [
            'name' => $this->text($dealer->firm_name),
            'address' => $address !== '' ? $address : self::UNAVAILABLE,
            'gstin' => $this->text($dealer->gst_no),
        ];
    }

    private function codeAndHsn(?string $code, ?string $hsn): string
    {
        $codeText = filled($code) ? trim((string) $code) : '';
        $hsnText = filled($hsn) ? trim((string) $hsn) : '';

        if ($codeText !== '' && $hsnText !== '') {
            return $codeText.' / '.$hsnText;
        }

        if ($codeText !== '') {
            return $codeText;
        }

        return $hsnText !== '' ? $hsnText : self::UNAVAILABLE;
    }

    private function discount(mixed $percentage, mixed $amount): string
    {
        if ($percentage === null && $amount === null) {
            return self::UNAVAILABLE;
        }

        $percent = $percentage !== null ? $this->percent((float) $percentage) : self::UNAVAILABLE;
        $money = $amount !== null ? $this->money((float) $amount) : self::UNAVAILABLE;

        return $percent.' / '.$money;
    }

    private function text(mixed $value): string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : self::UNAVAILABLE;
    }

    private function date(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::UNAVAILABLE;
        }

        return Carbon::parse($value)->timezone('Asia/Kolkata')->format('d M Y');
    }

    private function dateTime(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::UNAVAILABLE;
        }

        return Carbon::parse($value)->timezone('Asia/Kolkata')->format('d M Y, h:i A');
    }

    private function quantity(?float $value): string
    {
        if ($value === null) {
            return self::UNAVAILABLE;
        }

        $rounded = round($value, 3);
        if (abs($rounded - round($rounded)) < 0.0001) {
            return (string) (int) round($rounded);
        }

        return rtrim(rtrim(number_format($rounded, 3, '.', ''), '0'), '.');
    }

    private function percent(?float $value): string
    {
        if ($value === null) {
            return self::UNAVAILABLE;
        }

        $rounded = round($value, 2);
        if (abs($rounded - (int) $rounded) < 0.001) {
            return ((int) $rounded).'%';
        }

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.').'%';
    }

    private function money(?float $value): string
    {
        if ($value === null) {
            return self::UNAVAILABLE;
        }

        return str_replace(
            ["\u{20B9}", '₹'],
            '',
            IndianCurrency::formatExact($value),
        );
    }
}
