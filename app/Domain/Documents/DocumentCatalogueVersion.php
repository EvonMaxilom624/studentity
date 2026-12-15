<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Security\Authority\AuthorityContractFields as F;

/** Immutable snapshot of a catalogue version. */
final readonly class DocumentCatalogueVersion
{
    public function __construct(
        public string $versionId,
        public string $state,
        public string $label,
        public array $requirements,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?\DateTimeImmutable $approvedAt = null,
        public ?string $approvedBy = null,
        public ?\DateTimeImmutable $activatedAt = null
    ) {
        F::uuid($versionId);
        if (! in_array($state, ['draft', 'pending_approval', 'approved', 'active', 'inactive'], true)) {
            throw new \InvalidArgumentException('Invalid catalogue state.');
        }
        if (strlen($label) > 128 || $label === '') {
            throw new \InvalidArgumentException('Invalid catalogue label.');
        }
        foreach ($requirements as $r) {
            if (! $r instanceof DocumentRequirement) {
                throw new \InvalidArgumentException('Invalid requirement objects.');
            }
        }
        if ($approvedBy !== null) {
            F::uuid($approvedBy);
        }
    }

    public function canActivate(): bool
    {
        return $this->state === 'approved';
    }

    public function isImmutable(): bool
    {
        return in_array($this->state, ['approved', 'active', 'inactive'], true);
    }
}
