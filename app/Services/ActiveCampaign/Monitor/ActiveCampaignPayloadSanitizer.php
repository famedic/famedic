<?php

namespace App\Services\ActiveCampaign\Monitor;

use Illuminate\Support\Str;

class ActiveCampaignPayloadSanitizer
{
    /** @var list<string> */
    private const DENIED_KEYS = [
        'api-token', 'api_token', 'apitoken', 'token', 'access_token', 'refresh_token',
        'authorization', 'cookie', 'cookies', 'password', 'password_confirmation',
        'otp', 'otp_code', 'secret', 'event_key', 'key', 'card', 'card_number',
        'cvv', 'cvc', 'pan', 'pdf', 'base64', 'expediente', 'clinical', 'diagnosis',
        'resultado', 'resultados_laboratorio', 'lab_results',
    ];

    /** @var list<string> */
    private const MASK_KEYS = [
        'email', 'phone', 'first_name', 'firstname', 'last_name', 'lastname',
        'firstName', 'lastName', 'paternal_lastname', 'maternal_lastname',
        'name', 'full_name',
    ];

    /** @var list<string> */
    private const REDACT_VALUE_KEYS = [
        'birth_date', 'birthdate', 'gender', 'sexo', 'state', 'address',
        'direccion', 'direccion_lab', 'google_maps', 'google_maps_lab',
        'estudios_comprados', 'estudios_instrucciones', 'paciente_lab',
        'url_finalizar_compra', 'resume_url',
    ];

    /** Field IDs used at registration that can reveal personal attributes. */
    private const SENSITIVE_FIELD_IDS = [2, 3, 8, 10, 18, 19];

    public function sanitize(mixed $value, int $maxBytes = 8192): mixed
    {
        $sanitized = $this->walk($value, 0);
        $encoded = json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! is_string($encoded)) {
            return ['_truncated' => true, '_reason' => 'unserializable'];
        }

        if (strlen($encoded) <= $maxBytes) {
            return $sanitized;
        }

