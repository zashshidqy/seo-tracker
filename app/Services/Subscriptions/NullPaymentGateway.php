<?php

namespace App\Services\Subscriptions;

use App\Models\SubscriptionPlan;
use App\Models\User;

class NullPaymentGateway implements PaymentGatewayInterface
{
    public function providerName(): string
    {
        return 'unconfigured';
    }

    public function isEnabled(): bool
    {
        return false;
    }

    public function createCheckoutIntent(User $user, SubscriptionPlan $plan): array
    {
        return [
            'ok' => false,
            'checkout_url' => null,
            'message' => 'Payment gateway belum diaktifkan. Hubungi Administrator untuk pengelolaan paket.',
        ];
    }
}
