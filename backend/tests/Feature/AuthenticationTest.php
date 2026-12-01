<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('hissa_auth_test', DB::connection()->getDatabaseName());
    }

    public static function publicRoles(): array
    {
        return [['owner'], ['investor']];
    }

    #[DataProvider('publicRoles')]
    public function test_registration_creates_an_active_user_wallet_and_token(string $role): void
    {
        $response = $this->postJson('/api/register', $this->registrationData([
            'role' => $role,
            'status' => 'suspended',
        ]))->assertCreated()
            ->assertJsonPath('user.role', $role)
            ->assertJsonPath('user.status', 'active')
            ->assertJsonPath('user.email', 'new@example.test')
            ->assertJsonPath('user.phone', '+962790000000')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');

        $user = User::findOrFail($response->json('user.id'));
        $this->assertTrue(Hash::check('Sample-password-9', $user->password));
        $this->assertSame('0.000', $user->wallet->balance);
        $this->assertSame(1, $user->tokens()->count());

        $this->getJson('/api/user', $this->bearer($response->json('token')))
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_registration_validates_input_and_rejects_admin_role(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'name' => '',
            'email' => 'invalid',
            'phone' => ['not a phone'],
            'password_confirmation' => 'different',
            'role' => 'admin',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'password', 'role']);

        $this->postJson('/api/register', $this->registrationData(['role' => 'admin']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_registration_rejects_a_duplicate_email_regardless_of_case(): void
    {
        $this->postJson('/api/register', $this->registrationData())
            ->assertCreated();

        $this->postJson('/api/register', $this->registrationData(['email' => 'NEW@EXAMPLE.TEST']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, User::where('email', 'new@example.test')->count());
    }

    public function test_registration_rolls_back_if_wallet_creation_fails(): void
    {
        Wallet::creating(fn () => throw new RuntimeException('Simulated wallet failure.'));
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/register', $this->registrationData());
            $this->fail('Expected the wallet error to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated wallet failure.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_login_checks_credentials_and_logout_revokes_only_the_current_token(): void
    {
        $user = $this->createUser();
        $otherToken = $user->createToken('other')->plainTextToken;

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized();

        $token = $this->postJson('/api/login', ['email' => strtoupper($user->email), 'password' => 'Sample-password-9'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password')
            ->json('token');

        $this->getJson('/api/user', $this->bearer($token))->assertOk()->assertJsonPath('id', $user->id);
        $this->postJson('/api/logout', [], $this->bearer($token))->assertNoContent();
        $this->getJson('/api/user', $this->bearer($token))->assertUnauthorized();
        $this->getJson('/api/user', $this->bearer($otherToken))->assertOk()->assertJsonPath('id', $user->id);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_suspended_accounts_cannot_login_or_use_existing_tokens(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('api')->plainTextToken;
        $user->status = 'suspended';
        $user->save();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Sample-password-9'])
            ->assertForbidden();

        $this->getJson('/api/user', $this->bearer($token))->assertForbidden();
        $this->postJson('/api/logout', [], $this->bearer($token))->assertForbidden();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_protected_endpoints_require_a_valid_unexpired_token(): void
    {
        $this->get('/api/user')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->postJson('/api/logout')->assertUnauthorized();

        $user = $this->createUser();
        $token = $user->createToken('old');
        $token->accessToken->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->getJson('/api/user', $this->bearer('invalid-token'))->assertUnauthorized();
        $this->getJson('/api/user', $this->bearer($token->plainTextToken))->assertUnauthorized();
    }

    public function test_role_middleware_allows_only_the_listed_roles(): void
    {
        Route::middleware(['auth:sanctum', 'active', 'role:admin'])->get('/api/_test/admin', fn () => response()->noContent());
        Route::middleware(['auth:sanctum', 'active', 'role:owner,investor'])->get('/api/_test/members', fn () => response()->noContent());

        $this->getJson('/api/_test/admin')->assertUnauthorized();

        foreach (['admin', 'owner', 'investor'] as $role) {
            $token = $this->createUser($role)->createToken('api')->plainTextToken;

            $this->getJson('/api/_test/admin', $this->bearer($token))->assertStatus($role === 'admin' ? 204 : 403);
            $this->getJson('/api/_test/members', $this->bearer($token))->assertStatus($role === 'admin' ? 403 : 204);
        }
    }

    public function test_registration_and_login_are_rate_limited_separately(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register', [])->assertUnprocessable();
            $this->postJson('/api/login', ['email' => 'missing@example.test', 'password' => 'wrong-password'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/register', [])->assertTooManyRequests();
        $this->postJson('/api/login', ['email' => 'MISSING@EXAMPLE.TEST', 'password' => 'wrong-password'])
            ->assertTooManyRequests();
        $this->postJson('/api/login', ['email' => 'another@example.test', 'password' => 'wrong-password'])
            ->assertUnauthorized();
    }

    public function test_admin_seeder_uses_configured_credentials_and_preserves_existing_password(): void
    {
        config([
            'admin.name' => 'Seeded Admin',
            'admin.email' => 'SEED-ADMIN@EXAMPLE.TEST',
            'admin.password' => 'Initial-secret-123',
        ]);

        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'seed-admin@example.test')->sole();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('active', $admin->status);
        $this->assertTrue(Hash::check('Initial-secret-123', $admin->password));

        config(['admin.password' => 'Changed-secret-456']);
        $this->seed(AdminSeeder::class);

        $this->assertSame($admin->password, $admin->fresh()->password);
    }

    public function test_admin_seeder_does_not_promote_an_existing_account(): void
    {
        $owner = $this->createUser('owner');
        config(['admin.name' => 'Admin', 'admin.email' => $owner->email, 'admin.password' => 'Seed-secret-123']);

        $this->expectExceptionMessage('ADMIN_EMAIL is already used by a non-admin account.');
        $this->seed(AdminSeeder::class);
    }

    public static function weakPasswords(): array
    {
        return [
            ['Aa1!xy', 'Aa1!xy'],
            ['sample-password-9', 'sample-password-9'],
            ['SAMPLE-PASSWORD-9', 'SAMPLE-PASSWORD-9'],
            ['Sample-password', 'Sample-password'],
            ['Samplepassword9', 'Samplepassword9'],
            ['Sample-password-9', 'Different-password-9'],
            ['Aa1!'.str_repeat('é', 35), 'Aa1!'.str_repeat('é', 35)],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_registration_rejects_each_unmet_password_requirement(string $password, string $confirmation): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_registration_accepts_unicode_letters_numbers_and_symbols(): void
    {
        $this->postJson('/api/register', $this->registrationData([
            'password' => 'Éclair١!ok',
            'password_confirmation' => 'Éclair١!ok',
        ]))->assertCreated();
    }

    public function test_existing_accounts_can_log_in_with_a_legacy_password(): void
    {
        $user = $this->createUser();
        $user->password = 'legacy-only';
        $user->save();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'legacy-only'])->assertOk();
    }

    private function registrationData(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Hissa Test User',
            'email' => 'new@example.test',
            'phone' => '+962790000000',
            'password' => 'Sample-password-9',
            'password_confirmation' => 'Sample-password-9',
            'role' => 'investor',
        ], $overrides);
    }

    private function createUser(string $role = 'investor'): User
    {
        $user = new User([
            'name' => 'Hissa Test User',
            'email' => Str::uuid().'@example.test',
            'password' => 'Sample-password-9',
        ]);
        $user->role = $role;
        $user->status = 'active';
        $user->save();

        return $user;
    }

    private function bearer(string $token): array
    {
        // Each test request should authenticate its own token.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }
}
