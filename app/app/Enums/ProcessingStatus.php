<?php

namespace App\Enums;

enum ProcessingStatus: string
{
    case Pending = 'pending';
    case AutoPending = 'auto_pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case AutoFailed = 'auto_failed';
    case Error = 'error';
}
