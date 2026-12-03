<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'can_issue_certificates', 'is_active'])]
class Department extends Model
{
    protected function casts(): array
    {
        return [
            'can_issue_certificates' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AcademicProgram, $this> */
    public function academicPrograms(): HasMany
    {
        return $this->hasMany(AcademicProgram::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<ResearchTitle, $this> */
    public function researchTitles(): HasMany
    {
        return $this->hasMany(ResearchTitle::class);
    }
}
