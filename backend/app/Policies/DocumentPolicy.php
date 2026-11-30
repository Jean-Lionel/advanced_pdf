<?php

namespace App\Policies;

use App\Policies\Concerns\OwnerOnly;

class DocumentPolicy
{
    use OwnerOnly;
}
