<?php

namespace App\Models;

use App\Concerns\GeneratesUniquePharmacySlugs;
use App\Enums\PharmacyRole;
use App\Services\Network\CityPartition;
use Database\Factories\PharmacyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $city
 * @property string|null $owner_name
 * @property string|null $whatsapp_phone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, PharmacyInvitation> $invitations
 * @property-read Collection<int, Membership> $memberships
 * @property-read Collection<int, User> $members
 */
#[Fillable(['name', 'slug', 'city', 'owner_name', 'whatsapp_phone'])]
class Pharmacy extends Model
{
    /** @use HasFactory<PharmacyFactory> */
    use GeneratesUniquePharmacySlugs, HasFactory, SoftDeletes;

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Pharmacy $pharmacy) {
            if (empty($pharmacy->slug)) {
                $pharmacy->slug = static::generateUniquePharmacySlug($pharmacy->name);
            }
        });

        static::updating(function (Pharmacy $pharmacy) {
            if ($pharmacy->isDirty('name')) {
                $pharmacy->slug = static::generateUniquePharmacySlug($pharmacy->name, $pharmacy->id);
            }
        });
    }

    /**
     * Get the pharmacy owner.
     */
    /**
     * The cities the admin screens can filter on, alphabetically.
     *
     * @return list<string>
     */
    public static function filterableCities(): array
    {
        // array_values(), not the collection's: PHPStan cannot prove
        // Collection::pluck()->all() yields a list.
        //
        // Une entrée par ville que le filtre distingue, et le même
        // représentant que les compartiments réseau : la clé canonique de
        // CityPartition (plus petite graphie selon la collation — sous MySQL
        // `_ai_ci`, « Bohicon » et « bohicón » ne font qu'une ville).
        $key = CityPartition::canonicalCitySql('pharmacies');

        return array_values(self::query()
            ->whereNotNull('city')
            ->selectRaw($key.' as canonical')
            ->distinct()
            ->orderBy('canonical')
            ->pluck('canonical')
            ->map(fn (mixed $city): string => (string) $city)
            ->all());
    }

    public function owner(): ?Model
    {
        return $this->members()
            ->wherePivot('role', PharmacyRole::Owner->value)
            ->first();
    }

    /**
     * Get all members of this pharmacy.
     *
     * @return BelongsToMany<User, $this, Membership, 'pivot'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'pharmacy_members', 'pharmacy_id', 'user_id')
            ->using(Membership::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }

    /**
     * Get all memberships for this pharmacy.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Get all invitations for this pharmacy.
     *
     * @return HasMany<PharmacyInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(PharmacyInvitation::class);
    }

    /**
     * Get the declarations recorded for this pharmacy.
     *
     * @return HasMany<Declaration, $this>
     */
    public function declarations(): HasMany
    {
        return $this->hasMany(Declaration::class);
    }

    /**
     * Get the months this pharmacy reported as having no invoice, per insurer.
     *
     * @return HasMany<NilDeclaration, $this>
     */
    public function nilDeclarations(): HasMany
    {
        return $this->hasMany(NilDeclaration::class);
    }

    /**
     * Get the insurers this pharmacy works with.
     *
     * The pivot carries the billing rhythm: `fortnightly` when the officine
     * invoices that insurer twice a month (App\Enums\PeriodHalf).
     *
     * @return BelongsToMany<Insurer, $this>
     */
    public function insurers(): BelongsToMany
    {
        return $this->belongsToMany(Insurer::class)->withPivot('fortnightly');
    }

    /**
     * Determine whether the pharmacy knows who and where it is.
     *
     * The onboarding flow gates on this: a pharmacy created from a Joomla
     * ticket alone has neither a city nor an owner yet.
     */
    public function hasCompleteProfile(): bool
    {
        return filled($this->city) && filled($this->owner_name);
    }

    /**
     * The pharmaceutical region of this officine, read off its city.
     *
     * Never stored: moving a commune between regions moves its officines with
     * it. Compared in SQL, so the database collation decides — « cotonou »
     * finds Cotonou's region under MySQL as the city filter does.
     */
    public function regionName(): ?string
    {
        if (blank($this->city)) {
            return null;
        }

        return Region::query()
            ->whereHas('cities', fn ($query) => $query->where('name', $this->city))
            ->value('name');
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
