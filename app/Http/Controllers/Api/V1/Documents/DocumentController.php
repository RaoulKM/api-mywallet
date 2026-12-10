<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Http\Controllers\Controller;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Reçus (PDF ou HTML à convertir en image côté app) et relevés (PDF/CSV). */
class DocumentController extends Controller
{
    public function receipt(Request $request, string $reference)
    {
        $format = $request->validate(['format' => 'nullable|in:pdf,html'])['format'] ?? 'pdf';
        $user = $request->user();

        $data = ['user' => $user];
        if (str_starts_with($reference, 'MW-TRF')) {
            $t = Transfer::with('sender')->where('reference', $reference)
                ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))->firstOrFail();
            $data += ['kind' => 'transfer', 'item' => $t, 'incoming' => $t->recipient_id === $user->id && $t->sender_id !== $user->id];
        } else {
            $t = SavingsTransaction::with('savingsAccount')->where('reference', $reference)->where('user_id', $user->id)->firstOrFail();
            $data += ['kind' => $t->type, 'item' => $t, 'incoming' => false];
        }

        if ($format === 'html') {
            return response()->view('documents.receipt', $data);
        }

        // compact ticket format (about 125 x 230 mm) instead of A4
        return Pdf::loadView('documents.receipt', $data)->setPaper([0, 0, 354, $data['kind'] === 'transfer' ? 652 : 540])->download('receipt-'.$reference.'.pdf');
    }

    public function statement(Request $request)
    {
        $f = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'format' => 'nullable|in:pdf,csv',
        ]);
        $user = $request->user();
        $items = app(\App\Http\Controllers\Api\V1\History\HistoryController::class)->items($user, $f)->sortBy('created_at')->values();
        $name = 'statement-mywallet-'.$f['from'].'-'.$f['to'];

        if (($f['format'] ?? 'pdf') === 'csv') {
            return response()->streamDownload(function () use ($items) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // BOM pour Excel
                fputcsv($out, array_map(fn ($k) => __("documents.$k"), ['date', 'reference', 'type', 'label', 'direction', 'amount', 'fee', 'currency', 'status']), ';');
                foreach ($items as $i) {
                    fputcsv($out, [
                        $i['created_at']->format('Y-m-d H:i'), $i['reference'], $i['type'], $i['label'],
                        __($i['direction'] === 'in' ? 'documents.credit' : 'documents.debit'), $i['amount'], $i['fee'], $i['currency'], $i['status_label'],
                    ], ';');
                }
                fclose($out);
            }, "$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return Pdf::loadView('documents.statement', [
            'user' => $user, 'items' => $items, 'from' => $f['from'], 'to' => $f['to'],
            'savings' => $user->savingsAccounts()->where('status', 'active')->get(),
        ])->setPaper('a4')->download("$name.pdf");
    }
}
