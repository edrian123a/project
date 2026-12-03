<?php

namespace App\Models;

use App\Enums\RequirementStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Shared behaviour for group and individual documentary submissions.
 */
abstract class Submission extends Model
{
    protected function casts(): array
    {
        return [
            'status' => RequirementStatus::class,
            'is_current' => 'boolean',
            'reviewed_at' => 'datetime',
            'version' => 'integer',
            'file_size' => 'integer',
        ];
    }

    /** @return BelongsTo<RequirementAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(RequirementAssignment::class, 'research_requirement_assignment_id');
    }

    /** @return BelongsTo<ResearchTitle, $this> */
    public function researchTitle(): BelongsTo
    {
        return $this->belongsTo(ResearchTitle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    abstract public function submitter(): BelongsTo;

    /** @return MorphMany<RequirementApprovalHistory, $this> */
    public function histories(): MorphMany
    {
        return $this->morphMany(RequirementApprovalHistory::class, 'submission')->latest('id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    /**
     * Route segment identifying the submission type ("group" or "individual").
     */
    abstract public function typeKey(): string;

    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true);
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png'], true);
    }

    public function humanFileSize(): string
    {
        $size = (int) $this->file_size;

        return $size >= 1048576 ? round($size / 1048576, 2).' MB' : round($size / 1024, 1).' KB';
    }
}
