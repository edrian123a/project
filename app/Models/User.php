<?php

namespace App\Models;

use App\Enums\MemberStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['role_id', 'department_id', 'first_name', 'middle_name', 'last_name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, bool>|null */
    protected ?array $permissionCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withPivot(['granted_by', 'granted_at']);
    }

    /** @return HasOne<StudentProfile, $this> */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /** @return HasOne<FacultyProfile, $this> */
    public function facultyProfile(): HasOne
    {
        return $this->hasOne(FacultyProfile::class);
    }

    /** @return HasMany<ResearchTitle, $this> */
    public function assignedResearch(): HasMany
    {
        return $this->hasMany(ResearchTitle::class, 'faculty_id');
    }

    /** @return HasMany<GroupMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMember::class, 'student_id');
    }

    /** @return HasOne<GroupMember, $this> */
    public function activeMembership(): HasOne
    {
        return $this->hasOne(GroupMember::class, 'student_id')
            ->where('status', MemberStatus::Active->value)
            ->latestOfMany();
    }

    /** @return HasMany<MembershipRequest, $this> */
    public function membershipRequests(): HasMany
    {
        return $this->hasMany(MembershipRequest::class, 'student_id');
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'student_id');
    }

    /** @return HasMany<Certificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'student_id');
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim(
            $this->first_name.' '.($this->middle_name ? mb_substr($this->middle_name, 0, 1).'. ' : '').$this->last_name
        ));
    }

    protected function sortableName(): Attribute
    {
        return Attribute::get(fn (): string => $this->last_name.', '.$this->first_name);
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)));
    }

    public function roleEnum(): UserRole
    {
        return UserRole::from($this->role->slug);
    }

    public function isAdmin(): bool
    {
        return $this->role?->slug === UserRole::Admin->value;
    }

    public function isFaculty(): bool
    {
        return $this->role?->slug === UserRole::Faculty->value;
    }

    public function isStudent(): bool
    {
        return $this->role?->slug === UserRole::Student->value;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role?->slug, $roles, true);
    }

    /**
     * Determine whether the user holds a permission through their role or a direct grant.
     */
    public function hasPermission(string $slug): bool
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = $this->role->permissions->pluck('slug')
                ->merge($this->directPermissions->pluck('slug'))
                ->mapWithKeys(fn (string $permission): array => [$permission => true])
                ->all();
        }

        return isset($this->permissionCache[$slug]);
    }

    /**
     * Department personnel holding the certificate issuance permission for a certificate-issuing department.
     */
    public function isCertificateIssuer(): bool
    {
        return $this->isAdmin()
            && (bool) $this->department?->can_issue_certificates
            && $this->hasPermission(Permission::ISSUE_CERTIFICATES);
    }

    public function canIssueCertificatesFor(ResearchTitle $research): bool
    {
        return $this->isCertificateIssuer() && $this->department_id === $research->certificate_department_id;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithRole(Builder $query, UserRole $role): Builder
    {
        return $query->whereHas('role', fn (Builder $q) => $q->where('slug', $role->value));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            $like = '%'.$term.'%';
            $q->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhereHas('studentProfile', fn (Builder $s) => $s->where('student_number', 'like', $like))
                ->orWhereHas('facultyProfile', fn (Builder $f) => $f->where('employee_number', 'like', $like));
        });
    }

    public function identifier(): ?string
    {
        return $this->studentProfile?->student_number ?? $this->facultyProfile?->employee_number;
    }
}
