<?php

namespace GeorgeBuilds\Molecule;

use RuntimeException;

final class MoleculeException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
