<?php

namespace App\Enums;

/**
 * Pending -> Splitting (claimed by a PC) -> Ready.
 * Splitting -> Failed (with a reason) -> Pending (retry).  Splitting -> Pending (claim released or timed out).
 */
enum RequestStatus: string
{
    case Pending = 'pending';
    case Splitting = 'splitting';
    case Ready = 'ready';
    case Failed = 'failed';
}
