<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'reference_no', 'research_title_id', 'student_id', 'attendance_date', 'time_in', 'time_out', 'break_minutes',
    'activity_performed', 'location', 'evidence_path', 'evidence_original_name', 'rendered_hours', 'status',
    'approved_by', 'approved_at', 'remarks', 'resubmission_count', 'submitted_at',
])]
class AttendanceRecord extends Model
{
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'attendance_date' => 'date',
            'rendered_hours' => 'decimal:2',
            'break_minutes' => 'integer',
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference_no';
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

    /** @return HasMany<AttendanceApprovalHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(AttendanceApprovalHistory::class)->latest('id');
    }

    /**
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
     */
    public function scopeStatus(Builder $query, AttendanceStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }

    public function timeInLabel(): string
    {
        return date('h:i A', strtotime($this->time_in));
    }

    public function timeOutLabel(): string
    {
        return $this->time_out ? date('h:i A', strtotime($this->time_out)) : '—';
    }

    public function isEditableByStudent(): bool
    {
        return in_array($this->status, [AttendanceStatus::Open, AttendanceStatus::Rejected], true);
    }
}
