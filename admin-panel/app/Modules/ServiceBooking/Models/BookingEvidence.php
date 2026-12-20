<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** A photo taken on the job. The file is private: it is only ever served to people allowed to see the booking. */
class BookingEvidence extends Model
{
    public const TYPES = ['before', 'after', 'issue'];

    protected $table = 'service_booking_evidence';

    protected $fillable = ['booking_id', 'technician_id', 'uploaded_by', 'type', 'file_path', 'mime', 'size_bytes', 'caption'];

    protected $hidden = ['file_path'];
}
