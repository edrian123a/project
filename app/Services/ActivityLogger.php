<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ResearchTitle;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes audit trail entries for user actions and record modifications.
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(string $event, string $description, ?Model $subject = null, ?ResearchTitle $research = null, array $properties = []): ActivityLog
    {
        $request = request();

        return ActivityLog::create([
            'user_id' => auth()->id(),
            'research_title_id' => $research?->id,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'event' => $event,
            'description' => mb_substr($description, 0, 500),
            'properties' => $properties ?: null,
            'ip_address' => $request?->ip(),
        ]);
    }
}
