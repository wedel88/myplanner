<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Erstellt einen echten Bearer-Token für geschützte API-Anfragen.
     */
    private function tokenHeaders(User $user): array
    {
        return [
            'Authorization' => 'Bearer '.$user
                ->createToken('test-device')
                ->plainTextToken,
        ];
    }

    /**
     * Erstellt vollständige Profildaten mit optionalen Änderungen.
     */
    private function profileData(
        User $user,
        array $overrides = []
    ): array {
        return array_replace([
            'name' => $user->name,
            'email' => $user->email,
        ], $overrides);
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->putJson('/api/profile', [
            'name' => 'Unauthorized',
            'email' => 'test@myplanner.example',
        ])->assertUnauthorized();
    }

    /**
     * Eine reine Namensänderung darf keine erneute Anmeldung erzwingen.
     */
    public function test_name_change_preserves_tokens(): void
    {
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        $user->createToken('second-device');

        $this->putJson('/api/profile', $this->profileData($user, [
            'name' => 'Updated Name',
        ]), $headers)
            ->assertOk()
            ->assertJsonPath('reauthentication_required', false)
            ->assertJsonPath('user.name', 'Updated Name')
            ->assertJsonMissingPath('user.password');

        $this->assertSame('Updated Name', $user->fresh()->name);
        $this->assertSame(2, $user->tokens()->count());

        Auth::forgetGuards();

        $this->getJson('/api/me', $headers)->assertOk();
    }

    public function test_email_change_requires_current_password(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'email' => 'new@myplanner.example',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_email_change_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'email' => 'new@myplanner.example',
            'current_password' => 'wrong-password',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame($user->email, $user->fresh()->email);
    }

    /**
     * Eine erfolgreiche E-Mail-Änderung widerruft alle eigenen
     * Tokens, aber keine Tokens anderer Benutzer.
     */
    public function test_email_change_revokes_all_own_tokens(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = $this->tokenHeaders($user);
        $second = $this->tokenHeaders($user);
        $other = $this->tokenHeaders($otherUser);

        $this->putJson('/api/profile', $this->profileData($user, [
            'email' => ' NEW@MYPLANNER.EXAMPLE ',
            'current_password' => 'password',
        ]), $first)
            ->assertOk()
            ->assertJsonPath('reauthentication_required', true);

        $user->refresh();

        $this->assertSame('new@myplanner.example', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $otherUser->tokens()->count());

        Auth::forgetGuards();

        $this->getJson('/api/me', $first)->assertUnauthorized();

        Auth::forgetGuards();

        $this->getJson('/api/me', $second)->assertUnauthorized();

        Auth::forgetGuards();

        $this->getJson('/api/me', $other)->assertOk();
    }

    public function test_email_change_rejects_existing_email(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'email' => $otherUser->email,
            'current_password' => 'password',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(
            Hash::check('password', $user->fresh()->password)
        );
    }

    public function test_password_change_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'wrong-password',
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_password_change_requires_confirmation(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'password',
            'password' => 'abc123',
            'password_confirmation' => 'different',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_password_change_rejects_short_password(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'password',
            'password' => 'abc12',
            'password_confirmation' => 'abc12',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_password_change_rejects_password_over_72_bytes(): void
    {
        $user = User::factory()->create();
        $password = str_repeat('ä', 37);

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_password_change_rejects_null_bytes(): void
    {
        $user = User::factory()->create();
        $password = "abc123\0test";

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_current_password_rejects_more_than_72_bytes(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => str_repeat('a', 73),
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_current_password_rejects_null_bytes(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => "password\0test",
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    /**
     * Nach einem Passwortwechsel müssen alte Tokens und das alte
     * Passwort ungültig sein. Andere Benutzer bleiben unberührt.
     */
    public function test_password_change_revokes_all_own_tokens(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = $this->tokenHeaders($user);
        $second = $this->tokenHeaders($user);
        $other = $this->tokenHeaders($otherUser);

        $this->putJson('/api/profile', $this->profileData($user, [
            'current_password' => 'password',
            'password' => 'aaaaaa',
            'password_confirmation' => 'aaaaaa',
        ]), $first)
            ->assertOk()
            ->assertJsonPath('reauthentication_required', true);

        $this->assertTrue(
            Hash::check('aaaaaa', $user->fresh()->password)
        );

        $this->assertSame(0, $user->tokens()->count());

        Auth::forgetGuards();

        $this->getJson('/api/me', $first)->assertUnauthorized();

        Auth::forgetGuards();

        $this->getJson('/api/me', $second)->assertUnauthorized();

        Auth::forgetGuards();

        $this->getJson('/api/me', $other)->assertOk();

        Auth::forgetGuards();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable();

        Auth::forgetGuards();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'aaaaaa',
        ])->assertOk()
            ->assertJsonStructure(['access_token']);
    }

    /**
     * Übermittelte fremde Benutzer-IDs dürfen das Zielkonto
     * einer Profiländerung nicht beeinflussen.
     */
    public function test_profile_update_ignores_foreign_user_id(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'id' => $otherUser->id,
            'user_id' => $otherUser->id,
            'name' => 'Updated Name',
        ]), $this->tokenHeaders($user))->assertOk();

        $this->assertSame('Updated Name', $user->fresh()->name);

        $this->assertSame(
            $otherUser->name,
            $otherUser->fresh()->name
        );
    }

    /**
     * Fehlgeschlagene Zugangsdatenänderungen dürfen auch
     * keine anderen Profildaten verändern.
     */
    public function test_failed_credentials_change_preserves_profile(): void
    {
        $user = User::factory()->create();

        $this->putJson('/api/profile', $this->profileData($user, [
            'name' => 'Changed Name',
            'email' => 'changed@myplanner.example',
            'current_password' => 'wrong-password',
        ]), $this->tokenHeaders($user))
            ->assertUnprocessable();

        $fresh = $user->fresh();

        $this->assertSame($user->name, $fresh->name);
        $this->assertSame($user->email, $fresh->email);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_profile_updates_are_rate_limited(): void
    {
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            Auth::forgetGuards();

            $this->putJson('/api/profile', $this->profileData($user, [
                'name' => "Name {$attempt}",
            ]), $headers)->assertOk();
        }

        Auth::forgetGuards();

        $this->putJson('/api/profile', $this->profileData($user, [
            'name' => 'Blocked Update',
        ]), $headers)->assertStatus(429);

        $this->assertSame('Name 9', $user->fresh()->name);
    }
}
