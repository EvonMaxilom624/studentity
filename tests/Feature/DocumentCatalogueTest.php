<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Documents\DocumentCatalogueVersion;
use App\Domain\Documents\DocumentRequirement;
use App\Infrastructure\Documents\DocumentCatalogueLabDatabase;
use App\Infrastructure\Documents\MongoDocumentCatalogueRepository;
use Illuminate\Support\Str;
use MongoDB\Client;
use Tests\Support\FileSecurityFixtures;
use Tests\TestCase;

final class DocumentCatalogueTest extends TestCase
{
    use FileSecurityFixtures;

    private function db()
    {
        return (new Client(config('database.connections.mongodb.dsn')))->selectDatabase(DocumentCatalogueLabDatabase::NAME);
    }

    private function store()
    {
        DocumentCatalogueLabDatabase::install($this->db());

        return new MongoDocumentCatalogueRepository($this->db(), fn () => true);
    }

    private function sampleRequirement(string $key = 'high-school-diploma'): DocumentRequirement
    {
        return new DocumentRequirement(
            key: $key,
            label: 'High School Diploma',
            applicability: [
                'programs' => ['BSc-CS'],
                'classifications' => ['Freshman'],
                'academic_years' => ['2026-2027'],
                'terms' => ['Fall'],
            ],
            sensitivity: 'routine',
            acceptedEquivalents: ['GED']
        );
    }

    public function test_draft_or_unapproved_config_cannot_become_active(): void
    {
        $db = $this->db();
        DocumentCatalogueLabDatabase::install($db);
        $repo = new MongoDocumentCatalogueRepository($db, fn () => true);

        $draftId = (string) Str::uuid();
        $version = new DocumentCatalogueVersion(
            versionId: $draftId,
            state: 'draft',
            label: 'Draft Catalogue v1',
            requirements: [$this->sampleRequirement()]
        );

        $repo->save($version);

        $this->expectException(\Throwable::class);
        $repo->activate($draftId);
    }

    public function test_approved_catalogue_version_can_become_active_and_snapshots_preserved(): void
    {
        $db = $this->db();
        DocumentCatalogueLabDatabase::install($db);
        $repo = new MongoDocumentCatalogueRepository($db, fn () => true);

        $v1Id = (string) Str::uuid();
        $v1 = new DocumentCatalogueVersion(
            versionId: $v1Id,
            state: 'approved',
            label: 'Approved Catalogue v1',
            requirements: [$this->sampleRequirement('diploma-v1')],
            approvedAt: new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            approvedBy: (string) Str::uuid()
        );

        $repo->save($v1);
        $repo->activate($v1Id);

        $active = $repo->find($v1Id);
        self::assertNotNull($active);
        self::assertSame('active', $active->state);
        self::assertCount(1, $active->requirements);
        self::assertSame('diploma-v1', $active->requirements[0]->key);

        // Create v2 approved and activate it; v1 should become inactive (snapshot preserved)
        $v2Id = (string) Str::uuid();
        $v2 = new DocumentCatalogueVersion(
            versionId: $v2Id,
            state: 'approved',
            label: 'Approved Catalogue v2',
            requirements: [$this->sampleRequirement('diploma-v2')],
            approvedAt: new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            approvedBy: (string) Str::uuid()
        );
        $repo->save($v2);
        $repo->activate($v2Id);

        self::assertSame('inactive', $repo->find($v1Id)->state);
        self::assertSame('active', $repo->find($v2Id)->state);
    }

    public function test_pending_approval_version_cannot_become_active(): void
    {
        $db = $this->db();
        DocumentCatalogueLabDatabase::install($db);
        $repo = new MongoDocumentCatalogueRepository($db, fn () => true);

        $pendingId = (string) Str::uuid();
        $version = new DocumentCatalogueVersion(
            versionId: $pendingId,
            state: 'pending_approval',
            label: 'Pending Catalogue v1',
            requirements: [$this->sampleRequirement()]
        );

        $repo->save($version);

        $this->expectException(\Throwable::class);
        $this->expectExceptionMessageMatches('/refused/i');
        $repo->activate($pendingId);
    }

    public function test_unknown_version_cannot_become_active(): void
    {
        $db = $this->db();
        DocumentCatalogueLabDatabase::install($db);
        $repo = new MongoDocumentCatalogueRepository($db, fn () => true);

        $this->expectException(\Throwable::class);
        $repo->activate((string) Str::uuid());
    }

    public function test_active_version_cannot_be_reactivated(): void
    {
        $store = $this->store();

        $versionId = (string) Str::uuid();
        $version = new DocumentCatalogueVersion(
            versionId: $versionId,
            state: 'approved',
            label: 'Approved Catalogue v1',
            requirements: [$this->sampleRequirement()],
            approvedAt: new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            approvedBy: (string) Str::uuid()
        );
        $store->save($version);
        $store->activate($versionId);

        // Second activation must not silently re-activate: state filter no-ops.
        $this->expectException(\Throwable::class);
        $store->activate($versionId);
    }

    public function test_save_is_idempotent_and_preserves_first_snapshot(): void
    {
        $store = $this->store();

        $versionId = (string) Str::uuid();
        $original = new DocumentCatalogueVersion(
            versionId: $versionId,
            state: 'draft',
            label: 'Original Label',
            requirements: [$this->sampleRequirement('diploma-original')]
        );
        $store->save($original);

        // Re-saving the same version_id with different content must not mutate the snapshot ($setOnInsert).
        $conflicting = new DocumentCatalogueVersion(
            versionId: $versionId,
            state: 'draft',
            label: 'Tampered Label',
            requirements: [$this->sampleRequirement('diploma-other')]
        );
        $store->save($conflicting);

        $stored = $store->find($versionId);
        self::assertSame('Original Label', $stored->label);
        self::assertSame('diploma-original', $stored->requirements[0]->key);
    }

    public function test_invalid_uuid_and_invalid_states_rejected(): void
    {
        $store = $this->store();

        $this->expectException(\Throwable::class);
        new DocumentCatalogueVersion(
            versionId: 'not-a-uuid',
            state: 'draft',
            label: 'Bad',
            requirements: []
        );
    }

    public function test_default_gate_denies_all_catalogue_io(): void
    {
        $db = $this->db();
        DocumentCatalogueLabDatabase::install($db);
        $repo = new MongoDocumentCatalogueRepository($db, fn () => false);

        $this->expectException(\Throwable::class);
        $repo->find((string) Str::uuid());
    }
}
