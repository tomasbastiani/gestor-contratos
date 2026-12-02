<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventNotification extends Model
{
    protected $fillable = ['contract_event_id', 'user_id', 'offset_days', 'channel', 'late', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime', 'late' => 'boolean', 'offset_days' => 'integer'];
}
