<?php

namespace App\Actions\CreditNotes;

use App\Models\CreditNote;
use App\Models\User;
use App\Services\CreditNotes\CreditNoteChargeCalculator;
use App\Services\Dealers\DealerLedgerPostingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CompleteCreditNote
{
    public function __construct(
        private readonly CreditNoteChargeCalculator $charges,
        private readonly DealerLedgerPostingService $ledger,
    ) {}

    /**
     * @param  list<array<string, mixed>>|array<int|string, mixed>  $charges
     */
    public function execute(CreditNote $creditNote, User $actor, ?string $remark = null, array $charges = []): CreditNote
    {
        if (! Gate::forUser($actor)->allows('complete', $creditNote)) {
            throw new AuthorizationException('You are not authorized to complete this Credit Note.');
        }

        $this->charges->normalize($creditNote->originalAmount(), $charges);

        return DB::transaction(function () use ($creditNote, $actor, $remark, $charges): CreditNote {
            /** @var CreditNote $locked */
            $locked = CreditNote::query()->whereKey($creditNote->id)->lockForUpdate()->firstOrFail();

            if (! Gate::forUser($actor)->allows('complete', $locked)) {
                throw new AuthorizationException('You are not authorized to complete this Credit Note.');
            }

            if (! $locked->canBeCompleted()) {
                throw ValidationException::withMessages([
                    'status' => 'Only manager-approved Credit Notes can be completed.',
                ]);
            }

            $normalized = $this->charges->normalize($locked->originalAmount(), $charges);

            $locked->charges()->delete();
            foreach ($normalized['charges'] as $index => $charge) {
                $locked->charges()->create([
                    'particulars' => $charge['particulars'],
                    'amount' => $charge['amount'],
                    'sort_order' => $index + 1,
                ]);
            }

            $locked->update([
                'total_deduction_charges' => $normalized['total'],
                'final_net_amount' => $normalized['net'],
            ]);

            $locked->complete($actor->id, $remark);
            $completed = $locked->fresh() ?? $locked;

            $this->ledger->syncCompletedCreditNote($completed, $normalized['net']);

            return $completed->fresh(['charges', 'completedByUser', 'dealer']) ?? $completed;
        });
    }
}
