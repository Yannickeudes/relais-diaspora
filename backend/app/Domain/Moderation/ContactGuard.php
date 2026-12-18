<?php

namespace App\Domain\Moderation;

use App\Enums\AlertType;
use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\Mission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applique la politique de modération : journalisation des détections,
 * alertes responsable, et restriction en cas de récidive (3 détections / 7 jours).
 */
class ContactGuard
{
    public function __construct(private readonly ContactDetector $detector) {}

    /**
     * Analyse un texte dans un contexte (mission, auteur).
     * Retourne le résultat ; crée alertes et restrictions en base.
     */
    public function check(string $text, ?Mission $mission, User $author): DetectionResult
    {
        $result = $this->detector->analyze($text);

        if ($result->action === 'allow') {
            return $result;
        }

        DB::transaction(function () use ($result, $mission, $author) {
            $type = in_array('demande_de_contact_tiers', $result->reasons, true)
                ? AlertType::ContactEscalation
                : AlertType::ContactAttempt;

            Alert::create([
                'user_id' => $author->id,
                'mission_id' => $mission?->id,
                'type' => $type,
                'detail' => [
                    'score' => $result->score,
                    'action' => $result->action,
                    'reasons' => $result->reasons,
                    'masked_text' => mb_substr($result->maskedText, 0, 200),
                ],
            ]);

            // Récidive : seuil configurable → restriction du compte.
            $threshold = (int) config('moderation.alert_threshold', 3);
            $windowDays = (int) config('moderation.alert_window_days', 7);
            $count = Alert::where('user_id', $author->id)
                ->where('created_at', '>=', now()->subDays($windowDays))
                ->count();

            if ($count >= $threshold && $author->status === 'active') {
                $author->update(['status' => 'restricted']);
                Alert::create([
                    'user_id' => $author->id,
                    'mission_id' => $mission?->id,
                    'type' => AlertType::Recidivism,
                    'detail' => ['detections' => $count, 'window_days' => $windowDays],
                ]);
            }
        });

        return $result;
    }
}
