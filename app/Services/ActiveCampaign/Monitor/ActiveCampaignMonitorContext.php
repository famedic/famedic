<?php

namespace App\Services\ActiveCampaign\Monitor;

use Illuminate\Support\Str;

class ActiveCampaignMonitorContext
{
    /** @var list<array<string, mixed>> */
    private array $stack = [];

    /**
     * @param  array<string, mixed>  $context
     */
    public function push(array $context): void
    {
        if (! isset($context['correlation_id']) || ! is_string($context['correlation_id']) || $context['correlation_id'] === '') {
            $context['correlation_id'] = (string) Str::uuid();
        }

        $this->stack[] = $context;
    }

    public function pop(): void
    {
        array_pop($this->stack);
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        if ($this->stack === []) {
            return [
                'correlation_id' => (string) Str::uuid(),
                'business_event' => 'unspecified',
                'origin' => 'http_client',
            ];
        }

        return $this->stack[array_key_last($this->stack)];
    }

    public function hasContext(): bool
    {
        return $this->stack !== [];
    }

    /**
     * @template T
     * @param  array<string, mixed>  $context
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(array $context, callable $callback): mixed
    {
        $this->push($context);

        try {
            return $callback();
        } finally {
            $this->pop();
        }
    }
}
