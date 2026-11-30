<?php

namespace App\Enums;

/** Lifecycle shared by documents and processing tasks. */
enum ProcessingStatus: string
{
    case Pending = 'pending';
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
