<?php

namespace App\Models;

use App\Support\TextNormalizer;
use Database\Factories\FinanceCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'type',
    'is_system',
    'is_active',
    'created_by',
    'updated_by',
])]
class FinanceCategory extends Model
{
    /** @use HasFactory<FinanceCategoryFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(
            FinanceTransaction::class,
            'category_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected function code(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value) => TextNormalizer::singleLine($value),
        );
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value) => TextNormalizer::singleLine($value),
        );
    }

    /**
     * Default user-selectable operational and owner capital categories.
     *
     * @return list<array{code: string, name: string, type: string}>
     */
    public static function defaultOperationalCategories(): array
    {
        return [
            ['code' => 'CAPITAL_IN', 'name' => 'TAMBAH MODAL PEMILIK', 'type' => 'income'],
            ['code' => 'CAPITAL_OUT', 'name' => 'PENARIKAN MODAL / PRIVE', 'type' => 'expense'],
            ['code' => 'OTHER_INCOME', 'name' => 'PEMASUKAN LAINNYA', 'type' => 'income'],
            ['code' => 'OPEX_SALARY', 'name' => 'GAJI & KOMISI KARYAWAN', 'type' => 'expense'],
            ['code' => 'OPEX_UTILITY', 'name' => 'LISTRIK, AIR & INTERNET', 'type' => 'expense'],
            ['code' => 'OPEX_RENT', 'name' => 'SEWA TEMPAT', 'type' => 'expense'],
            ['code' => 'OPEX_SUPPLIES', 'name' => 'PERLENGKAPAN & KEMASAN TOKO', 'type' => 'expense'],
            ['code' => 'OPEX_OTHER', 'name' => 'BIAYA OPERASIONAL LAINNYA', 'type' => 'expense'],
        ];
    }

    /**
     * Seed default operational and owner capital categories idempotently without overwriting edits.
     */
    public static function seedDefaultOperationalCategories(): void
    {
        foreach (static::defaultOperationalCategories() as $category) {
            static::withTrashed()->firstOrCreate(
                ['code' => $category['code']],
                [
                    'name' => $category['name'],
                    'type' => $category['type'],
                    'is_system' => false,
                    'is_active' => true,
                    'created_by' => null,
                    'updated_by' => null,
                ]
            );
        }
    }
}
