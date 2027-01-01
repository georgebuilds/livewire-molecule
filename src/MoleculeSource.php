<?php

namespace GeorgeBuilds\Molecule;

final readonly class MoleculeSource
{
    private function __construct(public string $kind, public string $value) {}

    /** @return array{kind: string, value: string} */
    public function toCache(): array
    {
        return ['kind' => $this->kind, 'value' => $this->value];
    }

    public static function fromCache(mixed $record): ?self
    {
        if (! is_array($record) || ! is_string($value = $record['value'] ?? null) || $value === '') {
            return null;
        }

        return match ($record['kind'] ?? null) {
            'pdb' => self::pdb($value),
            'pubchem' => self::pubchemCid($value),
            'smiles' => self::smiles($value),
            'inchi' => self::inchi($value),
            'reference' => self::reference($value),
            default => null,
        };
    }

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
