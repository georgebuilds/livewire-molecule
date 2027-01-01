<?php

namespace GeorgeBuilds\Molecule;

use Illuminate\Contracts\Auth\Authenticatable;

final readonly class ResolutionContext
{
    public function __construct(
        public ?Authenticatable $actor = null,
        public string $guard = 'web',
        public string $scope = '',
    ) {}

    public function fingerprint(): string
    {
        return hash('sha256', serialize([$this->guard, $this->scope, $this->actor?->getAuthIdentifier()]));
    }
}
