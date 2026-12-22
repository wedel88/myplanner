<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Erstellt gültige Registrierungsdaten für isolierte Tests.
     */
    private function registrationData(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Test User',
            'email' => 'test@myplanner.example',
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ], $overrides);
    }

    /**
     * Registrierungen speichern ausschließlich Passwort-Hashes
     * und stellen noch keine Zugangstokens aus.
     */
    public function test_registration_creates_user_without_token(): void
    {
        $this->postJson('/api/register', $this->registrationData())
            ->assertCreated()
            ->assertJsonMissingPath('access_token')
            ->assertJsonMissingPath('user.password');

        $user = User::where(
            'email',
            'test@myplanner.example'
        )->firstOrFail();

        $this->assertTrue(Hash::check('abc123', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registration_normalizes_email(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'email' => ' TEST@MYPLANNER.EXAMPLE ',
        ]))->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'test@myplanner.example',
        ]);
    }

    public function test_registration_accepts_simple_six_character_password(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'password' => 'aaaaaa',
            'password_confirmation' => 'aaaaaa',
        ]))->assertCreated();
    }

    public function test_registration_rejects_short_password(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'password' => 'abc12',
            'password_confirmation' => 'abc12',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_requires_matching_passwords(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'password_confirmation' => 'different',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'test@myplanner.example',
        ]);

        $this->postJson('/api/register', $this->registrationData([
            'email' => 'TEST@MYPLANNER.EXAMPLE',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * Prüft die Byte-Grenze unabhängig von der Anzahl der Zeichen.
     */
    public function test_registration_rejects_password_over_72_bytes(): void
    {
        $password = str_repeat('ä', 37);

        $this->postJson('/api/register', $this->registrationData([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_registration_accepts_password_with_72_bytes(): void
    {
        $password = str_repeat('ä', 36);

        $this->postJson('/api/register', $this->registrationData([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertCreated();
    }

    public function test_registration_rejects_null_bytes(): void
    {
        $password = "abc123\0test";

        $this->postJson('/api/register', $this->registrationData([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    /**
     * Prüft ein tatsächlich ausgestelltes Sanctum-Token
     * einschließlich Ablaufdatum und geschütztem API-Zugriff.
     */
    public function test_login_issues_expiring_bearer_token(): void
    {
        // Zeit sekundengenau einfrieren, da die Datenbank
        // Zeitstempel ohne Mikrosekunden speichert.
        $this->freezeSecond();

        config(['sanctum.expiration' => 43200]);

        $user = User::factory()->create();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password')
            ->assertJsonStructure([
                'access_token',
                'expires_at',
            ]);

        $token = $user->tokens()->sole();

        // Die konfigurierte Token-Gültigkeit beträgt exakt 43.200 Minuten.
        $this->assertSame(
            now()->addMinutes(43200)->toDateTimeString(),
            $token->expires_at->toDateTimeString()
        );

        $this->assertNotSame(
            $response->json('access_token'),
            $token->token
        );

        Auth::forgetGuards();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$response->json('access_token'),
        ])->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_login_accepts_uppercase_email(): void
    {
        $user = User::factory()->create([
            'email' => 'test@myplanner.example',
        ]);

        $this->postJson('/api/login', [
            'email' => strtoupper($user->email),
            'password' => 'password',
        ])->assertOk();
    }

    public function test_login_rejects_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_unknown_user(): void
    {
        $this->postJson('/api/login', [
            'email' => 'unknown@myplanner.example',
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonPath(
                'errors.email.0',
                'Die Anmeldedaten sind falsch.'
            );
    }

    public function test_login_rejects_password_over_72_bytes(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => str_repeat('a', 73),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_login_rejects_null_bytes(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => "password\0test",
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_login_rejects_invalid_expiration_configuration(): void
    {
        config(['sanctum.expiration' => 0]);

        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertStatus(503);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_guest_cannot_access_profile(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->getJson('/api/me', [
            'Authorization' => 'Bearer invalid-token',
        ])->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken(
            'expired',
            ['*'],
            now()->subMinute()
        );

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$token->plainTextToken,
        ])->assertUnauthorized();
    }

    /**
     * Auch ältere Tokens ohne eigenes Ablaufdatum unterliegen
     * der globalen Sanctum-Gültigkeitsdauer.
     */
    public function test_global_token_expiration_is_enforced(): void
    {
        config(['sanctum.expiration' => 43200]);

        $user = User::factory()->create();
        $token = $user->createToken('legacy-token');

        $token->accessToken->forceFill([
            'created_at' => now()->subDays(31),
        ])->save();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$token->plainTextToken,
        ])->assertUnauthorized();
    }

    /**
     * Logout darf nur die aktuelle Anmeldung widerrufen.
     */
    public function test_logout_revokes_only_current_token(): void
    {
        $user = User::factory()->create();

        $first = $user->createToken('first-device');
        $second = $user->createToken('second-device');

        $this->postJson('/api/logout', [], [
            'Authorization' => 'Bearer '.$first->plainTextToken,
        ])->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $first->accessToken->id,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $second->accessToken->id,
        ]);

        // Jede Anfrage muss das Token erneut authentifizieren.
        Auth::forgetGuards();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$first->plainTextToken,
        ])->assertUnauthorized();

        Auth::forgetGuards();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$second->plainTextToken,
        ])->assertOk();
    }

    public function test_guest_cannot_logout(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    /**
     * Unterschiedliche Großschreibung darf das Anmeldelimit
     * für dasselbe Benutzerkonto nicht umgehen.
     */
    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create([
            'email' => 'rate@myplanner.example',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => strtoupper($user->email),
            'password' => 'password',
        ])->assertStatus(429);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register', $this->registrationData([
                'email' => "test{$attempt}@myplanner.example",
            ]))->assertCreated();
        }

        $this->postJson('/api/register', $this->registrationData([
            'email' => 'blocked@myplanner.example',
        ]))->assertStatus(429);

        $this->assertDatabaseCount('users', 5);
    }
}
