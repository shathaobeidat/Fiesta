<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/** Pivot row linking a service to an event type (many-to-many). */
class ServiceEventType extends Pivot
{
    protected $table = 'service_event_types';

    public $incrementing = true;
}
