<?php

namespace App\Exports\CreditNotes;

use App\Models\CreditNote;
use App\Support\CreditNotes\CreditNotePdfDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class CreditNotePdfExporter
{
    public function __construct(
        private readonly CreditNotePdfDocument $document = new CreditNotePdfDocument,
    ) {}

    public function download(CreditNote $creditNote): Response
    {
        $pdf = Pdf::loadView('filament.resources.credit-notes.credit-note-pdf', [
            'document' => $this->document->build($creditNote),
        ]);
        $pdf->setPaper('a4', 'portrait');
        $pdf->setOption('isPhpEnabled', true);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('defaultFont', 'DejaVu Sans');

        $binary = $pdf->output();
        if ($binary === '' || ! str_starts_with($binary, '%PDF')) {
            Log::error('Credit Note PDF generation produced invalid binary', [
                'credit_note_id' => $creditNote->id,
                'credit_note_no' => $creditNote->credit_note_no,
                'size' => strlen($binary),
            ]);
            abort(500, 'Failed to generate Credit Note PDF.');
        }

        $filename = self::filename($creditNote);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                'attachment',
                $filename,
                'Credit_Note.pdf',
            ),
            'Content-Length' => (string) strlen($binary),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function filename(CreditNote $creditNote): string
    {
        $number = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $creditNote->credit_note_no) ?: 'credit-note';

        return 'Credit_Note_'.$number.'.pdf';
    }
}
