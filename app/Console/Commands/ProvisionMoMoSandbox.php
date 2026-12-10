<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Crée un API user + API key dans le sandbox MoMo pour un produit (collection ou disbursement). */
class ProvisionMoMoSandbox extends Command
{
    protected $signature = 'momo:provision-sandbox {product : collection|disbursement} {--callback-host=example.com}';
    protected $description = 'Generates MOMO_*_API_USER and MOMO_*_API_KEY in the MTN MoMo sandbox';

    public function handle(): int
    {
        $product = $this->argument('product');
        $key = config("momo.$product.subscription_key");
        if (! $key) {
            $this->error('Set MOMO_'.strtoupper($product).'_SUBSCRIPTION_KEY in .env first');

            return self::FAILURE;
        }
        $base = rtrim(config('momo.base_url'), '/');
        $userId = (string) Str::uuid();

        $r = Http::withHeaders(['X-Reference-Id' => $userId, 'Ocp-Apim-Subscription-Key' => $key])
            ->post("$base/v1_0/apiuser", ['providerCallbackHost' => $this->option('callback-host')]);
        if ($r->status() !== 201) {
            $this->error('API user creation failed: HTTP '.$r->status().' '.$r->body());

            return self::FAILURE;
        }
        $r = Http::withHeaders(['Ocp-Apim-Subscription-Key' => $key])->post("$base/v1_0/apiuser/$userId/apikey");
        if ($r->status() !== 201) {
            $this->error('API key creation failed: HTTP '.$r->status().' '.$r->body());

            return self::FAILURE;
        }

        $P = strtoupper($product);
        $this->info('Add to .env:');
        $this->line("MOMO_{$P}_API_USER=$userId");
        $this->line("MOMO_{$P}_API_KEY=".$r->json('apiKey'));

        return self::SUCCESS;
    }
}
