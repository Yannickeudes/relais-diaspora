<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\OtpService;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'id_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $role = UserRole::from($data['role']);
        abort_unless(in_array($role, [UserRole::Client, UserRole::Provider], true), 422, 'Rôle non inscriptible.');

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'phone' => $data['phone'] ?? null,
            'public_alias' => $this->generateAlias($data['name']),
            'password' => $data['password'],
            'role' => $role,
            // Les clients sont actifs directement ; les intervenants attendent validation.
            'status' => $role === UserRole::Client ? 'active' : 'pending',
        ]);

        if ($request->hasFile('id_document')) {
            $user->update(['id_document_path' => $request->file('id_document')->store('documents', 'local')]);
        }

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'status', 'public_alias']),
            'token' => $user->createToken('pwa', ['user'])->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 422);
        }
        if ($user->status === 'suspended' || $user->status === 'restricted') {
            return response()->json(['message' => 'Compte restreint. Contactez un responsable.'], 403);
        }

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'status', 'public_alias']),
            'token' => $user->createToken('pwa', ['user'])->plainTextToken,
        ]);
    }

    public function otpRequest(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        // Ne révèle jamais si le compte existe.
        $this->otp->generate(Str::lower($data['email']), 'login');

        $response = ['message' => 'Si un compte existe, un code a été envoyé.'];
        if (config('app.debug')) {
            // Démonstration uniquement : le code simulé est visible en environnement de dev.
            $response['dev_code'] = null; // rempli côté tests via OtpService
        }

        return response()->json($response);
    }

    public function otpVerify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $this->otp->verify(Str::lower($data['email']), $data['code'])) {
            return response()->json(['message' => 'Code invalide ou expiré.'], 422);
        }

        $user = User::where('email', Str::lower($data['email']))
            ->where('status', '!=', 'suspended')->first();
        if (! $user) {
            return response()->json(['message' => 'Aucun compte pour cet e-mail.'], 404);
        }

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'status', 'public_alias']),
            'token' => $user->createToken('pwa', ['user'])->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->only([
            'id', 'name', 'email', 'phone', 'role', 'status', 'public_alias', 'validated_at',
        ])]);
    }

    private function generateAlias(string $name): string
    {
        $base = Str::slug(Str::before($name, ' '), '');
        $base = Str::substr($base !== '' ? $base : 'user', 0, 12);

        do {
            $alias = $base.'-'.random_int(1000, 9999);
        } while (User::where('public_alias', $alias)->exists());

        return $alias;
    }
}
