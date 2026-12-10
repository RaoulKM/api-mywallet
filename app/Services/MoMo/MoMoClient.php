<?php

namespace App\Services\MoMo;

use App\Models\MoMoApiLog;
use App\Models\MoMoOperation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client HTTP de l'API MTN MoMo (Collection + Disbursement).
 * Les clés restent côté serveur (.env) ; aucun secret n'est journalisé.
 */
class MoMoClient
{
    public function token(string $product): string
    {
        return Cache::remember("momo.token.$product", now()->addMinutes(50), function () use ($product) {
            $cfg = $this->cfg($product);
            $started = microtime(true);
            $response = Http::timeout(config('momo.timeout'))
                ->withBasicAuth($cfg['api_user'], $cfg['api_key'])
                ->withHeaders(['Ocp-Apim-Subscription-Key' => $cfg['subscription_key']])
                ->post($this->url("/$product/token/"));
            $this->log(null, $product, 'POST', "/$product/token/", null, $response, $started, redactBody: true);

            if (! $response->successful()) {
                throw new RuntimeException("MoMo $product token error: HTTP ".$response->status());
            }

            return $response->json('access_token');
        });
    }

    /** Collection : demande de paiement au payeur. Retourne true si MoMo a accepté (202). */
    public function requestToPay(MoMoOperation $op): bool
    {
        return $this->initiate($op, '/collection/v1_0/requesttopay', [
            'amount' => $this->amount($op->amount),
            'currency' => $op->currency,
            'externalId' => $op->external_id,
            'payer' => ['partyIdType' => 'MSISDN', 'partyId' => $op->msisdn],
            'payerMessage' => $op->payer_message ?? 'MyWallet',
            'payeeNote' => $op->payee_note ?? 'MyWallet',
        ]);
    }

    /** Disbursement : virement vers un numéro MoMo. */
    public function transfer(MoMoOperation $op): bool
    {
        return $this->initiate($op, '/disbursement/v1_0/transfer', [
            'amount' => $this->amount($op->amount),
            'currency' => $op->currency,
            'externalId' => $op->external_id,
            'payee' => ['partyIdType' => 'MSISDN', 'partyId' => $op->msisdn],
            'payerMessage' => $op->payer_message ?? 'MyWallet',
            'payeeNote' => $op->payee_note ?? 'MyWallet',
        ]);
    }

    /** Statut d'une opération : ['status' => PENDING|SUCCESSFUL|FAILED…, 'financialTransactionId' => …, 'reason' => …] */
    public function status(MoMoOperation $op): ?array
    {
        $path = $op->product === 'collection'
            ? "/collection/v1_0/requesttopay/{$op->reference_id}"
            : "/disbursement/v1_0/transfer/{$op->reference_id}";

        $started = microtime(true);
        try {
            $response = $this->http($op->product)->get($this->url($path));
        } catch (ConnectionException $e) {
            $this->logError($op, 'GET', $path, null, $e, $started);

            return null;
        }
        $this->log($op, $op->product, 'GET', $path, null, $response, $started);

        return $response->successful() ? $response->json() : null;
    }

    /** Solde du compte Disbursement (pour l'admin). */
    public function balance(string $product = 'disbursement'): ?array
    {
        $path = "/$product/v1_0/account/balance";
        $started = microtime(true);
        $response = $this->http($product)->get($this->url($path));
        $this->log(null, $product, 'GET', $path, null, $response, $started);

        return $response->successful() ? $response->json() : null;
    }

    private function initiate(MoMoOperation $op, string $path, array $body): bool
    {
        $headers = ['X-Reference-Id' => $op->reference_id];
        if ($cb = config('momo.callback_base_url')) {
            $headers['X-Callback-Url'] = rtrim($cb, '/')."/api/v1/momo/callback/{$op->reference_id}";
        }

        $started = microtime(true);
        try {
            $response = $this->http($op->product)->withHeaders($headers)->post($this->url($path), $body);
        } catch (ConnectionException $e) {
            $this->logError($op, 'POST', $path, $body, $e, $started);

            return false;
        }
        $this->log($op, $op->product, 'POST', $path, $body, $response, $started);

        // 202 Accepted = demande prise en compte ; 409 = même X-Reference-Id déjà reçu (idempotence) → on poursuivra par polling
        return $response->status() === 202 || $response->status() === 409;
    }

    private function http(string $product)
    {
        $cfg = $this->cfg($product);

        return Http::timeout(config('momo.timeout'))
            ->withToken($this->token($product))
            ->withHeaders([
                'X-Target-Environment' => config('momo.environment'),
                'Ocp-Apim-Subscription-Key' => $cfg['subscription_key'],
            ])->acceptJson();
    }

    private function cfg(string $product): array
    {
        $cfg = config("momo.$product");
        if (empty($cfg['subscription_key']) || empty($cfg['api_user']) || empty($cfg['api_key'])) {
            throw new RuntimeException("Identifiants MoMo $product manquants dans .env");
        }

        return $cfg;
    }

    private function url(string $path): string
    {
        return rtrim(config('momo.base_url'), '/').$path;
    }

    private function amount($amount): string
    {
        // XAF n'a pas de décimales
        return config('momo.currency') === 'XAF' ? (string) (int) round((float) $amount) : rtrim(rtrim(number_format((float) $amount, 2, '.', ''), '0'), '.');
    }

    private function log(?MoMoOperation $op, string $product, string $method, string $path, ?array $body, Response $response, float $started, bool $redactBody = false): void
    {
        MoMoApiLog::create([
            'momo_operation_id' => $op?->id,
            'product' => $product,
            'method' => $method,
            'endpoint' => $path,
            'request_body' => $body,
            'response_status' => $response->status(),
            'response_body' => $redactBody ? ['redacted' => true] : ($response->json() ?? ['raw' => mb_substr($response->body(), 0, 1000)]),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }

    private function logError(MoMoOperation $op, string $method, string $path, ?array $body, \Throwable $e, float $started): void
    {
        MoMoApiLog::create([
            'momo_operation_id' => $op->id,
            'product' => $op->product,
            'method' => $method,
            'endpoint' => $path,
            'request_body' => $body,
            'response_status' => null,
            'response_body' => ['error' => $e->getMessage()],
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
