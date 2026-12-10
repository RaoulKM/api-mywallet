<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;

/** Simule l'API MoMo. $statuses : statut renvoyé au GET pour chaque produit (ou séquence). */
trait MoMoFake
{
    protected function fakeMoMo(array|string $collection = 'SUCCESSFUL', array|string $disbursement = 'SUCCESSFUL'): void
    {
        $seq = function (array|string $statuses) {
            $s = Http::sequence();
            foreach ((array) $statuses as $st) {
                $s->push(['status' => $st, 'financialTransactionId' => (string) random_int(1e8, 1e9), 'reason' => $st === 'FAILED' ? 'INTERNAL_PROCESSING_ERROR' : null]);
            }

            return $s->whenEmpty(Http::response(['status' => last((array) $statuses)]));
        };

        Http::fake([
            '*/collection/token/' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/disbursement/token/' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/collection/v1_0/requesttopay' => Http::response(null, 202),
            '*/disbursement/v1_0/transfer' => Http::response(null, 202),
            '*/collection/v1_0/requesttopay/*' => $seq($collection),
            '*/disbursement/v1_0/transfer/*' => $seq($disbursement),
        ]);
    }
}
