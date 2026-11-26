<?php

namespace App\Http\Controllers\Admin;

use App\Exports\CreditNotes\CreditNotePdfExporter;
use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CreditNotePdfController
{
    public function __invoke(Request $request, int $creditNote, CreditNotePdfExporter $exporter): Response
    {
        $record = CreditNote::withTrashed()->findOrFail($creditNote);

        abort_unless($request->user()?->can('view', $record) ?? false, 403);

        return $exporter->download($record);
    }
}
