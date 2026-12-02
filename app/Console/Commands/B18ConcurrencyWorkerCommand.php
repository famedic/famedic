<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Request;

/** Internal child used only by B18ConcurrencyCommand; never exposed as HTTP. */
final class B18ConcurrencyWorkerCommand extends Command
{
    protected $signature = 'b18:worker';
    protected $description = 'Internal B18 concurrency worker';

    public function handle(): int
    {
        if (! app()->environment(['testing', 'staging']) || getenv('FAMEDIC_B18_WORKER') !== '1') {
            return $this->blocked('B18_WORKER_ENVIRONMENT_NOT_ALLOWED');
        }
        $syntheticTransport = app()->environment('testing')
            && getenv('FAMEDIC_B18_TLS_TRANSPORT') !== '1'
            && class_exists(\Tests\Support\Api\V1\Identity\LocalMachineCredentialSource::class);
        if ($syntheticTransport) {
            app()->bind(
                \App\Contracts\Api\V1\Auth\BackendCredentialSource::class,
                \Tests\Support\Api\V1\Identity\LocalMachineCredentialSource::class,
            );
        }
        try {
            $input = json_decode((string) stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($input) || ! isset($input['ready'], $input['go'], $input['run_id'], $input['worker'], $input['bearer'], $input['machine'])) {
                return $this->blocked('B18_WORKER_INPUT_INVALID');
            }
            if (! is_string($input['run_id']) || ! preg_match('/\A[a-f0-9]{16}\z/', $input['run_id'])
                || ! in_array($input['worker'], [0, 1], true)) {
                return $this->blocked('B18_WORKER_INPUT_INVALID');
            }
            file_put_contents((string) $input['ready'], 'ready', LOCK_EX);
            $deadline = microtime(true) + 15;
            while (! is_file((string) $input['go'])) {
                if (microtime(true) > $deadline) return $this->blocked('B18_WORKER_BARRIER_TIMEOUT');
                usleep(20000);
            }
            if (($input['simulate_failure'] ?? false) === true) {
                return $this->json(['status' => 599, 'error_code' => 'SIMULATED_WORKER_FAILURE']);
            }
            // Reuse the deployed transport used by Newman/QA. Staging binds
            // TlsMachinePatCredentialSource, which reads X-Consumer-Credential;
            // the synthetic header remains testing-only compatibility for the
            // isolated Docker harness.
            $server = [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$input['bearer'],
                'HTTP_X_CONSUMER_CREDENTIAL' => $input['machine'],
                // The deployed idempotency middleware requires at least eight
                // characters. Keep each concurrent worker on its own key while
                // Keep the key stable for this request, but unique per worker
                // and per command run. The deployed middleware requires at
                // least eight characters.
                'HTTP_IDEMPOTENCY_KEY' => 'b18-'.$input['run_id'].'-'.$input['worker'],
            ];
            if ($syntheticTransport) {
                $server['HTTP_X_SYNTHETIC_MACHINE_CREDENTIAL'] = $input['machine'];
            }
            $request = Request::create(
                'https://staging.famedic.com.mx/api/v1/cart/items',
                'POST',
                [],
                [],
                [],
                $server,
                json_encode([
                    'service_line' => 'medical_services',
                    'item_type' => 'membership',
                    'membership_plan_code' => 'basic_annual',
                    'quantity' => 1,
                ], JSON_THROW_ON_ERROR),
            );
            $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
            $response = $kernel->handle($request);
            $payload = json_decode($response->getContent(), true);
            $result = [
                'status' => $response->getStatusCode(),
                'error_code' => is_array($payload) ? ($payload['error']['code'] ?? null) : null,
            ];
            $kernel->terminate($request, $response);
            return $this->json($result);
        } catch (\Throwable $exception) {
            return $this->blocked('B18_WORKER_FAILED');
        }
    }

    private function json(array $payload): int
    {
        $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }

    private function blocked(string $code): int
    {
        return $this->json(['status' => 599, 'error_code' => $code]);
    }
}
