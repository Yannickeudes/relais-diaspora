<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Calls\LiveKitTokenService;
use App\Domain\Moderation\ContactGuard;
use App\Events\MessagePosted;
use App\Events\MissionStepDeclared;
use App\Enums\MissionStatus;
use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\MissionStep;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MissionController extends Controller
{
    public function show(Mission $mission): JsonResponse
    {
        $this->authorizeAccess($mission);
        $counterpart = $this->counterpartAlias($mission);

        // Ne jamais sérialiser client/provider : uniquement le pseudonyme.
        $mission->unsetRelation('client')->unsetRelation('provider');

        return response()->json([
            'mission' => $mission->load([
                'demand:id,type,title,description,budget_max,city,deadline,payload,status',
                'offer:id,price,delay_days,status',
                'payment:id,status,amount,currency',
                'review',
            ]),
            'counterpart' => $counterpart,
        ]);
    }

    public function steps(Mission $mission): JsonResponse
    {
        $this->authorizeAccess($mission);

        return response()->json([
            'steps' => $mission->steps()->with(['author:id,public_alias', 'milestone'])->oldest()->get()
                ->map(fn (MissionStep $s) => [...$s->toArray(), 'author_alias' => $s->author->public_alias]),
        ]);
    }

    /** Déclaration d'étape / preuve (photo, note) par un participant. */
    public function storeStep(Request $request, Mission $mission): JsonResponse
    {
        $this->authorizeAccess($mission);
        abort_if(in_array($mission->status, [MissionStatus::Confirmed, MissionStatus::Cancelled], true), 422, 'Mission clôturée.');

        $user = $request->user();
        $isProvider = $mission->provider_id === $user->id;

        $data = $request->validate([
            'type' => ['required', 'string', 'in:debut,preuve,en_route,livraison,compte_rendu,photo,annulation,jalon'],
            'note' => ['nullable', 'string', 'max:2000'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:100000000'], // jalon de paiement (F16)
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        if (($data['note'] ?? null) && $isProvider) {
            // Modération des notes de preuve.
            $result = app(ContactGuard::class)->check($data['note'], $mission, $user);
            abort_if($result->action === 'block', 422, 'Note refusée : coordonnées interdites.');
            $data['note'] = $result->maskedText;
        }

        $step = null;
        if ($request->hasFile('photo')) {
            // Métadonnées EXIF supprimées à la volée (re-encodage).
            $path = $this->storeSanitizedImage($request->file('photo'), 'missions/'.$mission->id);
            $data['file_path'] = $path;
        }
        unset($data['photo']);

        $step = MissionStep::create([
            ...$data,
            'mission_id' => $mission->id,
            'author_id' => $user->id,
        ]);

        $this->advanceMissionStatus($mission, $data['type']);
        MissionStepDeclared::dispatch($step->fresh('author:id,public_alias'));

        return response()->json(['step' => $step], 201);
    }

    /** Messages du chat de mission — filtrés avant diffusion. */
    public function messages(Mission $mission): JsonResponse
    {
        $this->authorizeAccess($mission);

        return response()->json([
            'messages' => $mission->messages()->with('user:id,public_alias')->oldest()->limit(200)->get()
                ->map(fn ($m) => [...$m->toArray(), 'author_alias' => $m->user->public_alias]),
        ]);
    }

    public function storeMessage(Request $request, Mission $mission, ContactGuard $guard): JsonResponse
    {
        $this->authorizeAccess($mission);
        abort_if(in_array($mission->status, [MissionStatus::Confirmed, MissionStatus::Cancelled], true), 422, 'Mission clôturée.');

        $user = $request->user();
        abort_if($user->status === 'restricted', 403, 'Compte restreint : messagerie désactivée.');

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $result = $guard->check($data['body'], $mission, $user);
        if ($result->action === 'block') {
            return response()->json([
                'message' => 'Message refusé : la plateforme interdit tout échange de coordonnées.',
                'detection' => $result->toArray(),
            ], 422);
        }

        $message = $mission->messages()->create([
            'user_id' => $user->id,
            'body' => $result->action === 'warn' ? $result->maskedText : $data['body'],
            'original_body' => $result->action === 'warn' ? $data['body'] : null,
            'was_filtered' => $result->action === 'warn',
            'detection_score' => $result->score,
            'detection' => $result->action === 'warn' ? ['reasons' => $result->reasons] : null,
        ]);

        MessagePosted::dispatch($message->load('user:id,public_alias'));

        return response()->json([
            'message' => [...$message->toArray(), 'author_alias' => $user->public_alias],
            'warning' => $result->action === 'warn' ? 'Certains éléments ont été masqués (coordonnées interdites).' : null,
        ], 201);
    }

    /** Jeton d'appel audio : participants uniquement, identité = pseudonyme. */
    public function callToken(Mission $mission): JsonResponse
    {
        $this->authorizeAccess($mission);

        $token = LiveKitTokenService::fromConfig()->tokenFor(request()->user(), $mission->id);

        return response()->json($token);
    }

    /** Le prestataire génère le code de remise à usage unique (remis de vive voix). */
    public function generateDeliveryCode(Mission $mission): JsonResponse
    {
        abort_unless($mission->provider_id === request()->user()->id, 403);
        abort_unless(in_array($mission->status, [MissionStatus::InProgress, MissionStatus::EnRoute, MissionStatus::ProofSubmitted], true), 422);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $mission->update(['delivery_code_hash' => hash('sha256', $code)]);

        return response()->json(['delivery_code' => $code]);
    }

    /** Téléchargement d'une preuve : contrôle des droits avant service du fichier. */
    public function stepFile(Mission $mission, MissionStep $step): StreamedResponse
    {
        $this->authorizeAccess($mission);
        abort_unless($step->mission_id === $mission->id && $step->file_path, 404);

        return Storage::disk('local')->download($step->file_path);
    }

    /** Avis après clôture (auteur = client, mission confirmée). */
    public function storeReview(Request $request, Mission $mission): JsonResponse
    {
        abort_unless($mission->client_id === $request->user()->id, 403);
        abort_unless($mission->status === MissionStatus::Confirmed, 422, 'Avis possible après confirmation.');

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['comment'] ?? null) {
            $result = app(ContactGuard::class)->check($data['comment'], $mission, $request->user());
            abort_if($result->action === 'block', 422, 'Commentaire refusé.');
            $data['comment'] = $result->maskedText;
        }

        $review = Review::updateOrCreate(
            ['mission_id' => $mission->id],
            ['author_id' => $request->user()->id, 'rating' => $data['rating'], 'comment' => $data['comment'] ?? null],
        );

        return response()->json(['review' => $review], 201);
    }

    private function authorizeAccess(Mission $mission): void
    {
        abort_unless(request()->user()->canAccessMission($mission), 403);
    }

    private function counterpartAlias(Mission $mission): string
    {
        $user = request()->user();
        $other = $mission->client_id === $user->id ? $mission->provider : $mission->client;

        return $other?->public_alias ?? 'inconnu';
    }

    private function advanceMissionStatus(Mission $mission, string $stepType): void
    {
        $map = [
            'debut' => MissionStatus::InProgress,
            'preuve' => MissionStatus::ProofSubmitted,
            'en_route' => MissionStatus::EnRoute,
            'livraison' => MissionStatus::Delivered,
        ];
        $target = $map[$stepType] ?? null;
        if ($target && $this->statusRank($target) >= $this->statusRank($mission->status)) {
            $mission->update(['status' => $target, 'delivered_at' => $target === MissionStatus::Delivered ? now() : $mission->delivered_at]);
        }
    }

    private function statusRank(MissionStatus $s): int
    {
        return match ($s) {
            MissionStatus::Attributed => 0,
            MissionStatus::InProgress => 1,
            MissionStatus::ProofSubmitted => 2,
            MissionStatus::EnRoute => 3,
            MissionStatus::Delivered => 4,
            MissionStatus::Confirmed => 5,
            MissionStatus::Cancelled, MissionStatus::Disputed => -1,
        };
    }

    /** Re-encodage GD de l'image : supprime les métadonnées EXIF. */
    private function storeSanitizedImage(\Illuminate\Http\UploadedFile $file, string $dir): string
    {
        $image = imagecreatefromstring(file_get_contents($file->getRealPath()));
        if ($image === false) {
            abort(422, 'Image illisible.');
        }
        $name = $dir.'/'.Str::uuid().'.jpg';
        $abs = storage_path('app/private/'.$name);
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($abs));
        imagejpeg($image, $abs, 85);
        imagedestroy($image);

        return $name;
    }
}
