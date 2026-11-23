<?php

namespace App\Models;

use App\Enums\PeriodHalf;
use Closure;
use Database\Factories\NilDeclarationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * « Pas de facture ce mois pour cet assureur ».
 *
 * Completes a month exactly as a declaration does, and carries no figure: no
 * statistic ever reads this table. A real declaration of the same insurer and
 * month replaces it (DeclarationController::store()).
 *
 * @property int $id
 * @property int $pharmacy_id
 * @property int $insurer_id
 * @property int $period_year
 * @property int $period_month
 * @property PeriodHalf $period_half
 * @property int|null $user_id
 * @property string $author_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Pharmacy $pharmacy
 * @property-read Insurer $insurer
 */
#[Fillable(['pharmacy_id', 'insurer_id', 'period_year', 'period_month', 'period_half', 'user_id', 'author_name'])]
class NilDeclaration extends Model
{
    /** @use HasFactory<NilDeclarationFactory> */
    use HasFactory;

    /**
     * The default attribute values: the whole month (PeriodHalf::Whole).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'period_half' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'period_half' => PeriodHalf::class,
        ];
    }

    /**
     * Every (officine, insurer, month) that has its answer: a declaration or a
     * « pas de facture ». The one source both completeness readers count on —
     * DeclarationCalendar for the officine, DeclarationCompleteness for the
     * network — so they never disagree on a month.
     *
     * UNION, not UNION ALL: a pair present in both tables (a race between two
     * tabs) still counts once. The constraint runs inside each branch, on
     * unprefixed columns, so neither table is read whole.
     *
     * A month billed by fortnight is answered only once both halves are: the
     * HAVING keeps a month with a whole-month answer (MIN = 0), or with two
     * distinct halves. One query still, grouped on the selected columns only,
     * which MySQL's ONLY_FULL_GROUP_BY accepts.
     *
     * @param  Closure(QueryBuilder): mixed  $constrain
     */
    public static function answeredMonths(Closure $constrain): QueryBuilder
    {
        $columns = ['pharmacy_id', 'insurer_id', 'period_year', 'period_month'];
        $answers = [...$columns, 'period_half'];

        return DB::query()
            ->fromSub(
                DB::table('declarations')
                    ->select($answers)
                    ->where($constrain)
                    ->union(DB::table('nil_declarations')->select($answers)->where($constrain)),
                'answers',
            )
            ->select($columns)
            ->groupBy($columns)
            ->havingRaw('MIN(period_half) = ? OR COUNT(DISTINCT period_half) = 2', [PeriodHalf::Whole->value]);
    }

    /**
     * @return BelongsTo<Pharmacy, $this>
     */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /**
     * @return BelongsTo<Insurer, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}
