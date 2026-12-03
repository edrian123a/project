<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'research_requirement_assignment_id', 'research_title_id', 'submitted_by', 'version', 'file_path', 'original_name',
    'mime_type', 'file_size', 'notes', 'status', 'reviewed_by', 'reviewed_at', 'remarks', 'is_current',
])]
class GroupSubmission extends Submission
{
    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function typeKey(): string
    {
        return 'group';
    }
}
