<?php

namespace App\Http\Controllers\Admin;

use App\Models\EventType;

class EventTypeController extends TaxonomyController
{
    protected string $model = EventType::class;

    protected string $table = 'event_types';

    protected string $label = 'Event type';
}
