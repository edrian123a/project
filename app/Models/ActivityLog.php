<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['user_id', 'research_title_id', 'subject_type', 'subject_id', 'event', 'description', 'properties', 'ip_address'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ResearchTitle, $this> */
    public function researchTitle(): BelongsTo
    {
        return $this->belongsTo(ResearchTitle::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function icon(): string
    {
        return match (true) {
            str_starts_with($this->event, 'membership') => 'bi-people',
            str_starts_with($this->event, 'attendance') => 'bi-clock-history',
            str_starts_with($this->event, 'requirement') => 'bi-file-earmark-text',
            str_starts_with($this->event, 'certificate') => 'bi-award',
            str_starts_with($this->event, 'user') => 'bi-person-gear',
            str_starts_with($this->event, 'auth') => 'bi-box-arrow-in-right',
            default => 'bi-pencil-square',
        };
    }
}
