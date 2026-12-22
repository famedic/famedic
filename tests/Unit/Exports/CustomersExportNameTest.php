<?php

use App\Exports\CustomersExport;
use App\Models\Customer;
use App\Models\RegularAccount;
use App\Models\User;

it('capitalizes each word of the customer name in the spreadsheet', function () {
    $user = new User;
    $user->setRawAttributes([
        'name' => 'GRISSEL CAROLINA',
        'paternal_lastname' => 'SANCHEZ',
        'maternal_lastname' => 'del ángel',
        'email' => 'grissel@example.com',
        'phone' => null,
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

    expect($row[0])->toBe('Grissel Carolina')
        ->and($row[1])->toBe('Sanchez')
        ->and($row[2])->toBe('Del Ángel')
        ->and($row[5])->toBe('grissel@example.com');
});
