<?php

namespace App\Models;

use App\Enums\MembershipRequestStatus;
use App\Enums\MemberStatus;
use App\Enums\ResearchStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'code', 'title', 'description', 'academic_year_id', 'semester_id', 'department_id', 'academic_program_id',
    'faculty_id', 'certificate_department_id', 'member_capacity', 'required_hours', 'evidence_required',
    'status', 'remarks', 'created_by', 'completed_at', 'archived_at',
])]
class ResearchTitle extends Model
{
    public const MAX_MEMBERS = 12;

    protected function casts(): array
    {
        return [
            'status' => ResearchStatus::class,
            'member_capacity' => 'integer',
            'required_hours' => 'decimal:2',
            'evidence_required' => 'boolean',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<AcademicProgram, $this> */
    public function academicProgram(): BelongsTo
    {
        return $this->belongsTo(AcademicProgram::class);
    }

    /** @return BelongsTo<User, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'faculty_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function certificateDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'certificate_department_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<CommunityServiceActivity, $this> */
    public function activity(): HasOne
    {
        return $this->hasOne(CommunityServiceActivity::class);
    }

    /** @return HasMany<FacultyAssignment, $this> */
    public function facultyAssignments(): HasMany
    {
        return $this->hasMany(FacultyAssignment::class);
    }

    /** @return HasMany<MembershipRequest, $this> */
    public function membershipRequests(): HasMany
    {
        return $this->hasMany(MembershipRequest::class);
    }

    /** @return HasMany<GroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    /** @return HasMany<GroupMember, $this> */
    public function activeMembers(): HasMany
    {
        return $this->hasMany(GroupMember::class)->where('status', MemberStatus::Active->value);
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** @return HasMany<RequirementAssignment, $this> */
    public function requirementAssignments(): HasMany
    {
        return $this->hasMany(RequirementAssignment::class);
    }

    /** @return HasMany<GroupSubmission, $this> */
    public function groupSubmissions(): HasMany
    {
        return $this->hasMany(GroupSubmission::class);
    }

    /** @return HasMany<IndividualSubmission, $this> */
    public function individualSubmissions(): HasMany
    {
        return $this->hasMany(IndividualSubmission::class);
    }

    /** @return HasMany<Certificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * @param  Builder<ResearchTitle>  $query
     * @return Builder<ResearchTitle>
     */
    public function scopeWithMembershipCounts(Builder $query): Builder
    {
        return $query->withCount([
            'activeMembers as approved_members_count',
            'membershipRequests as pending_requests_count' => fn (Builder $q) => $q->where('status', MembershipRequestStatus::Pending->value),
            'certificates as completed_members_count',
        ]);
    }

    /**
     * @param  Builder<ResearchTitle>  $query
     * @return Builder<ResearchTitle>
     */
    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where('status', '!=', ResearchStatus::Archived->value);
    }

    /**
     * @param  Builder<ResearchTitle>  $query
     * @return Builder<ResearchTitle>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('title', 'like', '%'.$term.'%')
            ->orWhere('code', 'like', '%'.$term.'%'));
    }

    public function approvedMembersCount(): int
    {
        return $this->approved_members_count ?? $this->activeMembers()->count();
    }

    public function availableSlots(): int
    {
        return max(0, $this->member_capacity - $this->approvedMembersCount());
    }

    public function isFull(): bool
    {
        return $this->availableSlots() === 0;
    }

    public function isArchived(): bool
    {
        return $this->status === ResearchStatus::Archived;
    }

    public function isAcceptingMembers(): bool
    {
        return $this->status === ResearchStatus::Active && ! $this->isFull();
    }

    public function hasActiveMember(User $student): bool
    {
        return $this->activeMembers()->where('student_id', $student->id)->exists();
    }
}
