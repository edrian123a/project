<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reference_no', 'research_title_id', 'student_id', 'department_id', 'issued_by', 'total_hours',
    'completion_date', 'issued_at', 'file_path', 'original_name', 'signatories', 'remarks',
])]
class Certificate extends Model
{
    protected function casts(): array
    {
        return [
            'total_hours' => 'decimal:2',
            'completion_date' => 'date',
            'issued_at' => 'datetime',
            'signatories' => 'array',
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

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
