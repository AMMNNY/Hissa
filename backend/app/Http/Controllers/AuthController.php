<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Wallet;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', $this->validatePasswordBytes(...), $this->validatePasswordComposition(...)],
            'role' => ['required', 'string', Rule::in(['owner', 'investor'])],
        ]);

        try {
            [$user, $token] = DB::transaction(function () use ($data): array {
                // The User model hashes the password when it is assigned.
                $user = new User([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                ]);
                $user->role = $data['role'];
                $user->status = 'active';
                $user->save();

                $wallet = new Wallet;
                $wallet->balance = '0.000';
                $user->wallet()->save($wallet);

                return [$user, $user->createToken('api')->plainTextToken];
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Another request may have registered this email after validation.
            if (! User::where('email', $data['email'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => 'The email has already been taken.',
            ]);
        }

        return response()->json(['user' => $user, 'token' => $token], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['bail', 'required', 'string', $this->validatePasswordBytes(...)],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 401);
        }

        abort_unless($user->status === 'active', 403, 'This account is suspended.');

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json($request->user());
    }

    public function logout(Request $request): Response
    {
        // Revoke the token used for this request and keep other logins active.
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }
    }

    private function validatePasswordComposition(string $attribute, string $value, Closure $fail): void
    {
        foreach ([
            '/\p{Lu}/u' => 'an uppercase letter',
            '/\p{Ll}/u' => 'a lowercase letter',
            '/\p{Nd}/u' => 'a number',
            '/[\p{P}\p{S}]/u' => 'a special character',
        ] as $pattern => $requirement) {
            if (! preg_match($pattern, $value)) {
                $fail("The password must include at least $requirement.");
            }
        }
    }

    private function validatePasswordBytes(string $attribute, string $value, Closure $fail): void
    {
        // bcrypt only uses the first 72 bytes and does not accept null bytes.
        if (strlen($value) > 72 || str_contains($value, "\0")) {
            $fail('The password must be at most 72 bytes and contain no null characters.');
        }
    }
}
