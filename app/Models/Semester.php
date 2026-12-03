<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sort_order', 'is_current'])]
class Semester extends Model
{
    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    /** @return HasMany<ResearchTitle, $this> */
    public function researchTitles(): HasMany
    {
        return $this->hasMany(ResearchTitle::class);
    }
}
