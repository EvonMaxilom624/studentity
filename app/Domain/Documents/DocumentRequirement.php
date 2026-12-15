<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Security\Authority\AuthorityContractFields as F;

/** Immutable versioned requirement definition within a catalogue version. */
final readonly class DocumentRequirement
{
    public function __construct(
        public string $key,
        public string $label,
        public array $applicability,
        public string $sensitivity,
        public array $acceptedEquivalents = []
    ) {
        if (! preg_match('/\A[a-z0-9.-]{1,64}\z/D', $key)) {
            throw new \InvalidArgumentException('Invalid requirement key.');
        }
        if (strlen($label) > 128 || $label === '') {
            throw new \InvalidArgumentException('Invalid requirement label.');
        }
        F::keys($applicability, ['programs', 'classifications', 'academic_years', 'terms']);
        if (! in_array($sensitivity, ['routine', 'restricted', 'highly_restricted'], true)) {
            throw new \InvalidArgumentException('Invalid sensitivity.');
        }
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'applicability' => $this->applicability,
            'sensitivity' => $this->sensitivity,
            'accepted_equivalents' => $this->acceptedEquivalents,
        ];
    }
}
