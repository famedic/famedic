<?php

namespace App\Services\ActiveCampaign\Monitor;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class ActiveCampaignMonitoredHttpClient
{
    public function __construct(
        private string $baseUrl,
        private string $apiKey,
        private ActiveCampaignActivityRecorder $recorder,
    ) {
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $url, array $query = []): Response
    {
        return $this->send('GET', $url, $query);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $url, array $data = []): Response
    {
        return $this->send('POST', $url, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function delete(string $url, array $data = []): Response
    {
        return $this->send('DELETE', $url, $data);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    public function postForm(string $absoluteUrl, array $form): Response
    {
        $started = hrtime(true);

        try {
            $response = Http::asForm()->post($absoluteUrl, $form);
            $this->maybeRecord('POST', $absoluteUrl, $this->redactForm($form), $response, $this->elapsedMs($started), null);

            return $response;
        } catch (Throwable $e) {
            $this->maybeRecord('POST', $absoluteUrl, $this->redactForm($form), null, $this->elapsedMs($started), $e);
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $method, string $url, array $data): Response
    {
        $started = hrtime(true);
        $endpoint = rtrim($this->baseUrl, '/').'/api/3/'.ltrim($url, '/');

        try {
            $pending = Http::withHeaders([
                'Api-Token' => $this->apiKey,
                'Accept' => 'application/json',
            ])->baseUrl($this->baseUrl.'/api/3');

            $response = match ($method) {
                'GET' => $pending->get($url, $data),
                'POST' => $pending->post($url, $data),
                'DELETE' => $pending->delete($url, $data),
                default => $pending->send($method, $url, ['json' => $data]),
            };

            $this->maybeRecord($method, $endpoint, $data, $response, $this->elapsedMs($started), null);

            return $response;
        } catch (Throwable $e) {
            $this->maybeRecord($method, $endpoint, $data, null, $this->elapsedMs($started), $e);
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function maybeRecord(string $method, string $endpoint, array $payload, ?Response $response, int $durationMs, ?Throwable $exception): void
    {
        if (! $this->recorder->shouldLogRequest($method) && $exception === null) {
            return;
        }

        if (! $this->recorder->enabled()) {
            return;
        }

        $body = null;
        $status = null;
        if ($response) {
            $status = $response->status();
            $body = $response->json() ?? $response->body();
        }

        $category = null;
        $message = $exception?->getMessage();
        if ($exception) {
            $category = str_contains(strtolower($message ?? ''), 'timed out') ? 'timeout' : 'connection_error';
        }

        $this->recorder->recordHttp($method, $endpoint, $payload, $status, $body, $durationMs, $message, $category);
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function redactForm(array $form): array
    {
        if (isset($form['key'])) {
            $form['key'] = '[redacted]';
        }

        return $form;
    }

    private function elapsedMs(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
