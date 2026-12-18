<?php

use App\Domain\Payment\PaymentStateMachine;
use App\Enums\PaymentStatus;

it('accepte uniquement les transitions prévues', function (PaymentStatus $from, PaymentStatus $to, bool $allowed) {
    expect(PaymentStateMachine::canTransition($from, $to))->toBe($allowed);
})->with([
    'initie→attente_fonds' => [PaymentStatus::Initiated, PaymentStatus::AwaitingFunds, true],
    'attente_fonds→sequestre' => [PaymentStatus::AwaitingFunds, PaymentStatus::Escrowed, true],
    'sequestre→versement_envoye' => [PaymentStatus::Escrowed, PaymentStatus::DisbursementSent, true],
    'versement_envoye→attente_confirmation' => [PaymentStatus::DisbursementSent, PaymentStatus::AwaitingConfirmation, true],
    'attente_confirmation→cloture' => [PaymentStatus::AwaitingConfirmation, PaymentStatus::Closed, true],
    'litige→cloture' => [PaymentStatus::Disputed, PaymentStatus::Closed, true],
    'cloture→initie (interdit)' => [PaymentStatus::Closed, PaymentStatus::Initiated, false],
    'initie→cloture direct (interdit)' => [PaymentStatus::Initiated, PaymentStatus::Closed, false],
    'sequestre→cloture direct (interdit)' => [PaymentStatus::Escrowed, PaymentStatus::Closed, false],
    'rembourse→cloture (interdit)' => [PaymentStatus::Refunded, PaymentStatus::Closed, false],
]);

it('mappe les événements PSP aux transitions', function () {
    expect(PaymentStateMachine::transitionForPspEvent('escrow.funded', PaymentStatus::AwaitingFunds))
        ->toBe(PaymentStatus::Escrowed);
    expect(PaymentStateMachine::transitionForPspEvent('escrow.funded', PaymentStatus::Closed))
        ->toBeNull();
});
