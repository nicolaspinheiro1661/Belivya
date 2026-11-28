<?php

namespace App\Enums;

/**
 * What a data subject asks a clinic for (LGPD art. 18).
 */
enum DataRequestType: string
{
    case Access = 'access';
    case Correction = 'correction';
    case Deletion = 'deletion';

    public function label(): string
    {
        return match ($this) {
            self::Access => __('Access to my data'),
            self::Correction => __('Correct my data'),
            self::Deletion => __('Delete my data'),
        };
    }
}
