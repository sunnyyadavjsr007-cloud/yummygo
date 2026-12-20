<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** The customer's answer to a service question, with the question text saved so later catalog edits never change it. */
class BookingAnswer extends Model
{
    protected $table = 'service_booking_answers';

    protected $fillable = ['booking_id', 'question_id', 'question_snapshot', 'answer'];
}
