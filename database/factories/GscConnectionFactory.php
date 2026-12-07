<?php

namespace Database\Factories;

use App\Models\GscConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GscConnection>
 */
class GscConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->admin(),
            'google_subject' => 'test-subject-'.fake()->unique()->numerify('######'),
            'property_url' => 'sc-domain:demo.example.test',
            'encrypted_token' => [
                'access_token' => 'synthetic-test-access-token',
                'refresh_token' => 'synthetic-test-refresh-token',
                'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            ],
            'token_expires_at' => now()->addHour(),
            'connected_at' => now(),
            'disconnected_at' => null,
        ];
    }

    public function disconnected(): static
    {
        return $this->state(fn (array $attributes) => [
            'disconnected_at' => now(),
        ]);
    }
}
