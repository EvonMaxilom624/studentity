<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Domain\Documents\DocumentCatalogueVersion;
use App\Domain\Documents\DocumentRequirement;
use App\Domain\Documents\FileSecurityUnavailable;
use App\Domain\Security\Authority\AuthorityContractFields as F;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\ReadPreference;
use MongoDB\Driver\WriteConcern;

/** Versioned document catalogue repository with strict publish guards. */
final class MongoDocumentCatalogueRepository
{
    public function __construct(private Database $db, private ?\Closure $gate = null)
    {
        DocumentCatalogueLabDatabase::assertReady($db);
        $this->db = $db->withOptions([
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
            'readPreference' => new ReadPreference(ReadPreference::PRIMARY),
            'readConcern' => new ReadConcern(ReadConcern::MAJORITY),
            'writeConcern' => new WriteConcern(WriteConcern::MAJORITY),
        ]);
    }

    private function allow(): void
    {
        if ($this->gate === null || ($this->gate)() !== true) {
            throw new \RuntimeException('Gate denied access.');
        }
        DocumentCatalogueLabDatabase::assertReady($this->db);
    }

    public function save(DocumentCatalogueVersion $version): void
    {
        try {
            $this->allow();
            $now = new UTCDateTime;
            $reqs = array_map(fn (DocumentRequirement $r) => $r->toArray(), $version->requirements);

            $this->db->catalogue_versions->updateOne(
                ['version_id' => $version->versionId],
                ['$setOnInsert' => [
                    '_id' => $version->versionId,
                    'purpose' => 'studentity.document-catalogue.version.v1',
                    'schema_version' => 1,
                    'version_id' => $version->versionId,
                    'state' => $version->state,
                    'label' => $version->label,
                    'requirements' => $reqs,
                    'approved_at' => $version->approvedAt ? new UTCDateTime($version->approvedAt) : null,
                    'approved_by' => $version->approvedBy,
                    'activated_at' => $version->activatedAt ? new UTCDateTime($version->activatedAt) : null,
                    'created_at' => $version->createdAt ? new UTCDateTime($version->createdAt) : $now,
                    'updated_at' => $version->updatedAt ? new UTCDateTime($version->updatedAt) : $now,
                ]],
                ['upsert' => true]
            );
            $this->allow();
        } catch (\Throwable $e) {
            throw new FileSecurityUnavailable('Failed to save catalogue version: '.$e->getMessage(), 0, $e);
        }
    }

    public function find(string $versionId): ?DocumentCatalogueVersion
    {
        try {
            $this->allow();
            F::uuid($versionId);
            $doc = $this->db->catalogue_versions->findOne(['version_id' => $versionId]);
            if ($doc === null) {
                return null;
            }
            $reqs = array_map(fn (array $r) => new DocumentRequirement(
                $r['key'],
                $r['label'],
                $r['applicability'],
                $r['sensitivity'],
                $r['accepted_equivalents'] ?? []
            ), $doc['requirements']);

            return new DocumentCatalogueVersion(
                versionId: $doc['version_id'],
                state: $doc['state'],
                label: $doc['label'],
                requirements: $reqs,
                createdAt: isset($doc['created_at']) ? $doc['created_at']->toDateTimeImmutable() : null,
                updatedAt: isset($doc['updated_at']) ? $doc['updated_at']->toDateTimeImmutable() : null,
                approvedAt: isset($doc['approved_at']) ? $doc['approved_at']->toDateTimeImmutable() : null,
                approvedBy: $doc['approved_by'] ?? null,
                activatedAt: isset($doc['activated_at']) ? $doc['activated_at']->toDateTimeImmutable() : null,
            );
        } catch (\Throwable $e) {
            throw new FileSecurityUnavailable('Failed to lookup catalogue version: '.$e->getMessage(), 0, $e);
        }
    }

    public function activate(string $versionId): void
    {
        try {
            $this->allow();
            F::uuid($versionId);

            $version = $this->find($versionId);
            if ($version === null) {
                throw new \InvalidArgumentException('Version not found.');
            }
            if (! $version->canActivate()) {
                throw new \InvalidArgumentException('Unapproved config cannot become active.');
            }

            // Inactive current active version(s)
            $this->db->catalogue_versions->updateMany(
                ['state' => 'active'],
                ['$set' => ['state' => 'inactive', 'updated_at' => new UTCDateTime]]
            );

            // Activate target version
            $result = $this->db->catalogue_versions->updateOne(
                ['version_id' => $versionId, 'state' => 'approved'],
                ['$set' => ['state' => 'active', 'activated_at' => new UTCDateTime, 'updated_at' => new UTCDateTime]]
            );

            if ($result->getModifiedCount() !== 1) {
                throw new \RuntimeException('Failed to activate approved version.');
            }
            $this->allow();
        } catch (\Throwable $e) {
            throw new FileSecurityUnavailable('Catalogue activation refused: '.$e->getMessage(), 0, $e);
        }
    }
}
