<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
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
}
