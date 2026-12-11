<?php

namespace App\Enums;

enum PrintJobStatus: string
{
    case Queued = 'queued';
    case Claimed = 'claimed';
    case Printed = 'printed';
    case Converted = 'converted';
    case Failed = 'failed';
}
