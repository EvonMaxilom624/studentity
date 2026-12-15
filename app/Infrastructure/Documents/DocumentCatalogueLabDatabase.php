<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Infrastructure\Jobs\OutboxLabDatabase;
use MongoDB\Database;
use MongoDB\Driver\ReadPreference;

final class DocumentCatalogueLabDatabase
{
    public const NAME = 'studentity_test_m3_document_catalogue_v1';

    public static function guard(Database $db): void
    {
        if (! app()->environment('testing') || $db->getDatabaseName() !== self::NAME || ! in_array($db->getManager()->selectServer(new ReadPreference(ReadPreference::PRIMARY))->getHost(), ['localhost', '127.0.0.1'], true)) {
            throw new \InvalidArgumentException('Exact local document catalogue lab required.');
        }
    }

    public static function install(Database $db): void
    {
        self::check($db, true);
    }

    public static function assertReady(Database $db): void
    {
        self::check($db, false);
    }

    private static function check(Database $db, bool $install): void
    {
        self::guard($db);
        $wire = str_replace("\r\n", "\n", file_get_contents(base_path('database/mongodb/proposals/m3_document_catalogue_v1.json')));
        if (hash('sha256', $wire) !== '928fa71490872f109b84fc61b667d99d01c3cd4a3b5274ecbd2664485bd9ee47') {
            throw new \RuntimeException('Document catalogue schema mismatch.');
        }
        $d = json_decode($wire, true, 64, JSON_THROW_ON_ERROR);
        $found = false;
        foreach ($db->listCollections() as $info) {
            if ($info->getName() !== 'catalogue_versions' || $info->getType() !== 'collection') {
                throw new \RuntimeException('Unexpected catalogue collection.');
            }
            $idx = [];
            foreach ($db->catalogue_versions->listIndexes() as $i) {
                $idx[] = $i->__debugInfo();
            }
            OutboxLabDatabase::assertMetadata($info->getOptions(), $idx, ['options' => $d['collections'][0]['options'], 'indexes' => $d['collections'][0]['indexes']]);
            $found = true;
        }
        if (! $found) {
            if (! $install) {
                throw new \RuntimeException('Document catalogue lab not installed.');
            }
            $db->createCollection('catalogue_versions', $d['collections'][0]['options']);
            foreach ($d['collections'][0]['indexes'] as $i) {
                $db->catalogue_versions->createIndex($i['keys'], ['name' => $i['name'], 'unique' => $i['unique'] ?? false]);
            }
        }
    }
}
