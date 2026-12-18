<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DemandStatus;
use App\Enums\DemandType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Demand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DemandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $query = Demand::with(['client:id,public_alias', 'offers' => fn ($q) => $q->where('status', 'en_attente')])
            ->where('status', DemandStatus::Open->value)
            ->latest();

        if ($type) {
            $query->where('type', $type);
        }

        return response()->json(['demands' => $query->paginate(20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(DemandType::class)],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'budget_max' => ['nullable', 'integer', 'min:0'],
            'city' => ['nullable', 'string', 'max:120'],
            'deadline' => ['nullable', 'date', 'after_or_equal:today'],
            'payload' => ['nullable', 'array'],
        ]);

        $type = DemandType::from($data['type']);
        $payload = $data['payload'] ?? [];
        $payloadRules = Demand::payloadRules($type);
        $payload = validator($payload, $payloadRules)->validate();

        // La description et les champs libres passent par la modération (pas de contact exposé).
        $detection = app(\App\Domain\Moderation\ContactDetector::class)
            ->analyze($data['description'].' '.json_encode($payload));
        abort_if($detection->action === 'block', 422, 'Contenu refusé : coordonnées interdites.');

        $demand = Demand::create([
            ...$data,
            'payload' => $payload,
            'client_id' => $request->user()->id,
            'status' => DemandStatus::Open,
        ]);

        return response()->json(['demand' => $demand->load('client:id,public_alias')], 201);
    }

    public function show(Demand $demand): JsonResponse
    {
        $user = request()->user();
        $isOwner = $demand->client_id === $user->id;
        $isStaff = in_array($user->role, [UserRole::Manager, UserRole::Admin], true);

        // L'adresse d'une maison n'est visible qu'après attribution, pour le prestataire choisi.
        $payload = $demand->payload;
        if ($demand->type === DemandType::House && ! $isOwner && ! $isStaff) {
            $chosen = $demand->mission?->provider_id === $user->id;
            if (! $chosen) {
                unset($payload['address']);
            }
        }

        return response()->json([
            'demand' => array_merge($demand->toArray(), ['payload' => $payload]),
            'offers' => $isOwner || $isStaff
                ? $demand->offers()->with('provider:id,public_alias')->get()
                : [],
        ]);
    }

    public function update(Request $request, Demand $demand): JsonResponse
    {
        abort_unless($demand->client_id === $request->user()->id, 403);
        abort_unless($demand->status === DemandStatus::Open, 422, 'Demande déjà attribuée.');

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'description' => ['sometimes', 'string', 'max:4000'],
            'budget_max' => ['nullable', 'integer', 'min:0'],
            'city' => ['nullable', 'string', 'max:120'],
            'deadline' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $demand->update($data);

        return response()->json(['demand' => $demand->fresh()]);
    }

    public function destroy(Demand $demand): JsonResponse
    {
        $user = request()->user();
        abort_unless($demand->client_id === $user->id || in_array($user->role, [UserRole::Manager, UserRole::Admin], true), 403);

        $demand->update(['status' => DemandStatus::Cancelled]);

        return response()->json(['message' => 'Demande annulée.']);
    }

    /** Demandes du client connecté. */
    public function mine(Request $request): JsonResponse
    {
        return response()->json([
            'demands' => $request->user()->demands()->with('mission')->latest()->paginate(20),
        ]);
    }

    /** Missions du client ou du prestataire connecté. */
    public function myMissions(Request $request): JsonResponse
    {
        $user = $request->user();
        $missions = \App\Models\Mission::with(['demand:id,type,title', 'payment:id,status,amount'])
            ->where(fn ($q) => $q->where('client_id', $user->id)->orWhere('provider_id', $user->id))
            ->latest()->paginate(20);

        return response()->json(['missions' => $missions]);
    }
}
