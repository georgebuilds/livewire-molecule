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

    /** @return array{ticket: string, instance: string, generation: int, expires: int, source: array{kind: string, value: string}} */
    public function toCache(): array
    {
        return [
            'ticket' => $this->ticket,
            'instance' => $this->instance,
            'generation' => $this->generation,
            'expires' => $this->expires,
            'source' => $this->source->toCache(),
        ];
    }

    public static function fromCache(mixed $record, string $ticket): ?self
    {
        if (! is_array($record) || ($record['ticket'] ?? null) !== $ticket
            || ! is_string($instance = $record['instance'] ?? null) || preg_match('/^[a-z0-9]+$/iD', $instance) !== 1
            || ! is_int($generation = $record['generation'] ?? null) || $generation < 1
            || ! is_int($expires = $record['expires'] ?? null) || $expires <= time()) {
            return null;
        }

        $source = MoleculeSource::fromCache($record['source'] ?? null);

        return $source === null ? null : new self($ticket, $instance, $generation, $expires, $source);
    }
}
