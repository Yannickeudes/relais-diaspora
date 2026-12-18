<?php

namespace App\Domain\Moderation;

/**
 * Détecteur de partage de coordonnées — règles + dictionnaire, côté serveur.
 *
 * Chaîne : normaliser → règles/dictionnaire → score → décision → journalisation.
 * Seuils configurables : CONTACT_BLOCK_SCORE (défaut 0.75), CONTACT_WARN_SCORE (défaut 0.45).
 * Les prix, quantités, dates et numéros de commande ne doivent PAS déclencher.
 */
class ContactDetector
{
    private const LEET = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's',
        '7' => 't', '8' => 'b', '$' => 's', '!' => 'i',
    ];

    /** Chiffres en toutes lettres (FR) → chiffres, pour la détection téléphone. */
    private const SPELLED_DIGITS = [
        'zero' => '0', 'un' => '1', 'une' => '1', 'deux' => '2', 'trois' => '3',
        'quatre' => '4', 'cinq' => '5', 'six' => '6', 'sept' => '7', 'huit' => '8', 'neuf' => '9',
    ];

    /** Leetspeak inverse limité : lettres ambiguës → chiffres (scan téléphone). */
    private const LEET_TO_DIGIT = ['o' => '0', 'l' => '1', 'i' => '1'];

    /** Termes qui autorisent un groupe de chiffres (prix, quantités, dates, références). */
    private const NUMERIC_ALLOWLIST = [
        'fcfa', 'cfa', 'xof', 'f cfa', 'prix', 'budget', 'cout', 'coût',
        'montant', 'pay', 'paiement', 'payé', 'euros', 'euros', 'usd',
        'quantite', 'quantité', 'pieces', 'pièces', 'sacs', 'litres', 'litres',
        'kg', 'km', 'cm', 'mm', 'jour', 'jours', 'heure', 'heures', 'semaine',
        'mois', 'an', 'ans', 'date', 'deadline', 'échéance', 'commande',
        'reference', 'référence', 'n°', 'numero de commande', 'facture',
        'recu', 'reçu', 'total', 'sous-total', 'remise', 'avoir',
        'imei', 'iban', 'serie', 'matricule', 'ticket', 'virement',
        'promo', 'code', 'numéro de série', 'numero de serie',
    ];

    /** Demandes explicites de contact d'un responsable / contournement. */
    private const CIRCUMVENTION_PATTERNS = [
        'numero du responsable', 'numéro du responsable', 'contact du responsable',
        'tel du responsable', 'téléphone du responsable', 'appelle le responsable',
        'parle au responsable', 'give me your manager', 'manager contact',
        'contact the manager', 'contact de ton patron', 'numero de ton chef',
        'hors de l appli', 'hors de l\'appli', 'hors appli', 'en dehors de l appli',
        'en dehors de l\'appli', 'continue hors', 'on continue sur whatsapp',
        'on continue par sms', 'je t envoie mon numero', 'mon numero est',
        'mon numéro est', 'appelle moi', 'call me on', 'text me on',
        'envoie moi un sms', 'envoie-moi un sms', 'whatsapp moi', 'snapchat',
        'telegram', 'messenger', 'instagram', 'facebook', 'tiktok', 'signal',
        'viber', 'imo', 'botim',
        'insta', ' sur fb', ' sur snap', ' sur wat', ' discord ',
        // Contact d'un tiers / support
        'tel du support', 'numero du support', 'numéro du support',
        'contact du support', 'service client', 'support technique',
        'contact de ton admin', 'numero de ton admin', 'contact admin',
        'donne le tel', 'donne-moi le tel', 'passe moi le contact',
        // Anglais
        'outside the app', 'outside of the app', 'off the app',
        'continue outside', 'let us continue', 'reach me on',
        'my personal number', 'personal phone',
    ];

    private float $blockScore;

    private float $warnScore;

    public function __construct()
    {
        $this->blockScore = (float) config('moderation.block_score', 0.75);
        $this->warnScore = (float) config('moderation.warn_score', 0.45);
    }

    /**
     * Analyse un texte libre (chat, description, commentaire, profil).
     */
    public function analyze(string $text): DetectionResult
    {
        $normalized = $this->normalize($text);
        $base = $this->normalizeBase($text);
        $emailSrc = $this->normalizeEmailSource($text);
        $reasons = [];
        $score = 0.0;
        $masked = $text;

        // 1. Coordonnées contact d'un tiers (responsable, support) → blocage + alerte.
        if ($this->matchesAny($normalized, self::CIRCUMVENTION_PATTERNS)) {
            $reasons[] = 'demande_de_contact_tiers';
            $score += 0.9;
        }

        // 2. Adresse e-mail ou "nom arobase domaine".
        $emailHits = $this->findEmailLike($normalized, $emailSrc);
        if ($emailHits !== []) {
            $reasons[] = 'email';
            $score += 0.85;
            $masked = $this->maskRanges($masked, $emailHits);
        }

        // 3. Numéro de téléphone, même déguisé (>= 8 chiffres sur une fenêtre courte).
        $phoneHits = $this->findPhoneLike($base, $text);
        if ($phoneHits !== []) {
            $reasons[] = 'telephone';
            $score += 0.9;
            $masked = $this->maskRanges($masked, $phoneHits);
        }

        // 4. Réseaux sociaux / messageries : simple mention = warn (masqué) ;
        //    le blocage vient des motifs de contournement ou d'une coordonnée.
        $socialHits = $this->findSocial($normalized);
        if ($socialHits !== []) {
            $reasons[] = 'reseau_social';
            $score += 0.6;
            $masked = $this->maskRanges($masked, $socialHits);
        }

        // 5. Compte @pseudo isolé.
        if (preg_match('/(?<![\w])@[a-z0-9_.]{3,}/u', $normalized, $m, PREG_OFFSET_CAPTURE)) {
            $reasons[] = 'pseudo_arobase';
            $score += 0.7;
        }

        // 6. Fragment de numéro coupé ("mon numero c'est", "je te donne mon numero").
        if (preg_match('/(mon|mes|le|un)\s+(numero|numéro|tel|téléphone|contact|whatsapp)\s+(c est|est|ci-dessous|:)/u', $text)
            || preg_match('/\b\d{2,4}\s+(et|puis|ensuite)\s+\d{2,4}\b/u', $normalized)) {
            $reasons[] = 'fragment_numero';
            $score += 0.6;
        }

        $score = min(1.0, $score);

        $action = match (true) {
            $score >= $this->blockScore => 'block',
            $score >= $this->warnScore => 'warn',
            default => 'allow',
        };

        if ($action === 'block') {
            $masked = $this->maskAll($masked);
        }

        return new DetectionResult($score, $action, $masked, $reasons);
    }

    /**
     * Normalisation de base : minuscules, sans accents, séparateurs unifiés.
     * Aucun mapping leetspeak (les chiffres doivent rester intacts).
     */
    private function normalizeBase(string $text): string
    {
        $t = mb_strtolower($text);
        $t = strtr($t, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ç' => 'c', 'ñ' => 'n', '’' => "'", '‘' => "'",
        ]);
        $t = preg_replace('/[\s.\-\/\\_|+]+/u', ' ', $t) ?? $t;
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;

        return trim($t);
    }

    /**
     * Normalisation pour le repérage de mots-clés : base + leetspeak.
     */
    public function normalize(string $text): string
    {
        return strtr($this->normalizeBase($text), self::LEET);
    }

    /**
     * Source pour la détection d'e-mails : minuscules/sans accents,
     * mais '@' et '.' conservés.
     */
    private function normalizeEmailSource(string $text): string
    {
        $t = mb_strtolower($text);

        return strtr($t, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
    }

    private function matchesAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            $n = $this->normalize($needle);
            if (str_contains($haystack, $n)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array{0:int,1:int}> plages [offset, length] dans le texte original. */
    private function findEmailLike(string $normalized, string $emailSrc): array
    {
        $ranges = [];
        // motif classique x@y.z (sur le texte préservant '@' et '.')
        if (preg_match_all('/[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+/u', $emailSrc, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$match, $pos]) {
                $ranges[] = [$pos, strlen($match)];
            }
        }
        // "nom arobase domaine point com"
        if (preg_match('/\b([a-z0-9._-]{2,})\s+arobase\s+([a-z0-9-]+(\s+(point|dot)\s+[a-z]{2,})+)/u', $normalized, $m, PREG_OFFSET_CAPTURE)) {
            $ranges[] = [$m[0][1], strlen($m[0][0])];
        }

        return $ranges;
    }

    /**
     * Détecte les suites d'au moins 8 chiffres assimilables à un téléphone,
     * en ignorant les contextes numériques autorisés (prix, dates, références).
     *
     * @return array<int, array{0:int,1:int}>
     */
    private function findPhoneLike(string $normalized, string $original): array
    {
        $ranges = [];

        // Reconstruire une source "chiffres" :
        // 1. chiffres en toutes lettres → chiffres ("neuf zero un…"),
        // 2. leetspeak inverse limité (o→0, l→1, i→1) pour "9O.l2.34.56".
        $src = preg_replace_callback(
            '/\b(zero|un|une|deux|trois|quatre|cinq|six|sept|huit|neuf)\b/u',
            fn ($m) => self::SPELLED_DIGITS[$m[1]],
            $normalized
        ) ?? $normalized;
        // Contexte sans leetspeak pour la recherche de termes autorisés
        // (même longueur que $src : strtr 1:1).
        $contextSrc = $src;
        $src = strtr($src, self::LEET_TO_DIGIT);

        // Masquer les dates et heures pour ne pas les confondre avec des numéros.
        // Format jj/mm/aaaa devient "jj mm aaaa" après normalisation : on masque
        // les deux formes. Le lookahead évite de tronquer un numéro en 4 groupes.
        $scan = preg_replace_callback(
            '/\b(\d{1,2}) (\d{1,2}) (\d{2,4})\b(?! \d{2}\b)|\b(\d{1,2})h(\d{2})\b/iu',
            function ($m) {
                // Date jj/mm/aaaa : valider les plages pour ne pas masquer un numéro.
                if (isset($m[3]) && $m[3] !== '') {
                    $day = (int) $m[1];
                    $month = (int) $m[2];
                    $year = (int) $m[3];
                    $isDate = $day >= 1 && $day <= 31 && $month >= 1 && $month <= 12
                        && ($year >= 1900 || strlen($m[3]) <= 2);

                    return $isDate ? str_repeat(' ', mb_strlen($m[0])) : $m[0];
                }

                return str_repeat(' ', mb_strlen($m[0]));
            },
            $src
        ) ?? $src;

        $len = mb_strlen($scan);
        // Fenêtre large : un numéro très espacé ("9 0 1 2…") prend ~2 car./chiffre.
        for ($i = 0; $i < $len; $i++) {
            $window = mb_substr($scan, $i, 22);
            $digits = preg_replace('/\D/', '', $window);
            if (strlen($digits) >= 8) {
                $match = $this->extractDigitSequence($window);
                if ($match !== null) {
                    $digitCount = strlen(preg_replace('/\D/', '', $match));
                    if ($digitCount < 8) {
                        continue;
                    }
                    // Une suite de >= 12 chiffres ressemble à une carte : toujours suspecte.
                    $contextAllowed = $digitCount < 12
                        && $this->hasNumericAllowlistNear($contextSrc, $i, mb_strlen($match));
                    if (! $contextAllowed) {
                        $ranges[] = [$i, mb_strlen($match)];
                        $i += mb_strlen($match);
                        continue;
                    }
                }
            }
        }

        // Reconnaître aussi les formats avec indicatif : +228 90 12 34 56 etc.
        if (preg_match('/(\+?\d{3})?[\s.]?\d{2}[\s.]\d{2}[\s.]\d{2}[\s.]\d{2}/u', $original, $m, PREG_OFFSET_CAPTURE)) {
            $ranges[] = [$m[0][1], strlen($m[0][0])];
        }

        return $this->mergeRanges($ranges);
    }

    /**
     * Un terme autorisant les chiffres (prix, référence, série…) doit être
     * collé au nombre : il doit se terminer à ≤ 10 caractères avant le début
     * de la séquence, ou commencer à ≤ 10 caractères après sa fin.
     */
    private function hasNumericAllowlistNear(string $normalized, int $pos, int $matchLen): bool
    {
        $before = mb_substr($normalized, max(0, $pos - 40), min(40, $pos));
        $after = mb_substr($normalized, $pos + $matchLen, 40);

        foreach (self::NUMERIC_ALLOWLIST as $rawTerm) {
            $term = $this->normalizeBase($rawTerm);
            if ($term === '') {
                continue;
            }
            // Le terme doit se terminer près du début de la séquence.
            $offset = 0;
            while (($p = mb_strpos($before, $term, $offset)) !== false) {
                $termEnd = $p + mb_strlen($term);
                $distance = mb_strlen($before) - $termEnd; // chars entre fin du terme et début du nombre
                if ($distance <= 10) {
                    return true;
                }
                $offset = $p + 1;
            }
            // …ou commencer près de sa fin.
            $offset = 0;
            while (($p = mb_strpos($after, $term, $offset)) !== false) {
                if ($p <= 10) {
                    return true;
                }
                $offset = $p + 1;
            }
        }

        return false;
    }

    /** Extrait la plus longue suite de chiffres/séparateurs commençant à l'offset 0 de la fenêtre. */
    private function extractDigitSequence(string $window): ?string
    {
        if (preg_match('/^\+?\d[\d\s.\-()]{6,}\d/', $window, $m)) {
            $digits = preg_replace('/\D/', '', $m[0]);
            if (strlen($digits) >= 8) {
                return $m[0];
            }
        }

        return null;
    }

    private function findSocial(string $normalized): array
    {
        $ranges = [];
        $terms = ['whatsapp', 'telegram', 'instagram', 'facebook', 'messenger', 'tiktok', 'snapchat', 'viber', 'imo', 'botim', 'signal', 'insta', 'discord'];
        foreach ($terms as $term) {
            $offset = 0;
            while (($pos = mb_strpos($normalized, $term, $offset)) !== false) {
                $ranges[] = [$pos, mb_strlen($term)];
                $offset = $pos + 1;
            }
        }

        return $this->mergeRanges($ranges);
    }

    /** @param array<int, array{0:int,1:int}> $ranges */
    private function maskRanges(string $text, array $ranges): string
    {
        // Applique sur le texte original via correspondance approximative :
        // les offsets normalisés ≈ offsets originaux pour les caractères ASCII.
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($ranges as [$pos, $len]) {
            for ($i = $pos; $i < $pos + $len && $i < count($chars); $i++) {
                if (ctype_alnum($chars[$i]) || in_array($chars[$i], ['@', '.', '_', '-'], true)) {
                    $chars[$i] = '•';
                }
            }
        }

        return implode('', $chars);
    }

    private function maskAll(string $text): string
    {
        return str_repeat('•', min(mb_strlen($text), 200));
    }

    /** @param array<int, array{0:int,1:int}> $ranges */
    private function mergeRanges(array $ranges): array
    {
        usort($ranges, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($ranges as [$pos, $len]) {
            $end = $pos + $len;
            if ($merged !== [] && $pos <= end($merged)[0] + end($merged)[1]) {
                $last = array_pop($merged);
                $merged[] = [$last[0], max($last[1], $end - $last[0])];
            } else {
                $merged[] = [$pos, $len];
            }
        }

        return $merged;
    }
}
