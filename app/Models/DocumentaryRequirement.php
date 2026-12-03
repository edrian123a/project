<?php

namespace App\Models;

use App\Enums\RequirementScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'scope', 'is_mandatory', 'is_active', 'sort_order'])]
class DocumentaryRequirement extends Model
{
    protected function casts(): array
    {
        return [
            'scope' => RequirementScope::class,
            'is_mandatory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<RequirementAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(RequirementAssignment::class);
    }
}
