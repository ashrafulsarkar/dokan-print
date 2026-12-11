<?php

namespace App\Enums;

enum ItemType: string
{
    case Document = 'document';
    case PhotoSheet = 'photo_sheet';
    case NidCopy = 'nid_copy';
    case ManualService = 'manual_service';
}
