<?php

namespace App\Enums;

/** Pending → Accepted (PIN set) · Pending → Expired · Pending → Revoked. A PIN reset makes a new Pending invite. */
enum InviteStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
