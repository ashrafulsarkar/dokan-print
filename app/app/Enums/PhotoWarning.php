<?php

namespace App\Enums;

enum PhotoWarning: string
{
    case NoFace = 'no_face';
    case MultiFace = 'multi_face';
    case LowRes = 'low_res';
    case Blurry = 'blurry';
    case Tilted = 'tilted';
    case CutOff = 'cut_off';
    case CardDetected = 'card_detected';
}
