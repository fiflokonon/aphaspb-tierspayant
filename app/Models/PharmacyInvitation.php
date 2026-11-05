<?php

namespace App\Models;

use App\Enums\PharmacyRole;
use Database\Factories\PharmacyInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $code
 * @property int $pharmacy_id
 * @property string $email
 * @property PharmacyRole $role
 * @property int $invited_by
 * @property Carbon|null $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Pharmacy $pharmacy
 * @property-read User $inviter
 */
#[Fillable(['pharmacy_id', 'email', 'role', 'invited_by', 'expires_at', 'accepted_at'])]
class PharmacyInvitation extends Model
{
    /** @use HasFactory<PharmacyInvitationFactory> */
    use HasFactory;

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (PharmacyInvitation $invitation) {
            if (empty($invitation->code)) {
                $invitation->code = Str::random(64);
            }
        });
    }

    /**
     * Determine whether member invitations are offered at all.
     *
     * Hors périmètre pour l'instant (config `app.member_invitations`) : éteint,
     * personne n'en envoie et aucune invitation déjà enregistrée n'est montrée.
     */
    public static function enabled(): bool
    {
        return (bool) config('app.member_invitations');
    }

    /**
     * Les invitations qu'une adresse doit encore accepter ou refuser.
     *
     * La comparaison est insensible à la casse : l'invitation est saisie à la
     * main par un titulaire, l'adresse du compte vient de Joomla, et rien ne
     * garantit qu'elles s'écrivent pareil. Fonctionnalité éteinte, il n'y en
     * a aucune : c'est le seul point par lequel passent la cloche, le centre
     * de notifications et le tableau de bord.
     *
     * @param  Builder<PharmacyInvitation>  $query
     */
    #[Scope]
    protected function pendingForEmail(Builder $query, string $email): void
    {
        if (! self::enabled()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->whereNull('accepted_at')
            ->where(fn (Builder $inner) => $inner
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()));
    }

    /**
     * Get the pharmacy that the invitation belongs to.
     *
     * @return BelongsTo<Pharmacy, $this>
     */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /**
     * Get the user who sent the invitation.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Determine if the invitation has been accepted.
     */
    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /**
     * Determine if the invitation is pending.
     */
    public function isPending(): bool
    {
        return $this->accepted_at === null && ! $this->isExpired();
    }

    /**
     * Determine if the invitation has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PharmacyRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
