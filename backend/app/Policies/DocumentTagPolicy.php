<?php

namespace App\Policies;

use App\Policies\Concerns\OwnerOnly;

class DocumentTagPolicy
{
    use OwnerOnly;
}
