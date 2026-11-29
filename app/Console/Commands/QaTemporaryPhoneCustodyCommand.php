<?php

namespace App\Console\Commands;

use App\Services\Api\V1\Uat\TemporaryPhoneCustodyService;
use Illuminate\Console\Command;
use Throwable;

final class QaTemporaryPhoneCustodyCommand extends Command
{
    protected $signature = 'qa:phone-custody
        {--preflight : Validate scope, ownership and uniqueness without writing}
        {--apply : Save the encrypted snapshot and set the temporary phone pending verification}
        {--restore : Restore the encrypted snapshot idempotently}
        {--authorization-ref= : Leo/QA authorization reference}
        {--release=84290049 : Expected release}
        {--sha=61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa : Expected SHA}
        {--ttl=30 : Custody TTL in minutes}';

    protected $description = 'Namespaced QA custody for one synthetic user phone';

    public function handle(TemporaryPhoneCustodyService $custody): int
    {
        try {
            $modes = (int) (bool) $this->option('preflight') + (int) (bool) $this->option('apply') + (int) (bool) $this->option('restore');
            if ($modes !== 1) return $this->failCode('MODE_REQUIRED');
            $authorization = (string) ($this->option('authorization-ref') ?? '');

            if ($this->option('restore')) {
                return $this->json($custody->restore($authorization));
            }

            $phone = trim((string) stream_get_contents(STDIN));
            if ($phone === '') return $this->failCode('PHONE_INPUT_REQUIRED');
            $release = (string) $this->option('release');
            $sha = (string) $this->option('sha');
            if ($this->option('preflight')) return $this->json($custody->preflight($phone, $authorization, $release, $sha));

            return $this->json($custody->apply($phone, $authorization, $release, $sha, (int) $this->option('ttl')));
        } catch (Throwable $exception) {
            return $this->failCode($exception->getMessage());
        }
    }

    /** @param array<string, mixed> $payload */
    private function json(array $payload): int
    {
        $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }

    private function failCode(string $code): int
    {
        $this->line(json_encode(['status' => 'error', 'error_code' => $code], JSON_THROW_ON_ERROR));
        return self::FAILURE;
    }
}
