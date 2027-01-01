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

    /** @return array{generation: int, session: string, context: string, ticket: string|null} */
    public function toCache(): array
    {
        return [
            'generation' => $this->generation,
            'session' => $this->session,
            'context' => $this->context,
            'ticket' => $this->ticket,
        ];
    }

    public static function fromCache(mixed $record): ?self
    {
        if (! is_array($record)
            || ! is_int($generation = $record['generation'] ?? null) || $generation < 1
            || ! is_string($session = $record['session'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $session) !== 1
            || ! is_string($context = $record['context'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $context) !== 1
            || ! array_key_exists('ticket', $record)) {
            return null;
        }

        $ticket = $record['ticket'];
        if ($ticket !== null && (! is_string($ticket) || preg_match('/^[a-f0-9]{64}$/D', $ticket) !== 1)) {
            return null;
        }

        return new self($generation, $session, $context, $ticket);
    }
}
