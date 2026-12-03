<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['submission_type', 'submission_id', 'action', 'from_status', 'to_status', 'performed_by', 'remarks'])]
class RequirementApprovalHistory extends Model
{
    public const UPDATED_AT = null;

    /** @return MorphTo<Model, $this> */
    public function submission(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
