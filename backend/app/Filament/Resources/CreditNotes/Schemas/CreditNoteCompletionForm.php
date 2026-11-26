<?php

namespace App\Filament\Resources\CreditNotes\Schemas;

use App\Models\CreditNote;
use App\Services\CreditNotes\CreditNoteChargeCalculator;
use Filament\Actions\Action;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Validation\ValidationException;

final class CreditNoteCompletionForm
{
    public static function configure(Action $action, CreditNote $creditNote): Action
    {
        $creditNote->loadMissing('dealer');

        return self::modal($action)
            ->fillForm(fn (): array => self::defaults($creditNote))
            ->form(self::components($creditNote));
    }

    public static function configureForRecord(Action $action): Action
    {
        return self::modal($action)
            ->fillForm(function (CreditNote $record): array {
                $record->loadMissing('dealer');

                return self::defaults($record);
            })
            ->form(function (CreditNote $record): array {
                $record->loadMissing('dealer');

                return self::components($record);
            });
    }

    private static function modal(Action $action): Action
    {
        return $action
            ->modalHeading('Mark Generated / Completed')
            ->modalSubmitActionLabel('Confirm & Complete')
            ->modalCancelActionLabel('Cancel')
            ->modalWidth(Width::FiveExtraLarge);
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(CreditNote $creditNote): array
    {
        $original = $creditNote->originalAmount();

        return [
            'credit_note_no' => $creditNote->credit_note_no,
            'dealer_name' => $creditNote->dealer?->firm_name,
            'original_amount' => number_format($original, 2, '.', ''),
            'charges' => [],
            'total_deduction_display' => '0.00',
            'final_net_display' => number_format($original, 2, '.', ''),
            'completion_remark' => null,
        ];
    }

    /**
     * @return list<Component>
     */
    public static function components(CreditNote $creditNote): array
    {
        $original = $creditNote->originalAmount();

        return [
            TextInput::make('credit_note_no')
                ->label('Credit Note Number')
                ->disabled()
                ->dehydrated(false),
            TextInput::make('dealer_name')
                ->label('Dealer Name')
                ->disabled()
                ->dehydrated(false),
            TextInput::make('original_amount')
                ->label('Original Credit Note Amount')
                ->prefix('₹')
                ->disabled()
                ->dehydrated(false),
            Repeater::make('charges')
                ->label('Custom Deduction Charges')
                ->schema([
                    TextInput::make('particulars')
                        ->label('Charge Name / Particulars')
                        ->maxLength(255)
                        ->required()
                        ->live(onBlur: true),
                    TextInput::make('amount')
                        ->label('Charge Amount (₹)')
                        ->prefix('₹')
                        ->numeric()
                        ->required()
                        ->minValue(0.01)
                        ->step(0.01)
                        ->live(onBlur: true),
                ])
                ->columns(2)
                ->defaultItems(0)
                ->addActionLabel('+ Add Charges')
                ->deleteAction(fn (Action $action): Action => $action->label('Remove Charge'))
                ->reorderable(false)
                ->live()
                ->afterStateUpdated(function (?array $state, Set $set) use ($original): void {
                    $totals = self::displayTotals($original, is_array($state) ? $state : []);
                    $set('total_deduction_display', $totals['total']);
                    $set('final_net_display', $totals['net']);
                })
                ->rule(function () use ($creditNote) {
                    return function (string $attribute, mixed $value, \Closure $fail) use ($creditNote): void {
                        try {
                            app(CreditNoteChargeCalculator::class)->normalize(
                                $creditNote->originalAmount(),
                                is_array($value) ? $value : [],
                            );
                        } catch (ValidationException $exception) {
                            $message = collect($exception->errors())->flatten()->first();
                            $fail(is_string($message) ? $message : 'Check the deduction charges.');
                        }
                    };
                }),
            TextInput::make('total_deduction_display')
                ->label('Total Deduction Charges')
                ->prefix('₹')
                ->disabled()
                ->dehydrated(false),
            TextInput::make('final_net_display')
                ->label('Final Net Credit Note Amount')
                ->prefix('₹')
                ->disabled()
                ->dehydrated(false),
            Textarea::make('completion_remark')
                ->label('Remarks')
                ->rows(2),
        ];
    }

    /**
     * @param  list<array<string, mixed>>|array<int|string, mixed>  $rows
     * @return array{total: string, net: string}
     */
    public static function displayTotals(float $original, array $rows): array
    {
        $total = 0.0;
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_numeric($row['amount'] ?? null)) {
                continue;
            }

            $total += round((float) $row['amount'], 2);
        }

        $total = round($total, 2);

        return [
            'total' => number_format($total, 2, '.', ''),
            'net' => number_format(round($original - $total, 2), 2, '.', ''),
        ];
    }
}
