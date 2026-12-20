<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingEvidence;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos taken on a job. Stored on a private disk; only people allowed to see the booking can fetch them. */
class EvidenceService
{
    public const DISK = 'local';

    /** Photos can be added while the technician is on site and working. */
    private const OPEN = [BookingStatus::Arrived, BookingStatus::InProgress];

    public function add(Booking $booking, ServiceTechnician $tech, User $actor, UploadedFile $file, string $type, ?string $caption = null): BookingEvidence
    {
        if (! in_array($type, BookingEvidence::TYPES, true)) {
            throw RuleViolation::of('Choose a valid photo type.');
        }

        return DB::transaction(function () use ($booking, $tech, $actor, $file, $type, $caption) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ((int) $b->technician_id !== (int) $tech->id) {
                throw RuleViolation::coded('NOT_YOUR_JOB', 'This job is not assigned to you.');
            }
            if (! in_array($b->status, self::OPEN, true)) {
                throw RuleViolation::coded('INVALID_STATE', 'Photos can be added once you have arrived and until you finish the job.');
            }
            $max = max(1, MarketplaceSettings::int('service_evidence_max_per_job'));
            if (BookingEvidence::where('booking_id', $b->id)->count() >= $max) {
                throw RuleViolation::of("A job can have at most {$max} photos.");
            }

            $path = Storage::disk(self::DISK)->putFileAs(
                'service-evidence/' . $b->id,
                $file,
                $type . '-' . Str::random(20) . '.' . strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'jpg'),
            );

            return BookingEvidence::create([
                'booking_id' => $b->id, 'technician_id' => $tech->id, 'uploaded_by' => $actor->id, 'type' => $type,
                'file_path' => $path, 'mime' => $file->getMimeType(), 'size_bytes' => (int) $file->getSize(),
                'caption' => $caption ? mb_substr($caption, 0, 255) : null,
            ]);
        });
    }

    public function stream(BookingEvidence $e): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($e->file_path), 404);

        return Storage::disk(self::DISK)->response($e->file_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function hasAfterPhoto(Booking $b): bool
    {
        return BookingEvidence::where('booking_id', $b->id)->where('type', 'after')->exists();
    }
}
