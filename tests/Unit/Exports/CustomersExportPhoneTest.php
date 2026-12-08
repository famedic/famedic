<?php

use App\Exports\CustomersExport;
use App\Models\Customer;
use App\Models\RegularAccount;
use App\Models\User;

it('keeps a raw phone when the country code cannot be cast', function () {
    $user = new User;
    $user->setRawAttributes([
        'name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'email' => 'ana@example.com',
        'phone' => '5512345678',
        'phone_country' => 'GB-UKM',
        'gender' => null,
        'birth_date' => null,
    ], true);

    $customer = new Customer;
    $customer->forceFill([
        'customerable_type' => RegularAccount::class,
        'medical_attention_identifier' => null,
        'medical_attention_subscription_expires_at' => null,
        'created_at' => null,
    ]);
    $customer->setRelation('user', $user);
    $customer->laboratory_purchases_count = 0;
    $customer->online_pharmacy_purchases_count = 0;
    $customer->laboratory_purchases_sum_total_cents = 0;
    $customer->online_pharmacy_purchases_sum_total_cents = 0;

    $row = (new CustomersExport)->map($customer);

    expect($row[6])->toBe('5512345678');
});
