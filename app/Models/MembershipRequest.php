<?php

namespace App\Models;

use App\Enums\MembershipRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('research_membership_requests')]
#[Fillable(['research_title_id', 'student_id', 'status', 'message', 'remarks', 'reviewed_by', 'reviewed_at'])]
class MembershipRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => MembershipRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ResearchTitle, $this> */
    public function researchTitle(): BelongsTo
    {
        return $this->belongsTo(ResearchTitle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === MembershipRequestStatus::Pending;
    }
}
