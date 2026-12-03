<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'research_requirement_assignment_id', 'research_title_id', 'student_id', 'version', 'file_path', 'original_name',
    'mime_type', 'file_size', 'notes', 'status', 'reviewed_by', 'reviewed_at', 'remarks', 'is_current',
])]
class IndividualSubmission extends Submission
{
    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function typeKey(): string
    {
        return 'individual';
    }
}
