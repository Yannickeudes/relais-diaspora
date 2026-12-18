<?php

use App\Enums\DemandStatus;
use App\Models\Demand;
use App\Models\Offer;

function makeMission(\App\Models\User $client, \App\Models\User $provider, array $overrides = []): \App\Models\Mission
{
    $demand = Demand::create([
        'client_id' => $client->id,
        'type' => 'course',
        'title' => 'Courses du mois',
        'description' => 'Provisions pour la semaine.',
        'budget_max' => 50000,
        'city' => 'Lomé',
        'status' => DemandStatus::Open,
        'payload' => ['items' => [['name' => 'Riz', 'quantity' => 2]]],
    ]);

    $offer = Offer::create([
        'demand_id' => $demand->id,
        'provider_id' => $provider->id,
        'price' => 15000,
        'status' => 'en_attente',
    ]);

    return \App\Models\Mission::create(array_merge([
        'demand_id' => $demand->id,
        'offer_id' => $offer->id,
        'client_id' => $client->id,
        'provider_id' => $provider->id,
        'status' => 'attribuee',
    ], $overrides));
}
