<?php

use App\Services\ActiveCampaign\Monitor\ActiveCampaignPayloadSanitizer;

it('redacts credentials and nested secrets', function () {
    $sanitizer = new ActiveCampaignPayloadSanitizer;

    $result = $sanitizer->sanitize([
        'Api-Token' => 'super-secret',
        'contact' => [
            'email' => 'paciente@example.com',
            'password' => 'hidden',
            'nested' => [
                'authorization' => 'Bearer abc',
                'otp' => '123456',
            ],
        ],
        'key' => 'event-key',
    ]);

    expect($result['Api-Token'])->toBe('[redacted]')
        ->and($result['key'])->toBe('[redacted]')
        ->and($result['contact']['password'])->toBe('[redacted]')
        ->and($result['contact']['nested']['authorization'])->toBe('[redacted]')
        ->and($result['contact']['nested']['otp'])->toBe('[redacted]')
        ->and($result['contact']['email'])->toBe('p***@example.com');
});

it('redacts clinical and address values while keeping field identifiers', function () {
    $sanitizer = new ActiveCampaignPayloadSanitizer;

    $result = $sanitizer->sanitize([
        'fieldValue' => [
            'field' => 99,
            'value' => 'Biometría hemática',
            'estudios_comprados' => ['Glucosa', 'TSH'],
            'direccion_lab' => 'Calle 1 #200',
        ],
        'contact' => [
            'fieldValues' => [
                ['field' => 3, 'value' => '1990-01-01'],
            ],
        ],
    ]);

    expect($result['fieldValue']['estudios_comprados'])->toBe('[redacted_count:2]')
        ->and($result['fieldValue']['direccion_lab'])->toBe('[redacted]')
        ->and($result['contact']['fieldValues'][0]['field'])->toBe(3)
        ->and($result['contact']['fieldValues'][0]['value'])->toBe('[redacted]');
});

it('enforces payload size limits', function () {
    $sanitizer = new ActiveCampaignPayloadSanitizer;
    $payload = [];
    for ($i = 0; $i < 80; $i++) {
        $payload['field_'.$i] = 'valor-operativo-'.$i;
    }
    $result = $sanitizer->sanitize($payload, 200);

    expect($result)->toHaveKey('_truncated')
        ->and($result['_truncated'])->toBeTrue();
});

it('sanitizes urls and exception messages', function () {
    $sanitizer = new ActiveCampaignPayloadSanitizer;

    expect($sanitizer->sanitizeUrl('https://example.activehosted.com/api/3/contacts?email=a@b.com'))
        ->toBe('https://example.activehosted.com/api/3/contacts')
        ->and($sanitizer->sanitizeExceptionMessage('fail Api-Token: abcd token=xyz user@mail.com'))
        ->not->toContain('abcd')
        ->and($sanitizer->sanitizeExceptionMessage('<b>error</b>'))
        ->toBe('error');
});
