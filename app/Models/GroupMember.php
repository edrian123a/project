<?php

namespace App\Models;

use App\Enums\MemberStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('research_group_members')]
#[Fillable(['research_title_id', 'student_id', 'membership_request_id', 'approved_by', 'joined_at', 'status', 'removed_at', 'remarks'])]
class GroupMember extends Model
{
    protected function casts(): array
    {
        return [
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
