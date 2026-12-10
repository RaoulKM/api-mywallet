<?php

namespace App\Console\Commands;

use App\Models\MoMoApiLog;
use App\Models\MoMoOperation;
use App\Services\MoMo\MoMoClient;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * End-to-end MoMo check: configuration, tokens, balances, a real test payment
 * (requesttopay) and payout (transfer) in the sandbox, status polling, queue health
 * and the operations still stuck in PENDING. Every MoMo response is printed.
 *
 *   php artisan momo:diagnose
 *   php artisan momo:diagnose --pay=46733123454 --amount=100     (sandbox test numbers, see guide)
 *   php artisan momo:diagnose --payout=46733123450
 *   php artisan momo:diagnose --fix-stuck                          (re-check stuck operations now)
 */
class DiagnoseMoMo extends Command
{
    protected $signature = 'momo:diagnose {--pay= : MSISDN to send a test requesttopay to} {--payout= : MSISDN to send a test transfer to} {--amount=100} {--wait=40 : seconds to poll a test operation} {--fix-stuck : re-check every PENDING operation now}';
    protected $description = 'Checks the MTN MoMo connection and prints every response';

    private int $problems = 0;

    public function handle(MoMoClient $client, MoMoOperationService $service): int
    {
        $this->section('1. Configuration');
        $env = config('momo.environment');
        $this->kv('Target environment', $env);
        $this->kv('Base URL', config('momo.base_url'));
        $this->kv('Currency', config('momo.currency'));
        if ($env === 'sandbox' && config('momo.currency') !== 'EUR') {
            $this->bad('The sandbox only accepts EUR: set MOMO_CURRENCY=EUR (XAF is for production).');
        }
        if ($env !== 'sandbox' && str_contains(config('momo.base_url'), 'sandbox')) {
            $this->bad('Production environment but sandbox URL: set MOMO_BASE_URL to the production URL.');
        }
        $this->kv('Callback base URL', config('momo.callback_base_url') ?: '(none: polling only)');
        $this->kv('Poll interval', config('momo.poll_interval').' s');
        $this->kv('Approval timeout', \App\Support\Settings::get('momo.poll_timeout_minutes', 5).' min');

        $this->section('2. Queue worker and scheduler');
        $queue = config('queue.default');
        $this->kv('QUEUE_CONNECTION', $queue);
        if ($queue === 'sync') {
            $this->warn('  sync queue: polling runs inside the HTTP request. Use "database" + "php artisan queue:work" instead.');
        }
        if ($queue === 'database') {
            try {
                $waiting = DB::table(config('queue.connections.database.table', 'jobs'))->count();
                $oldest = DB::table(config('queue.connections.database.table', 'jobs'))->min('created_at');
                $this->kv('Jobs waiting', $waiting);
                if ($waiting > 0 && $oldest && $oldest < now()->subMinute()->timestamp) {
                    $this->bad('Jobs are waiting for more than a minute: "php artisan queue:work" is NOT running.');
                }
                $failed = DB::table('failed_jobs')->count();
                $this->kv('Failed jobs', $failed);
                if ($failed > 0) {
                    $this->warn('  See them with: php artisan queue:failed');
                }
            } catch (\Throwable $e) {
                $this->bad('Cannot read the jobs table: '.$e->getMessage());
            }
        }
        $this->line('  Tip: "php artisan schedule:work" must also run (it re-checks PENDING operations every minute).');

        foreach (['collection', 'disbursement'] as $product) {
            $this->section('3. '.ucfirst($product));
            if (! $client->isConfigured($product)) {
                $this->bad("Keys missing: MOMO_".strtoupper($product).'_SUBSCRIPTION_KEY / _API_USER / _API_KEY'
                    .($product === 'disbursement' ? ' → withdrawals, transfer payouts and refunds will fail.' : ' → deposits and transfers cannot start.'));
                continue;
            }
            Cache::forget("momo.token.$product");
            try {
                $client->token($product);
                $this->good('Token OK');
            } catch (\Throwable $e) {
                $this->bad('Token refused: '.$e->getMessage());
                $this->line('  → Check the API user/key (sandbox: php artisan momo:provision-sandbox '.$product.') and the subscription key of THIS product.');
                continue;
            }
            try {
                [$status, $body] = $client->balance($product);
                $this->kv('Balance', "HTTP $status ".json_encode($body));
            } catch (\Throwable $e) {
                $this->bad('Balance call failed: '.$e->getMessage());
            }
        }

        if ($msisdn = $this->option('pay')) {
            $this->section('4. Test payment (requesttopay)');
            $this->probe($client, 'collection', $msisdn);
        }
        if ($msisdn = $this->option('payout')) {
            $this->section('5. Test payout (transfer)');
            $this->probe($client, 'disbursement', $msisdn);
        }

        $this->section('6. Operations still pending');
        $stuck = MoMoOperation::whereNotIn('status', MoMoOperation::FINAL_STATUSES)->orderBy('id')->limit(30)->get();
        if ($stuck->isEmpty()) {
            $this->good('None');
        }
        foreach ($stuck as $op) {
            $last = MoMoApiLog::where('momo_operation_id', $op->id)->latest('id')->first();
            $this->line(sprintf('  #%d %s %s %s %s since %s, polled %d×, last MoMo answer: %s',
                $op->id, $op->product, $op->external_id, $op->msisdn, $op->status,
                $op->created_at->format('d/m H:i'), $op->poll_count,
                $last ? 'HTTP '.($last->response_status ?? '—').' '.mb_substr(json_encode($last->response_body), 0, 160) : 'none'));
            if ($this->option('fix-stuck')) {
                try {
                    $op = $service->refresh($op);
                    $this->line("     → now {$op->status}".($op->reason ? " ({$op->reason})" : ''));
                } catch (\Throwable $e) {
                    $this->bad('     → refresh failed: '.$e->getMessage());
                }
            }
        }
        if ($stuck->isNotEmpty() && ! $this->option('fix-stuck')) {
            $this->line('  Run with --fix-stuck to re-check them now.');
        }

        $this->newLine();
        $this->problems ? $this->error("{$this->problems} problem(s) found.") : $this->info('All checks passed.');

        return $this->problems ? self::FAILURE : self::SUCCESS;
    }

