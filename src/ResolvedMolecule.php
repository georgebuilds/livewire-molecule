<?php

namespace GeorgeBuilds\Molecule;

final readonly class ResolvedMolecule
{
    public function __construct(public string $text, public MoleculeFormat $format) {}
}
