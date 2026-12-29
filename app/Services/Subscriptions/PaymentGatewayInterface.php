<?php

namespace App\Services\Subscriptions;

use App\Models\SubscriptionPlan;
use App\Models\User;

interface PaymentGatewayInterface
{
    public function providerName(): string;

    public function isEnabled(): bool;

    /**
     * Prepare a hosted checkout session via an authorized external payment provider.
     * Implementations MUST NEVER store raw payment card data.
     *
     * @return array{ok: bool, checkout_url: ?string, message: string}
     */
    public function createCheckoutIntent(User $user, SubscriptionPlan $plan): array;
}
