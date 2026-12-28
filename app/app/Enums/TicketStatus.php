<?php

namespace App\Enums;

enum TicketStatus: string
{
    /** The shop wrote last: waiting for the super admin. */
    case Open = 'open';
    /** The super admin wrote last. */
    case Answered = 'answered';
    case Closed = 'closed';
}
