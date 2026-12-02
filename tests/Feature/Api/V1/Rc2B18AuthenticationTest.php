<?php

use App\Models\User;
use Tests\Support\Api\V1\Identity\SyntheticConsumerRegistryFixture;

test('B18 rejects a request without a valid machine credential', function () {
    $user = User::factory()->withRegularCustomer()->create();
    $issued = SyntheticConsumerRegistryFixture::issue($user, 'native');

    $response = $this->withHeader('Authorization', 'Bearer '.$issued['token']->plainTextToken)
        ->postJson('/api/v1/cart/items', [
            'service_line' => 'medical_services',
            'item_type' => 'membership',
            'membership_plan_code' => 'basic_annual',
            'quantity' => 1,
        ]);

    $response->assertForbidden()->assertJsonPath('error.code', 'CONSUMER_NOT_AUTHORIZED');
});