    /** Sends a raw test request, then polls its status and prints each response. Nothing is written to the wallet. */
    private function probe(MoMoClient $client, string $product, string $msisdn): void
    {
        if (! $client->isConfigured($product)) {
            $this->bad('Keys missing for '.$product);

            return;
        }
        $ref = (string) Str::uuid();
        $base = rtrim(config('momo.base_url'), '/');
        $path = $product === 'collection' ? '/collection/v1_0/requesttopay' : '/disbursement/v1_0/transfer';
        $party = $product === 'collection' ? 'payer' : 'payee';
        $body = [
            'amount' => (string) $this->option('amount'),
            'currency' => config('momo.currency'),
            'externalId' => 'DIAG-'.now()->format('His'),
            $party => ['partyIdType' => 'MSISDN', 'partyId' => preg_replace('/\D/', '', $msisdn)],
            'payerMessage' => 'MyWallet test',
            'payeeNote' => 'MyWallet test',
        ];
        $http = fn () => Http::timeout(config('momo.timeout'))->withToken($client->token($product))->withHeaders([
            'X-Target-Environment' => config('momo.environment'),
            'Ocp-Apim-Subscription-Key' => config("momo.$product.subscription_key"),
        ])->acceptJson();

        $this->kv('X-Reference-Id', $ref);
        $this->kv('Request', json_encode($body));
        $r = $http()->withHeaders(['X-Reference-Id' => $ref])->post($base.$path, $body);
        $this->kv('Response', 'HTTP '.$r->status().' '.($r->body() ?: '(empty)'));
        if ($r->status() !== 202) {
            $this->bad('MoMo did not accept the request (expected HTTP 202).');

            return;
        }
        $this->good('Accepted (202). Polling the status…');

        $deadline = now()->addSeconds((int) $this->option('wait'));
        do {
            sleep(3);
            $s = $http()->get("$base$path/$ref");
            $status = $s->json('status') ?? '?';
            $this->line('  '.now()->format('H:i:s').'  HTTP '.$s->status().'  '.$s->body());
        } while (in_array($status, ['PENDING', 'ONGOING', '?'], true) && now()->lt($deadline));

        in_array($status, ['SUCCESSFUL', 'FAILED', 'REJECTED', 'TIMEOUT', 'EXPIRED'], true)
            ? $this->good("Final status received: $status (exchange works)")
            : $this->warn("  Still $status after {$this->option('wait')} s (normal for test numbers that stay pending).");
    }

    private function section(string $t): void
    {
        $this->newLine();
        $this->line("<options=bold>$t</>");
    }

    private function kv(string $k, $v): void
    {
        $this->line(sprintf('  %-20s %s', $k, $v));
    }

    private function good(string $m): void
    {
        $this->line("  <fg=green>✔</> $m");
    }

    private function bad(string $m): void
    {
        $this->problems++;
        $this->line("  <fg=red>✘</> $m");
    }
}
