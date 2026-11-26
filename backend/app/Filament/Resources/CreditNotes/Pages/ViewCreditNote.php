<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Actions\CreditNotes\ApproveCreditNoteByProduction;
use App\Actions\CreditNotes\CompleteCreditNote;
use App\Actions\CreditNotes\RejectCreditNoteWithRemarks;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Filament\Resources\CreditNotes\Schemas\CreditNoteCompletionForm;
use App\Models\CreditNote;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewCreditNote extends ViewRecord
{
    protected static string $resource = CreditNoteResource::class;

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [
            Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->visible(fn (): bool => Gate::forUser(auth()->user())->allows('view', $record))
                ->authorize(fn (): bool => Gate::forUser(auth()->user())->allows('view', $record))
                ->url(fn (): string => route('filament.admin.credit-notes.pdf', ['creditNote' => $record->getKey()]))
                ->openUrlInNewTab(),
            Action::make('approveProduction')
                ->label('Approve Factory Return')
                ->color('success')
                ->visible(fn (): bool => Gate::forUser(auth()->user())->allows('approveAsProduction', $record))
                ->authorize(fn (): bool => Gate::forUser(auth()->user())->allows('approveAsProduction', $record))
                ->requiresConfirmation()
                ->modalHeading('Approve factory return and add stock')
                ->form([
                    Textarea::make('remark')
                        ->label('Remarks')
                        ->rows(2),
                ])
                ->action(function (array $data) use ($record): void {
                    app(ApproveCreditNoteByProduction::class)->execute(
                        $record,
                        auth()->user(),
                        $data['remark'] ?? null,
                    );

                    Notification::make()->title('Factory return approved. Stock updated.')->success()->send();
                    $this->refreshFormData(['status', 'production_approved_by', 'production_approved_at', 'stock_posted_at']);
                }),
            CreditNoteCompletionForm::configure(
                Action::make('complete')
                    ->label('Mark Generated / Completed')
                    ->color('success')
                    ->visible(fn (): bool => Gate::forUser(auth()->user())->allows('complete', $this->getRecord()))
                    ->authorize(fn (): bool => Gate::forUser(auth()->user())->allows('complete', $this->getRecord()))
                    ->action(function (array $data): void {
                        /** @var CreditNote $record */
                        $record = $this->getRecord();
                        app(CompleteCreditNote::class)->execute(
                            creditNote: $record,
                            actor: auth()->user(),
                            remark: $data['completion_remark'] ?? null,
                            charges: is_array($data['charges'] ?? null) ? $data['charges'] : [],
                        );

                        Notification::make()->title('Credit Note marked as generated.')->success()->send();

                        $record->unsetRelation('charges');
                        $this->refreshFormData([
                            'status',
                            'completed_by',
                            'completed_at',
                            'completion_remark',
                            'amount',
                            'total_deduction_charges',
                            'final_net_amount',
                        ]);
                    }),
                $record,
            ),
            Action::make('reject')
                ->label('Reject')
                ->color('danger')
                ->visible(fn (): bool => Gate::forUser(auth()->user())->allows('reject', $record))
                ->authorize(fn (): bool => Gate::forUser(auth()->user())->allows('reject', $record))
                ->modalHeading('Reject Credit Note')
                ->form([
                    Textarea::make('rejection_remark')
                        ->label('Reason / Remarks')
                        ->required()
                        ->minLength(3)
                        ->rows(3),
                ])
                ->action(function (array $data) use ($record): void {
                    app(RejectCreditNoteWithRemarks::class)->execute(
                        creditNote: $record,
                        actor: auth()->user(),
                        remark: $data['rejection_remark'],
                        rejectedByRole: CreditNote::rejectedByRoleFor(auth()->user()),
                    );

                    Notification::make()->title('Credit Note rejected.')->danger()->send();

                    $this->refreshFormData([
                        'status',
                        'rejected_by',
                        'rejected_by_role',
                        'rejected_at',
                        'rejection_remark',
                    ]);
                }),
        ];
    }
}
