<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AppRequestLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_people_on_one_address_each_have_their_own_limit(): void
    {
        config(['rate_limits.app_per_user' => 3, 'rate_limits.app_per_address' => 100]);
        [$first, $second] = $this->tokens(2);

        for ($i = 0; $i < 3; $i++) {
            $this->ask($first)->assertOk();
        }

        $this->ask($first)->assertStatus(429);
        $this->ask($first, '/api/app/favorites')->assertStatus(429);
        $this->ask($second)->assertOk();
        $this->ask($second, '/api/app/favorites')->assertOk();
    }

    public function test_one_address_still_has_a_limit(): void
    {
        config(['rate_limits.app_per_user' => 3, 'rate_limits.app_per_address' => 4]);
        [$first, $second] = $this->tokens(2);

        foreach ([$first, $first, $second] as $token) {
            $this->ask($token)->assertOk();
        }

        // A made-up token doesn't give a count of its own.
        $this->ask('1|made-up')->assertOk();
        $this->ask('2|made-up')->assertStatus(429);
        $this->ask($second)->assertStatus(429);
    }

    /** @return list<string> */
    private function tokens(int $count): array
    {
        return User::factory()->count($count)->create()
            ->map(fn (User $user) => $user->createToken('app')->plainTextToken)
            ->all();
    }

    private function ask(string $token, string $path = '/api/app/listings'): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($path);
    }
}
