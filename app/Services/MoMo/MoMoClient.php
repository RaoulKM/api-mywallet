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
                throw new RuntimeException("MoMo $product token error: HTTP ".$response->status().' '.mb_substr($response->body(), 0, 200));
            }

            return $response->json('access_token');
        });
    }

    /** Collection: payment request to the payer. Returns [accepted (bool), failure reason or null]. */
    public function requestToPay(MoMoOperation $op): array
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

    /** Disbursement: payout to a MoMo number. Returns [accepted (bool), failure reason or null]. */
    public function transfer(MoMoOperation $op): array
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

    /**
     * Reads an operation status from MoMo.
     * Returns ['status' => PENDING|SUCCESSFUL|FAILED|..., 'financialTransactionId', 'reason', 'http' => code]
     * or ['status' => 'NOT_FOUND'] when MoMo does not know the reference, or null on a network/auth error.
     */
    public function status(MoMoOperation $op): ?array
    {
        $path = $op->product === 'collection'
            ? "/collection/v1_0/requesttopay/{$op->reference_id}"
            : "/disbursement/v1_0/transfer/{$op->reference_id}";

        $started = microtime(true);
        try {
            $response = $this->http($op->product)->get($this->url($path));
        } catch (\Throwable $e) {
            $this->logError($op, 'GET', $path, null, $e, $started);

            return null;
        }
        $this->log($op, $op->product, 'GET', $path, null, $response, $started);

        if ($response->status() === 404) {
            return ['status' => 'NOT_FOUND', 'reason' => $response->json('code') ?? 'RESOURCE_NOT_FOUND', 'http' => 404];
        }

        return $response->successful() ? [...$response->json(), 'http' => $response->status()] : null;
    }

    /**
     * Name of the MoMo account holder behind a number (KYC "basic user info").
     * Returns ['status' => 'found', 'name' => 'Awa Ngono', ...] / ['status' => 'not_found'] / ['status' => 'unavailable'].
     * Only the name is logged back: the rest of the profile (birth date, gender) is never stored.
     */
    public function accountHolder(string $msisdn): array
    {
        foreach (['disbursement', 'collection'] as $product) {
            if (! $this->isConfigured($product)) {
                continue;
            }
            $path = "/$product/v1_0/accountholder/msisdn/$msisdn/basicuserinfo";
            $started = microtime(true);
            try {
                $response = $this->http($product)->get($this->url($path));
            } catch (\Throwable) {
                continue;
            }
            $given = trim((string) $response->json('given_name'));
            $family = trim((string) $response->json('family_name'));
            $this->log(null, $product, 'GET', $path, null, $response, $started, true);

            if ($response->successful() && ($given !== '' || $family !== '')) {
                return ['status' => 'found', 'name' => trim(\Illuminate\Support\Str::title(mb_strtolower("$given $family")))];
            }
            if (in_array($response->status(), [404, 400], true)) {
                return ['status' => 'not_found'];
            }
        }

        return ['status' => 'unavailable'];
    }

    /** Account balance of a product (diagnostics / admin). Returns [http status, body]. */
    public function balance(string $product = 'disbursement'): array
    {
        $path = "/$product/v1_0/account/balance";
        $started = microtime(true);
        $response = $this->http($product)->get($this->url($path));
        $this->log(null, $product, 'GET', $path, null, $response, $started);

        return [$response->status(), $response->json() ?? $response->body()];
    }

    public function isConfigured(string $product): bool
    {
        $cfg = config("momo.$product");

        return ! empty($cfg['subscription_key']) && ! empty($cfg['api_user']) && ! empty($cfg['api_key']);
    }

    public function callbackUrl(string $referenceId): ?string
    {
        $cb = config('momo.callback_base_url');

        return $cb ? rtrim($cb, '/')."/api/v1/momo/callback/{$referenceId}" : null;
    }

    private function initiate(MoMoOperation $op, string $path, array $body): array
    {
        $headers = ['X-Reference-Id' => $op->reference_id];
        if ($cb = $this->callbackUrl($op->reference_id)) {
            $headers['X-Callback-Url'] = $cb;
        }

        $started = microtime(true);
        try {
            $response = $this->http($op->product)->withHeaders($headers)->post($this->url($path), $body);
        } catch (\Throwable $e) {
            $this->logError($op, 'POST', $path, $body, $e, $started);

            return [false, $e instanceof ConnectionException ? 'MOMO_UNREACHABLE' : 'MOMO_AUTH_ERROR'];
        }
        $this->log($op, $op->product, 'POST', $path, $body, $response, $started);

        // 202 Accepted = request taken; 409 = same X-Reference-Id already received (idempotent) -> continue by polling
        if (in_array($response->status(), [202, 409], true)) {
            return [true, null];
        }

        return [false, $response->json('code') ?? $response->json('message') ?? ('HTTP_'.$response->status())];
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
            throw new RuntimeException("Missing MoMo $product credentials in .env");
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
