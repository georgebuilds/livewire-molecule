<?php

namespace GeorgeBuilds\Molecule;

final readonly class StructureGrant
{
    public function __construct(
        public string $ticket,
        public string $instance,
        public int $generation,
        public int $expires,
        public MoleculeSource $source,
    ) {}
}
