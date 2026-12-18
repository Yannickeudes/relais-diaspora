<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payment\PaymentService;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    /** Intervenants en attente de validation. */
    public function pendingProviders(): JsonResponse
    {
        return response()->json([
            'providers' => User::where('role', UserRole::Provider)
                ->where('status', 'pending')->latest()->paginate(20),
        ]);
    }

    public function validateProvider(User $user): JsonResponse
    {
        abort_unless($user->role === UserRole::Provider, 422);
        $user->update(['status' => 'active', 'validated_at' => now()]);

        return response()->json(['user' => $user->only(['id', 'name', 'public_alias', 'status'])]);
    }

    public function rejectProvider(Request $request, User $user): JsonResponse
    {
        abort_unless($user->role === UserRole::Provider, 422);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $user->update(['status' => 'suspended']);

        return response()->json(['user' => $user->only(['id', 'status'])]);
    }

    public function alerts(Request $request): JsonResponse
    {
        $status = $request->query('status', 'nouvelle');

        return response()->json([
            'alerts' => Alert::with('user:id,public_alias,name', 'mission:id')
                ->when($status !== 'toutes', fn ($q) => $q->where('status', $status))
                ->latest()->paginate(30),
        ]);
    }

    public function resolveAlert(Alert $alert): JsonResponse
    {
        $alert->update([
            'status' => 'resolue',
            'resolved_by' => request()->user()->id,
            'resolved_at' => now(),
        ]);

        return response()->json(['alert' => $alert]);
    }

    /** Décision sur un litige : versement au prestataire ou remboursement client. */
    public function resolveDispute(Request $request, Dispute $dispute): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:release,refund'],
            'note' => ['required', 'string', 'max:1000'],
        ]);

        $payment = Payment::findOrFail($dispute->payment_id);

        try {
            $payment = app(PaymentService::class)->resolveDispute(
                $payment,
                $request->user(),
                $data['action'] === 'release',
                $data['note'],
            );
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['payment' => $payment, 'dispute' => $dispute->fresh()]);
    }

    public function disputes(): JsonResponse
    {
        return response()->json([
            'disputes' => Dispute::with(['payment:id,status,amount', 'mission:id', 'opener:id,public_alias'])->latest()->paginate(20),
        ]);
    }
}
