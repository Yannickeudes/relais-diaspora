<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DemandStatus;
use App\Enums\OfferStatus;
use App\Enums\MissionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Demand;
use App\Models\Mission;
use App\Models\Offer;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfferController extends Controller
{
    /** Un intervenant validé propose une offre sur une demande ouverte. */
    public function store(Request $request, Demand $demand): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === UserRole::Provider && $user->status === 'active', 403, 'Compte intervenant non validé.');
        abort_unless($demand->status === DemandStatus::Open, 422, 'Demande non ouverte.');
        abort_unless($demand->client_id !== $user->id, 422, 'Vous ne pouvez pas offrir sur votre propre demande.');

        $data = $request->validate([
            'price' => ['required', 'integer', 'min:1'],
            'delay_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['message'] ?? null) {
            $detection = app(\App\Domain\Moderation\ContactDetector::class)->analyze($data['message']);
            abort_if($detection->action === 'block', 422, 'Message refusé : coordonnées interdites.');
            $data['message'] = $detection->maskedText;
        }

        $offer = Offer::updateOrCreate(
            ['demand_id' => $demand->id, 'provider_id' => $user->id],
            [...$data, 'status' => OfferStatus::Pending],
        );

        return response()->json(['offer' => $offer], $offer->wasRecentlyCreated ? 201 : 200);
    }

    /** Le client accepte une offre → crée la mission, code de remise, statut attribuée. */
    public function accept(Request $request, Demand $demand, Offer $offer): JsonResponse
    {
        abort_unless($demand->client_id === $request->user()->id, 403);
        abort_unless($offer->demand_id === $demand->id, 404);
        abort_unless($demand->status === DemandStatus::Open, 422, 'Demande déjà pourvue.');
        abort_unless($offer->status === OfferStatus::Pending, 422, 'Offre déjà traitée.');

        $mission = DB::transaction(function () use ($demand, $offer, $request) {
            $offer->update(['status' => OfferStatus::Accepted, 'decided_at' => now()]);
            $demand->offers()->where('id', '!=', $offer->id)->update(['status' => OfferStatus::Rejected, 'decided_at' => now()]);
            $demand->update(['status' => DemandStatus::Attributed]);

            return Mission::create([
                'demand_id' => $demand->id,
                'offer_id' => $offer->id,
                'client_id' => $demand->client_id,
                'provider_id' => $offer->provider_id,
                'status' => MissionStatus::Attributed,
            ]);
        });

        return response()->json([
            'mission' => $mission->load('demand:id,type,title'),
            'message' => 'Offre acceptée. Le code de remise sera communiqué par le prestataire à la livraison.',
        ], 201);
    }

    public function reject(Request $request, Demand $demand, Offer $offer): JsonResponse
    {
        abort_unless($demand->client_id === $request->user()->id, 403);
        abort_unless($offer->status === OfferStatus::Pending, 422);

        $offer->update(['status' => OfferStatus::Rejected, 'decided_at' => now()]);

        return response()->json(['offer' => $offer]);
    }

    /** Le prestataire retire sa propre offre. */
    public function withdraw(Request $request, Demand $demand, Offer $offer): JsonResponse
    {
        abort_unless($offer->provider_id === $request->user()->id, 403);
        abort_unless($offer->status === OfferStatus::Pending, 422);

        $offer->update(['status' => OfferStatus::Withdrawn, 'decided_at' => now()]);

        return response()->json(['offer' => $offer]);
    }
}
