<?php

namespace App\Enums;

enum UploadKind: string
{
    case Photo = 'photo';
    case Document = 'document';
}
