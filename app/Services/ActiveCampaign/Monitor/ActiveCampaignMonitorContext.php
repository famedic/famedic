<?php

namespace App\Services\ActiveCampaign\Monitor;

use Illuminate\Support\Str;

class ActiveCampaignMonitorContext
{
    /** @var list<array<string, mixed>> */
    private array $stack = [];

    private ?string $fallbackCorrelationId = null;

    /**
     * @param  array<string, mixed>  $context
     */
    public function push(array $context): void
    {
        if (! isset($context['correlation_id']) || ! is_string($context['correlation_id']) || $context['correlation_id'] === '') {
            $parent = $this->stack !== [] ? ($this->stack[array_key_last($this->stack)]['correlation_id'] ?? null) : null;
            $context['correlation_id'] = $parent ?: ($this->fallbackCorrelationId ?: (string) Str::uuid());
        }

        $this->fallbackCorrelationId ??= $context['correlation_id'];
        $this->stack[] = $context;
    }

    public function pop(): void
    {
        array_pop($this->stack);
    }

    /**
     * Completa el marco actual sin reemplazar el correlation_id ni borrar IDs ya conocidos.
     *
     * @param  array<string, mixed>  $context
     */
    public function merge(array $context): void
    {
        unset($context['correlation_id']);

        if ($this->stack === []) {
            if (! isset($context['business_event'])) {
                $context['business_event'] = 'unspecified';
            }
            $this->push($context);

            return;
        }

        $index = array_key_last($this->stack);
        foreach ($context as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $current = $this->stack[$index][$key] ?? null;
            if ($current === null || $current === '') {
                $this->stack[$index][$key] = $value;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        if ($this->stack !== []) {
            return $this->stack[array_key_last($this->stack)];
        }

        $this->fallbackCorrelationId ??= (string) Str::uuid();

        return [
            'correlation_id' => $this->fallbackCorrelationId,
            'business_event' => 'unspecified',
            'origin' => 'http_client',
        ];
    }

    public function hasContext(): bool
    {
        return $this->stack !== [];
    }

    public function reset(): void
    {
        $this->stack = [];
        $this->fallbackCorrelationId = null;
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
