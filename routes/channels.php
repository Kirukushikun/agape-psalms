<?php

use App\Broadcasting\LiveChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('live', LiveChannel::class);
