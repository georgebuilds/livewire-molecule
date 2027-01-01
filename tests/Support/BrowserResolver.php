<?php

namespace GeorgeBuilds\Molecule\Tests\Support;

use GeorgeBuilds\Molecule\MoleculeFormat;
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\MoleculeSource;
use GeorgeBuilds\Molecule\ResolutionContext;
use GeorgeBuilds\Molecule\ResolvedMolecule;

final class BrowserResolver extends MoleculeResolver
{
    protected function publicCacheScope(MoleculeSource $source, ResolutionContext $context): ?string
    {
        return 'fixture';
    }

    protected function canAccessReference(string $reference, ResolutionContext $context): bool
    {
        return in_array($reference, ['private-sdf', 'private-pdb'], true) && session()->get('viewer-access', true) === true;
    }

    protected function loadReference(string $reference, ResolutionContext $context): ResolvedMolecule
    {
        return match ($reference) {
            'private-pdb' => new ResolvedMolecule(BrowserStructures::pdb('4HHB'), MoleculeFormat::Pdb),
            default => new ResolvedMolecule(BrowserStructures::sdf(large: true), MoleculeFormat::Sdf),
        };
    }
}
