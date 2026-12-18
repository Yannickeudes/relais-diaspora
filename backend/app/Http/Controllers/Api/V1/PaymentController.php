<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payment\PaymentService;
use App\Events\PaymentStatusChanged;
use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Payment;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function show(Mission $mission): JsonResponse
    {
        abort_unless(request()->user()->canAccessMission($mission), 403);
        $payment = $mission->payment;

        return response()->json([
            'payment' => $payment ? [
                'id' => $payment->id,
                'status' => $payment->status->value,
                'status_label' => $payment->status->label(),
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'escrowed_at' => $payment->escrowed_at,
                'closed_at' => $payment->closed_at,
                'events' => $payment->events()->latest()->limit(50)->get()
                    ->map(fn ($e) => [
                        'from' => $e->from_status, 'to' => $e->to_status,
                        'actor' => $e->actor, 'at' => $e->created_at,
                    ]),
            ] : null,
        ]);
    }

    /** Le client initie le paiement (fonds séquestrés après confirmation PSP). */
    public function store(Request $request, Mission $mission): JsonResponse
    {
        abort_unless($mission->client_id === $request->user()->id, 403);
        abort_if($mission->payment()->exists(), 422, 'Paiement déjà initié pour cette mission.');
        abort_unless(in_array($mission->status, [\App\Enums\MissionStatus::Attributed, \App\Enums\MissionStatus::InProgress], true), 422, 'Mission pas encore payable.');

        try {
            $payment = $this->payments->initiate(
                $mission,
                $request->user(),
                $request->header('Idempotency-Key') ?? $request->input('idempotency_key'),
            );
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        PaymentStatusChanged::dispatch($payment);

        return response()->json(['payment' => $payment], 201);
    }

    /** Le client saisit le code de remise → déclenche le versement. */
    public function confirmDelivery(Request $request, Mission $mission): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);

        try {
            $payment = $this->payments->confirmDelivery($mission, $request->user(), $data['code']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        PaymentStatusChanged::dispatch($payment);

        return response()->json(['payment' => $payment]);
    }

    /** Le prestataire confirme la réception des fonds → clôture. */
    public function confirmReceipt(Mission $mission): JsonResponse
    {
        try {
            $payment = $this->payments->confirmReceipt($mission, request()->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        PaymentStatusChanged::dispatch($payment);

        return response()->json(['payment' => $payment]);
    }

    /**
     * Le client (ou un responsable) libère un jalon de paiement validé
     * (construction, F16) : versement partiel depuis le séquestre.
     */
    public function releaseMilestone(Mission $mission, \App\Models\MissionStep $step): JsonResponse
    {
        $payment = $mission->payment;
        abort_unless($payment, 422, 'Aucun paiement pour cette mission.');

        try {
            $milestone = $this->payments->releaseMilestone($payment, $step, request()->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['milestone' => $milestone], 201);
    }

    /** Client ou prestataire ouvre un litige. */
    public function dispute(Request $request, Mission $mission): JsonResponse
    {
        abort_unless(request()->user()->canAccessMission($mission), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $payment = $mission->payment;
        abort_unless($payment, 422, 'Aucun paiement.');

        try {
            $payment = $this->payments->openDispute($payment, $request->user(), $data['reason']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        PaymentStatusChanged::dispatch($payment);

        return response()->json(['payment' => $payment], 201);
    }
}