        return [
            '_truncated' => true,
            '_original_bytes' => strlen($encoded),
            '_preview' => Str::limit($encoded, $maxBytes, '…'),
        ];
    }

    public function sanitizeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $this->sanitizeExceptionMessage($url);
        }

        $path = $parts['path'] ?? '';
        $host = $parts['host'] ?? '';
        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';

        return $scheme.$host.$path;
    }

    public function sanitizeExceptionMessage(?string $message): ?string
    {
        if ($message === null || $message === '') {
            return $message;
        }

        $max = (int) config('activecampaign_monitor.error_max_chars', 500);
        $clean = preg_replace('/Api-Token:\s*\S+/i', 'Api-Token: [redacted]', $message) ?? $message;
        $clean = preg_replace('/(token|key|password|authorization)=([^&\s]+)/i', '$1=[redacted]', $clean) ?? $clean;
        $clean = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $clean) ?? $clean;
        $clean = strip_tags($clean);

        return Str::limit($clean, $max, '…');
    }

    public function maskEmail(?string $email): ?string
    {
        if (! is_string($email) || ! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);

        return Str::substr($local, 0, 1).'***@'.$domain;
    }

    /**
     * @return array{tags: list<string>, lists: list<string>, custom_fields: list<string>, fields_sent: list<string>, contact_id: ?string}
     */
    public function extractMetadata(mixed $payload): array
    {
        $tags = [];
        $lists = [];
        $fields = [];
        $sent = [];
        $contactId = null;

        $this->collectMetadata($payload, $tags, $lists, $fields, $sent, $contactId);

        return [
            'tags' => array_values(array_unique($tags)),
            'lists' => array_values(array_unique($lists)),
            'custom_fields' => array_values(array_unique($fields)),
            'fields_sent' => array_values(array_unique($sent)),
            'contact_id' => $contactId,
        ];
    }

    private function walk(mixed $value, int $depth): mixed
    {
        if ($depth > 8) {
            return '[max_depth]';
        }

        if (is_string($value)) {
            if ($this->looksLikeBase64($value) || strlen($value) > 1000) {
                return '[redacted_or_truncated]';
            }

            return $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $key => $item) {
            $keyString = is_string($key) ? $key : (string) $key;
            $normalized = strtolower($keyString);

            if ($this->isDeniedKey($normalized)) {
                $out[$keyString] = '[redacted]';
                continue;
            }

            if (in_array($keyString, ['field', 'fieldid', 'field_id'], true) || $normalized === 'field') {
                $out[$keyString] = $item;
                continue;
            }

            if ($normalized === 'value' && isset($value['field']) && in_array((int) $value['field'], self::SENSITIVE_FIELD_IDS, true)) {
                $out[$keyString] = '[redacted]';
                continue;
            }

            if ($this->isMaskKey($keyString) || $this->isMaskKey($normalized)) {
                $out[$keyString] = $this->maskScalar($item, $normalized);
                continue;
            }

            if ($this->isRedactValueKey($normalized)) {
                $out[$keyString] = is_array($item) ? '[redacted_count:'.count($item).']' : '[redacted]';
                continue;
            }

            $out[$keyString] = $this->walk($item, $depth + 1);
        }

        return $out;
    }

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $lists
     * @param  list<string>  $fields
     * @param  list<string>  $sent
     */
    private function collectMetadata(mixed $payload, array &$tags, array &$lists, array &$fields, array &$sent, ?string &$contactId): void
    {
        if (! is_array($payload)) {
            return;
        }

        foreach ($payload as $key => $item) {
            $normalized = strtolower((string) $key);

            if (in_array($normalized, ['email', 'firstname', 'lastname', 'phone', 'first_name', 'last_name'], true)) {
                $sent[] = (string) $key;
            }

            if (in_array($normalized, ['tag', 'tag_id', 'tagid'], true) && (is_scalar($item) || $item === null)) {
                $tags[] = (string) $item;
            }

            if (in_array($normalized, ['list', 'list_id', 'listid'], true) && (is_scalar($item) || $item === null)) {
                $lists[] = (string) $item;
            }

            if (in_array($normalized, ['field', 'field_id', 'fieldid'], true) && (is_scalar($item) || $item === null)) {
                $fields[] = (string) $item;
                $sent[] = 'field:'.$item;
            }

            if (in_array($normalized, ['contact', 'contact_id', 'contactid'], true) && is_scalar($item)) {
                $contactId = (string) $item;
            }

            if (is_array($item)) {
                $this->collectMetadata($item, $tags, $lists, $fields, $sent, $contactId);
            }
        }
    }

    private function isDeniedKey(string $normalized): bool
    {
        foreach (self::DENIED_KEYS as $denied) {
            if ($normalized === $denied || str_contains($normalized, $denied)) {
                return true;
            }
        }

        return false;
    }

    private function isMaskKey(string $key): bool
    {
        foreach (self::MASK_KEYS as $mask) {
            if (strcasecmp($key, $mask) === 0) {
                return true;
            }
        }

        return false;
    }

    private function isRedactValueKey(string $normalized): bool
    {
        return in_array($normalized, self::REDACT_VALUE_KEYS, true);
    }

    private function maskScalar(mixed $item, string $normalized): mixed
    {
        if (! is_scalar($item) || $item === null) {
            return '[masked]';
        }

        $value = (string) $item;

        if (str_contains($normalized, 'email')) {
            return $this->maskEmail($value);
        }

        if (str_contains($normalized, 'phone')) {
            $digits = preg_replace('/\D+/', '', $value) ?? '';

            return $digits === '' ? '[masked]' : '***'.substr($digits, -2);
        }

        if ($value === '') {
            return '';
        }

        return Str::substr($value, 0, 1).'***';
    }

    private function looksLikeBase64(string $value): bool
    {
        return strlen($value) > 80 && (bool) preg_match('/^[A-Za-z0-9+\/=]+$/', $value);
    }
}
