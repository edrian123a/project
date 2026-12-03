<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Certificate;
use App\Models\ResearchTitle;

/**
 * Generates unique human-readable codes for research titles, attendance records and certificates.
 */
class ReferenceGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function researchCode(): string
    {
        do {
            $code = 'RCS-'.now()->format('y').'-'.$this->randomString(6);
        } while (ResearchTitle::where('code', $code)->exists());

        return $code;
    }

    public function attendanceReference(): string
    {
        do {
            $reference = 'ATT-'.now()->format('ymd').'-'.$this->randomString(5);
        } while (AttendanceRecord::where('reference_no', $reference)->exists());

        return $reference;
    }

    public function certificateReference(): string
    {
        $year = now()->format('Y');
        $sequence = Certificate::where('reference_no', 'like', "COC-{$year}-%")->count() + 1;

        do {
            $reference = sprintf('COC-%s-%05d', $year, $sequence++);
        } while (Certificate::where('reference_no', $reference)->exists());

        return $reference;
    }

    private function randomString(int $length): string
    {
        $result = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < $length; $i++) {
            $result .= self::ALPHABET[random_int(0, $max)];
        }

        return $result;
    }
}
