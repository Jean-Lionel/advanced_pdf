<?php

namespace App\Enums;

enum ToolStatus: string
{
    /** Implemented and every required engine is installed. */
    case Available = 'available';
    /** Not implemented yet (planned in a later roadmap phase). */
    case ComingSoon = 'coming_soon';
    /** Implemented, but a required engine is missing on this server. */
    case Unavailable = 'unavailable';
    /** Turned off by an administrator. */
    case Disabled = 'disabled';
}
