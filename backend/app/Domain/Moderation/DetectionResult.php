<?php

namespace App\Domain\Moderation;

/**
 * Résultat de l'analyse d'un texte.
 * action : allow (diffusion), warn (diffusion masquée + avertissement), block (rejet + alerte).
 */
final class DetectionResult
{
    public function __construct(
        public readonly float $score,
        public readonly string $action, // allow|warn|block
        public readonly string $maskedText,
        public readonly array $reasons = [],
    ) {}

    public function toArray(): array
    {
        return [
            'score' => round($this->score, 3),
            'action' => $this->action,
            'masked_text' => $this->maskedText,
            'reasons' => $this->reasons,
        ];
    }
}
