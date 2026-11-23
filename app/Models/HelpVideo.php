<?php

namespace App\Models;

use App\Enums\HelpVideoAudience;
use Database\Factories\HelpVideoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Une vidéo de formation de l'onglet « Aide ».
 *
 * Le fichier est sur le disque privé `local`, jamais sous `public/` : il ne
 * sort que par HelpVideoController::stream(), à une session qui a le droit de
 * le voir. Il arrive par morceaux (HelpVideoUploadController) ; tant que
 * `published_at` est null, la vidéo n'existe pour personne.
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property HelpVideoAudience $audience
 * @property int $position
 * @property string $path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int $size_bytes
 * @property int $received_bytes
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'description', 'audience', 'position', 'path', 'original_name', 'size_bytes'])]
class HelpVideo extends Model
{
    /** @use HasFactory<HelpVideoFactory> */
    use HasFactory, Prunable;

    /** Le disque des vidéos : privé, servi par le contrôleur seulement. */
    public const DISK = 'local';

    /** Taille maximale d'une vidéo : 2 Go. */
    public const MAX_SIZE_BYTES = 2 * 1024 ** 3;

    /**
     * Taille d'un morceau d'envoi : 4 Mo. Sous le `post_max_size` de 8 Mo
     * que PHP pose par défaut, qu'un hébergement mutualisé ne laisse pas
     * toujours relever : c'est ce qui permet de déposer une vidéo de 180 Mo
     * sans toucher à la configuration du serveur.
     */
    public const CHUNK_BYTES = 4 * 1024 ** 2;

    /** Un envoi resté incomplet au-delà de ce délai est abandonné. */
    public const ABANDONED_AFTER_HOURS = 24;

    /**
     * The default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'received_bytes' => 0,
    ];

    /**
     * Bootstrap the model: the file goes with the row, whichever way the row
     * goes — removed by the administrator, or pruned as an abandoned upload.
     */
    protected static function booted(): void
    {
        static::deleted(function (HelpVideo $video) {
            Storage::disk(self::DISK)->delete($video->path);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => HelpVideoAudience::class,
            'position' => 'integer',
            'size_bytes' => 'integer',
            'received_bytes' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Uploads begun and never finished, past a day.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('published_at')
            ->where('created_at', '<', now()->subHours(self::ABANDONED_AFTER_HOURS));
    }

    /**
     * Limit the query to the published videos the user's space may watch.
     *
     * The network administrator sees every video, since it manages them; an
     * officine sees those meant for everyone and for the officines.
     *
     * @param  Builder<HelpVideo>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->whereNotNull('published_at');

        if (! Gate::forUser($user)->allows('manage-network')) {
            $query->whereIn('audience', [HelpVideoAudience::Everyone, HelpVideoAudience::Pharmacies]);
        }
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function isFullyReceived(): bool
    {
        return $this->received_bytes >= $this->size_bytes;
    }

    /**
     * Mark the upload complete: from now on the video is listed and served.
     */
    public function publish(string $mimeType): void
    {
        $this->forceFill(['mime_type' => $mimeType, 'published_at' => now()])->save();
    }
}
