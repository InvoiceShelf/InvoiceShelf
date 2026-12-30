<?php

namespace App\Http\Requests\Concerns;

/**
 * Laravel routes PUT and PATCH to the same action, so a rule that is only
 * tightened for one of them can be stepped around with the other.
 */
trait ChecksForUpdate
{
    protected function isUpdate(): bool
    {
        return $this->isMethod('PUT') || $this->isMethod('PATCH');
    }
}
