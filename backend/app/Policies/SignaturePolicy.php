<?php

namespace App\Policies;

use App\Policies\Concerns\OwnerOnly;

class SignaturePolicy
{
    use OwnerOnly;
}
