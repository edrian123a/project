<?php

namespace App\Services;

use App\Enums\ResearchStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AttendanceRecord;
use App\Models\Certificate;
use App\Models\ResearchTitle;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\StudentProgress;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Department-authorised issuance of Certificates of Completion.
 */
class CertificateService
{
    public function __construct(
        private ActivityLogger $logger,
        private Notifier $notifier,
        private ReferenceGenerator $references,
        private ProgressService $progress,
    ) {}

    /**
     * Students eligible for (and not yet issued) a certificate in research groups the user may issue for.
     *
     * @return Collection<int, StudentProgress>
     */
    public function awaitingIssuance(?User $issuer = null): Collection
    {
        $research = ResearchTitle::query()
            ->notArchived()
            ->when($issuer, fn ($q) => $q->where('certificate_department_id', $issuer->department_id))
            ->get();

        return $this->progress->forMany($research)
            ->filter(fn (StudentProgress $p): bool => $p->isEligibleForCertificate() && ! $p->hasCertificate())
            ->values();
    }

    public function issue(ResearchTitle $research, User $student, User $issuer, ?UploadedFile $file = null, ?string $remarks = null): Certificate
    {
        if (! $issuer->canIssueCertificatesFor($research)) {
            throw new BusinessRuleException('You are not authorized to issue certificates for this research title. Only personnel of the assigned certificate-issuing department may do so.');
        }

        $certificate = DB::transaction(function () use ($research, $student, $issuer, $file, $remarks): Certificate {
            $research = ResearchTitle::whereKey($research->id)->lockForUpdate()->firstOrFail();

            if ($research->certificates()->where('student_id', $student->id)->exists()) {
                throw new BusinessRuleException('A Certificate of Completion has already been issued to this student for this research title.');
            }

            $this->progress->forget($research);
            $progress = $this->progress->forMember($research, $student);

            if ($progress === null) {
                throw new BusinessRuleException('The student is not an approved member of this research group.');
            }

            if (! $progress->isEligibleForCertificate()) {
                throw new BusinessRuleException('The student has not yet satisfied all certificate eligibility requirements.');
            }

            $lastApprovedDate = AttendanceRecord::where('research_title_id', $research->id)
                ->where('student_id', $student->id)
                ->where('status', 'approved')
                ->max('attendance_date');

            $reference = $this->references->certificateReference();

            $certificate = Certificate::create([
                'reference_no' => $reference,
                'research_title_id' => $research->id,
                'student_id' => $student->id,
                'department_id' => $research->certificate_department_id,
                'issued_by' => $issuer->id,
                'total_hours' => $progress->approvedHours,
                'completion_date' => $lastApprovedDate ?? now()->toDateString(),
                'issued_at' => now(),
                'file_path' => $file?->store("certificates/{$research->code}", 'local'),
                'original_name' => $file?->getClientOriginalName(),
                'signatories' => config('rcs.signatories'),
                'remarks' => $remarks,
            ]);

            $this->logger->log('certificate.issued', "Issued Certificate of Completion {$reference} to {$student->full_name}.", $certificate, $research, [
                'issued_by' => $issuer->full_name,
                'department' => $issuer->department->name,
            ]);

            $this->progress->forget($research);

            if ($this->progress->groupSummary($research)['fully_completed']) {
                $research->update(['status' => ResearchStatus::Completed, 'completed_at' => now()]);
                $this->logger->log('research.completed', "Research group {$research->code} has fully completed community service.", $research, $research);
            }

            return $certificate;
        });

        $this->notifier->send($student, new SystemNotification(
            title: 'Certificate of Completion issued',
            message: "Your Certificate of Completion ({$certificate->reference_no}) is now available for download.",
            url: route('student.certificate.show'),
            category: 'certificate',
            icon: 'bi-award',
            color: 'success',
        ));

        $this->notifier->send($research->faculty, new SystemNotification(
            title: 'Certificate issued',
            message: "{$student->full_name} received a Certificate of Completion for \"{$research->title}\".",
            url: route('research.show', ['research' => $research, 'tab' => 'certificates']),
            category: 'certificate',
            icon: 'bi-award',
            color: 'success',
        ));

        return $certificate;
    }

    /**
     * Notify the student and certificate issuers once a student becomes eligible.
     */
    public function notifyIfEligible(ResearchTitle $research, User $student): void
    {
        $this->progress->forget($research);
        $progress = $this->progress->forMember($research, $student);

        if ($progress === null || $progress->hasCertificate() || ! $progress->isEligibleForCertificate()) {
            return;
        }

        $this->notifier->send($student, new SystemNotification(
            title: 'Eligible for Certificate of Completion',
            message: 'You have completed all required hours and documents. Your certificate is awaiting issuance by '.$research->certificateDepartment->name.'.',
            url: route('student.certificate.show'),
            category: 'certificate',
            icon: 'bi-patch-check',
            color: 'primary',
        ));

        $this->notifier->send($this->notifier->certificateIssuers($research->certificate_department_id), new SystemNotification(
            title: 'Student eligible for certificate',
            message: "{$student->full_name} ({$research->code}) is eligible for a Certificate of Completion.",
            url: route('admin.certificates.index'),
            category: 'certificate',
            icon: 'bi-patch-check',
            color: 'primary',
        ));
    }

    public function pdf(Certificate $certificate): \Barryvdh\DomPDF\PDF
    {
        $certificate->loadMissing(['student.studentProfile.academicProgram', 'researchTitle.activity', 'department', 'issuer']);

        return Pdf::loadView('certificates.pdf', [
            'certificate' => $certificate,
            'logo' => $this->logoDataUri(),
        ])->setPaper('a4', 'landscape');
    }

    public function download(Certificate $certificate, bool $inline = false): Response
    {
        $name = $certificate->reference_no.'.pdf';
        $pdf = $this->pdf($certificate);

        return $inline ? $pdf->stream($name) : $pdf->download($name);
    }

    private function logoDataUri(): ?string
    {
        $path = public_path('images/logo.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
