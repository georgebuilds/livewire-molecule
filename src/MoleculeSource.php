<?php

namespace GeorgeBuilds\Molecule;

final readonly class MoleculeSource
{
    private function __construct(public string $kind, public string $value) {}

    public static function pdb(string $id): self
    {
        return new self('pdb', $id);
    }

    public static function sdf(string $text): self
    {
        return new self('sdf', $text);
    }

    public static function pubchemCid(string $cid): self
    {
        return new self('pubchem', $cid);
    }

    public static function smiles(string $smiles): self
    {
        return new self('smiles', $smiles);
    }

    public static function inchi(string $inchi): self
    {
        return new self('inchi', $inchi);
    }

    public static function reference(string $reference): self
    {
        return new self('reference', $reference);
    }
}
