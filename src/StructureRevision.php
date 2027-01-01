<?php

namespace GeorgeBuilds\Molecule;

final readonly class StructureRevision
{
    public function __construct(
        public int $generation,
        public string $session,
        public string $context,
        public ?string $ticket,
    ) {}
}
