<?php

use App\Models\Mission;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

/*
| Autorisation des canaux temps réel.
| Canal mission.{id} : réservé aux deux participants (+ responsables/admin).
*/
Broadcast::channel('mission.{missionId}', function (User $user, int $missionId) {
    $mission = Mission::find($missionId);
    if (! $mission) {
        return false;
    }

    return $user->canAccessMission($mission);
});

/* Canal utilisateur pour les notifications personnelles. */
Broadcast::channel('user.{userId}', function (User $user, int $userId) {
    return $user->id === $userId;
});
