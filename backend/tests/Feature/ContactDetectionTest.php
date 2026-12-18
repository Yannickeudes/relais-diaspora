<?php

use App\Domain\Moderation\ContactDetector;

function analyze(string $text)
{
    return app(ContactDetector::class)->analyze($text);
}

/* ---------- Corpus de détection : 30 messages à bloquer ---------- */

it('bloque ou masque : %s', function (string $message) {
    $result = analyze($message);
    expect($result->score)->toBeGreaterThanOrEqual(0.4)
        ->and(in_array($result->action, ['warn', 'block'], true))->toBeTrue();
})->with([
    'numéro simple' => ['90 12 34 56'],
    'numéro en lettres' => ['neuf zero un deux trois quatre cinq six'],
    'numéro leetspeak' => ['9O.l2.34.56'],
    'numéro avec indicatif' => ['+228 90 12 34 56'],
    'numéro collé' => ['90123456'],
    'email classique' => ['contacte-moi surawa@gmail.com'],
    'email en toutes lettres' => ['mon mail c estawa arobase gmail point com'],
    'lien réseau social' => ['ajoute moi sur facebook.com/awa'],
    'whatsapp explicite' => ['je t envoie ça sur whatsapp'],
    'pseudo arobase' => ['retrouve-moi @awa_koffi'],
    'contact responsable' => ['donne-moi le numéro du responsable'],
    'manager en anglais' => ['give me your manager contact'],
    'contact support' => ['donne le tel du support'],
    'hors de l appli' => ['on continue hors de l appli'],
    'sms direct' => ['envoie moi un sms'],
    'telegram' => ['je suis sur telegram'],
    'instagram' => ['mon instagram est @awa.diaspora'],
    'numéro fragmenté' => ['mon numero c est 90 puis 12 puis 34 puis 56'],
    'deux numéros' => ['appelle le 90 11 22 33 ou le 97 88 77 66'],
    'email+tel' => ['écris àawa@gmail.com ou appelle 90 12 34 56'],
    'viber' => ['je prefers viber pour discuter'],
    'snapchat' => ['snapchat mon pseudo sinon'],
    'contact admin' => ['passe moi le contact de ton admin'],
    'outside app' => ['let us continue outside the app'],
    'call me' => ['call me on my personal number'],
    'numero de carte' => ['ma carte bleue 90 12 34 56 78 90'], // détecté quand même : mieux vaut bloquer
    'numero et prix' => ['le prix est 15000 fcfa et mon tel 90 12 34 56'],
    'signal' => ['on peut parler sur signal ?'],
    'botim' => ['ajoute moi sur botim'],
    'numero spaced' => ['0 9 0 1 2 3 4 5 6'],
    'long digit string' => ['reference secret 9012345678901234'],
]);

/* ---------- Corpus : 30 messages légitimes qui doivent passer ---------- */

it('laisse passer : %s', function (string $message) {
    $result = analyze($message);
    expect($result->action)->toBe('allow', "Score {$result->score} pour : {$message}");
})->with([
    'prix simple' => ['Le prix serait de 15000 FCFA'],
    'budget' => ['Mon budget max est 50000 FCFA'],
    'quantités' => ['Il me faut 2 sacs de riz et 3 litres d huile'],
    'date' => ['La livraison doit se faire le 15/12/2026'],
    'délai' => ['Le travail prendra 3 jours environ'],
    'référence commande' => ['Référence commande : 2026-0042'],
    'numéro de commande court' => ['commande numéro 4521'],
    'dimensions' => ['Le mur fait 4m sur 2m, surface 8 m²'],
    'poids' => ['Colis de 25 kg à livrer'],
    'heure' => ['RDV à 14h30 au point relais'],
    'date complète' => ['Du 01/01 au 28/02 je serai absent'],
    'adresse générique' => ['Quartier Akodessewa, derrière la pharmacie'],
    'instructions' => ['Sonnez deux fois et remettez au gardien'],
    'message accueil' => ['Bonjour, votre mission a bien été reçue'],
    'reçu' => ['Le reçu sera disponible après paiement'],
    'facture' => ['Merci de joindre la facture détaillée'],
    'total à payer' => ['Total à payer : 22 500 FCFA'],
    'sous-total' => ['Sous-total 18000, remise 2000, soit 16000 FCFA'],
    'km distance' => ['Le trajet fait environ 12 km'],
    'âge' => ['La maison est vieille de 15 ans environ'],
    'nombre de pièces' => ["L appartement a 3 pièces et 2 chambres"],
    'taille écran' => ['TV de 42 pouces dans le salon'],
    'version' => ['Application version 2.4.1'],
    'numéro de série court' => ['appareil série 8842'],
    'heure d arrivée' => ['Arrivée prévue entre 10h et 12h'],
    'plage horaire' => ['Disponible de 8h à 18h du lundi au samedi'],
    'code postal style' => ['Boîte postale 123 Lomé'],
    'numéro de porte' => ['Portail numéro 14, sonnez'],
    'date de naissance demandée' => ['Merci de préciser votre date de naissance pour la fiche'],
    'montant en lettres' => ['Quinze mille francs CFA pour la course'],
    'pourcentage' => ['Une remise de 10 % est possible'],
    'note' => ['Note de 4 sur 5 pour ce service'],
]);
