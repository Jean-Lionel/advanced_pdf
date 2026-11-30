<?php

namespace App\Policies;

use App\Policies\Concerns\OwnerOnly;

class DocumentFolderPolicy
{
    use OwnerOnly;
}
