<?php

declare(strict_types=1);

namespace App\Features;

enum SwitchScope: string
{
    /** For all schools. Set by the platform. */
    case Global = 'global';

    /** For every school on one plan. Set by the platform. */
    case Plan = 'plan';

    /** For one school. Set by the platform. */
    case School = 'school';

    /** For one school. Set by the school owner (can only turn things OFF). */
    case SchoolPreference = 'school_pref';
}
