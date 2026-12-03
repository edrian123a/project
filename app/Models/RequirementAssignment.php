<?php

namespace App\Models;

use App\Enums\RequirementScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('research_requirement_assignments')]
#[Fillable(['research_title_id', 'documentary_requirement_id', 'is_mandatory', 'due_date'])]
class RequirementAssignment extends Model
{
    protected function casts(): array
    {
        return [
            'is_mandatory' => 'boolean',
            'due_date' => 'date',
        ];
    }

    /** @return BelongsTo<ResearchTitle, $this> */
    public function researchTitle(): BelongsTo
    {
        return $this->belongsTo(ResearchTitle::class);
    }

    /** @return BelongsTo<DocumentaryRequirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(DocumentaryRequirement::class, 'documentary_requirement_id');
    }

    /** @return HasMany<GroupSubmission, $this> */
    public function groupSubmissions(): HasMany
    {
        return $this->hasMany(GroupSubmission::class, 'research_requirement_assignment_id');
    }

    /** @return HasMany<IndividualSubmission, $this> */
    public function individualSubmissions(): HasMany
    {
        return $this->hasMany(IndividualSubmission::class, 'research_requirement_assignment_id');
    }

    public function isGroup(): bool
    {
        return $this->requirement->scope === RequirementScope::Group;
    }
}
