<?php

namespace App\Filament\Resources\CreditNotes\Schemas;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\CreditNote;
use App\Services\Dealers\DealerLedgerPostingService;
use App\Support\IndianCurrency;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Support\HtmlString;

class CreditNoteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Credit Note Overview')
                    ->columns([
                        'default' => 1,
                        'md' => 2,
                        'xl' => 3,
                    ])
                    ->schema([
                        TextEntry::make('credit_note_no')
                            ->label('Credit Note No')
                            ->weight(FontWeight::SemiBold),
                        TextEntry::make('type')
                            ->label('Type')
                            ->formatStateUsing(fn (?string $state, CreditNote $record): string => $record->typeLabel()),
                        TextEntry::make('move_to')
                            ->label('Move To')
                            ->placeholder('—')
                            ->formatStateUsing(fn (?string $state, CreditNote $record): string => $record->moveToLabel() ?: '—')
                            ->visible(fn (CreditNote $record): bool => $record->isSalesReturn()),
                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (string $state, CreditNote $record): string => $record->displayStatusLabel())
                            ->color(fn (string $state): string => CreditNote::statusColor($state)),
                        TextEntry::make('credit_note_date')
                            ->label('Credit Note Date')
                            ->date('d M Y'),
                        TextEntry::make('bill_reference')->label('Invoice / Bill Reference'),
                        TextEntry::make('amount')->money('INR')->weight(FontWeight::SemiBold),
                        TextEntry::make('dealer.firm_name')->label('Returning Dealer'),
                        TextEntry::make('destinationDealer.firm_name')
                            ->label('Destination Dealer')
                            ->placeholder('—')
                            ->visible(fn (CreditNote $record): bool => $record->isMoveToDealer()),
                        TextEntry::make('linkedOrder.order_no')
                            ->label('Billing Order')
                            ->placeholder('—')
                            ->visible(fn (CreditNote $record): bool => $record->isMoveToDealer())
                            ->formatStateUsing(fn (?string $state, CreditNote $record): string => $record->linkedOrder?->shortOrderNo() ?: '—')
                            ->url(fn (CreditNote $record): ?string => $record->linkedOrder
                                ? OrderResource::getUrl('view', ['record' => $record->linkedOrder])
                                : null),
                        TextEntry::make('linkedSourceOrder.order_no')
                            ->label('Credit Note Order')
                            ->placeholder('—')
                            ->visible(fn (CreditNote $record): bool => $record->isMoveToDealer())
                            ->formatStateUsing(fn (?string $state, CreditNote $record): string => $record->linkedSourceOrder?->shortOrderNo() ?: '—')
                            ->url(fn (CreditNote $record): ?string => $record->linkedSourceOrder
                                ? OrderResource::getUrl('view', ['record' => $record->linkedSourceOrder])
                                : null),
                        TextEntry::make('salesEmployee.full_name')->label('Sales Employee')->placeholder('-'),
                        TextEntry::make('created_at')->label('Created At')->dateTime('d M Y h:i A')->timezone('Asia/Kolkata'),
                        TextEntry::make('remarks')
                            ->label('Remarks')
                            ->placeholder('-')
                            ->columnSpanFull(),
                        ImageEntry::make('supporting_document_path')
                            ->label('Supporting Document')
                            ->disk('public')
                            ->visibility('public')
                            ->getStateUsing(fn (CreditNote $record): ?string => $record->documentUrl())
                            ->url(fn (CreditNote $record): ?string => $record->documentUrl())
                            ->openUrlInNewTab()
                            ->imageHeight(240)
                            ->visible(fn (CreditNote $record): bool => filled($record->supporting_document_path) && $record->documentIsImage())
                            ->columnSpanFull(),
                        TextEntry::make('supporting_document_path')
                            ->label('Supporting Document')
                            ->formatStateUsing(fn (?string $state, CreditNote $record): string => filled($record->documentUrl()) ? 'View document' : '—')
                            ->url(fn (CreditNote $record): ?string => $record->documentUrl())
                            ->openUrlInNewTab()
                            ->visible(fn (CreditNote $record): bool => filled($record->supporting_document_path) && ! $record->documentIsImage())
                            ->columnSpanFull(),
                    ]),
                Section::make('Line Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->schema([
                                TextEntry::make('product.product_name')->label('Product'),
                                TextEntry::make('product.product_code')->label('Code'),
                                TextEntry::make('case_quantity')
                                    ->label('Cases')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->case_quantity)),
                                TextEntry::make('quantity')->numeric(3),
                                TextEntry::make('rate')
                                    ->label('Rate')
                                    ->money('INR')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->rate)),
                                TextEntry::make('discount_percentage')
                                    ->label('Discount %')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->discount_percentage)),
                                TextEntry::make('gst_percentage')
                                    ->label('GST %')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->gst_percentage)),
                                TextEntry::make('original_rate')
                                    ->label('Original Rate')
                                    ->money('INR')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->original_rate)),
                                TextEntry::make('revised_rate')
                                    ->label('Revised Rate')
                                    ->money('INR')
                                    ->placeholder('—')
                                    ->visible(fn ($record): bool => filled($record?->revised_rate)),
                                TextEntry::make('amount')->money('INR'),
                                TextEntry::make('reason')->label('Reason')->placeholder('-')->columnSpanFull(),
                            ])
                            ->columns([
                                'default' => 1,
                                'md' => 3,
                            ]),
                    ]),
                Section::make('Deduction Charges & Final Amount')
                    ->visible(fn (CreditNote $record): bool => $record->status === CreditNote::STATUS_COMPLETED)
                    ->schema([
                        TextEntry::make('amount')
                            ->label('Original Credit Note Amount')
                            ->formatStateUsing(fn ($state): string => IndianCurrency::formatExact($state)),
                        TextEntry::make('no_charges')
                            ->label('Charges')
                            ->state('No deduction charges recorded.')
                            ->visible(fn (CreditNote $record): bool => $record->charges->isEmpty()),
                        RepeatableEntry::make('charges')
                            ->label('Charges')
                            ->visible(fn (CreditNote $record): bool => $record->charges->isNotEmpty())
                            ->schema([
                                TextEntry::make('particulars')->label('Charge Name / Particulars'),
                                TextEntry::make('amount')
                                    ->label('Charge Amount')
                                    ->formatStateUsing(fn ($state): string => IndianCurrency::formatExact($state)),
                            ])
                            ->columns(2),
                        TextEntry::make('total_deduction_charges')
                            ->label('Total Deduction Charges')
                            ->placeholder('Not recorded')
                            ->formatStateUsing(fn ($state): string => $state === null ? 'Not recorded' : IndianCurrency::formatExact($state)),
                        TextEntry::make('final_net_amount')
                            ->label('Final Net Credit Note Amount')
                            ->placeholder('Not recorded')
                            ->formatStateUsing(fn ($state): string => $state === null ? 'Not recorded' : IndianCurrency::formatExact($state)),
                        TextEntry::make('ledger_posting_amount')
                            ->label('Dealer Ledger Posting Amount')
                            ->state(function (CreditNote $record): string {
                                $posted = app(DealerLedgerPostingService::class)->postedCreditAmount($record);

                                return $posted === null ? 'Not posted' : IndianCurrency::formatExact($posted);
                            }),
                        TextEntry::make('completedByUser.name')
                            ->label('Completed By')
                            ->placeholder('—'),
                        TextEntry::make('completed_at')
                            ->label('Completed Date and Time')
                            ->dateTime('d M Y, h:i A')
                            ->placeholder('—'),
                    ])
                    ->columns([
                        'default' => 1,
                        'md' => 2,
                    ]),
                Section::make('Approval Timeline')
                    ->schema([
                        TextEntry::make('workflow_timeline')
                            ->hiddenLabel()
                            ->html()
                            ->state(fn (CreditNote $record): string => 'workflow')
                            ->formatStateUsing(fn ($state, CreditNote $record): HtmlString => new HtmlString(
                                view('filament.resources.credit-notes.partials.credit-note-workflow-timeline', [
                                    'steps' => $record->workflowTimeline(),
                                ])->render()
                            ))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
