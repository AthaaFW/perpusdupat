<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    public const TYPE_GOLONGAN = 'golongan';

    public const TYPE_KATEGORI = 'kategori';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'type',
        'is_bulk_loanable',
    ];

    protected function casts(): array
    {
        return [
            'is_bulk_loanable' => 'boolean',
        ];
    }

    /**
     * Books in this category.
     */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function scopeGolongan(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_GOLONGAN);
    }

    public function scopeKategori(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_KATEGORI);
    }
}
