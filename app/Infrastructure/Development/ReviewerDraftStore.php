<?php

namespace App\Infrastructure\Development;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\ReadPreference;
use MongoDB\Driver\WriteConcern;

use function MongoDB\with_transaction;

final class ReviewerDraftStore
{
    private function db(): Database
    {
        return app('db')->connection('development')->getDatabase();
    }

    public function load(string $account, ?int $revision = null): array
    {
        $filter = ['account_id' => $account];
        if ($revision !== null) {
            $filter['revision'] = $revision;
        }
        $row = $this->db()->selectCollection('development_profile_revisions')->findOne($filter, ['sort' => ['revision' => -1]]);
        if ($revision !== null) {
            abort_unless($row, 404);
        }

        return $this->present($row);
    }

    public function history(string $account): array
    {
        $rows = $this->db()->selectCollection('development_profile_revisions')->find(['account_id' => $account], ['sort' => ['revision' => -1], 'limit' => 20]);
        $result = [];
        foreach ($rows as $row) {
            $result[] = ['revision' => $row['revision'], 'savedAt' => $row['created_at']->toDateTime()->format(DATE_ATOM), 'formVersion' => $row['form_version']];
        }

        return ['revisions' => $result, 'limit' => 20];
    }

    public function save(string $account, int $epoch, array $input): array
    {
        $db = $this->db();
        $session = $db->getManager()->startSession();
        $result = null;
        $content = ['formVersion' => $input['formVersion'], 'revision' => $input['revision'], 'profile' => $input['profile'], 'questionnaire' => $input['questionnaire']];
        $binding = hash_hmac('sha256', json_encode($content, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
        try {
            with_transaction($session, function ($tx) use ($db, $account, $epoch, $input, $binding, &$result) {
                $options = ['session' => $tx];
                // A write fence serializes save against logout/disable on the same account.
                $actor = $db->selectCollection('development_accounts')->findOneAndUpdate([
                    '_id' => $account, 'enabled' => true, 'role' => ['$in' => ['developer', 'reviewer']],
                    '$expr' => ['$eq' => [['$ifNull' => ['$session_epoch', 0]], $epoch]],
                ], ['$inc' => ['profile_write_fence' => 1]], $options);
                abort_unless($actor, 401);
                $collection = $db->selectCollection('development_profile_revisions');
                $old = $collection->findOne(['account_id' => $account, 'request_id' => $input['requestId']], $options);
                if ($old) {
                    abort_unless(hash_equals($old['content_binding'], $binding), 409);
                    $result = $this->present($old);

                    return;
                }
                $latest = $collection->findOne(['account_id' => $account], $options + ['sort' => ['revision' => -1]]);
                abort_unless((int) ($latest['revision'] ?? 0) === $input['revision'], 409);
                $revision = $input['revision'] + 1;
                $payload = ['accountId' => $account, 'revision' => $revision, 'formVersion' => ReviewerDraftForm::VERSION,
                    'definitionHash' => ReviewerDraftForm::digest(), 'profile' => $input['profile'], 'questionnaire' => $input['questionnaire']];
                $row = ['_id' => (string) Str::uuid(), 'account_id' => $account, 'revision' => $revision, 'request_id' => $input['requestId'],
                    'form_version' => ReviewerDraftForm::VERSION, 'definition_hash' => ReviewerDraftForm::digest(), 'content_binding' => $binding,
                    'ciphertext' => new Binary(Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR))),
                    'created_at' => new UTCDateTime, 'actor_role' => $actor['role'], 'action' => 'profile.draft.saved'];
                $collection->insertOne($row, $options);
                $result = $this->present($row);
            }, ['readConcern' => new ReadConcern('snapshot'), 'writeConcern' => new WriteConcern('majority'), 'readPreference' => new ReadPreference('primary'), 'maxCommitTimeMS' => 5000]);

            return $result;
        } catch (BulkWriteException $e) {
            if ($e->getCode() === 11000) {
                abort(409);
            }
            throw $e;
        } finally {
            $session->endSession();
        }
    }

    private function present($row): array
    {
        $data = ReviewerDraftForm::blank();
        if ($row) {
            $payload = json_decode(Crypt::decryptString($row['ciphertext']->getData()), true, 16, JSON_THROW_ON_ERROR);
            if (($payload['accountId'] ?? null) !== $row['account_id'] || ($payload['revision'] ?? null) !== $row['revision']
                || ($payload['formVersion'] ?? null) !== ReviewerDraftForm::VERSION || ($payload['definitionHash'] ?? null) !== ReviewerDraftForm::digest()
                || $row['form_version'] !== ReviewerDraftForm::VERSION || $row['definition_hash'] !== ReviewerDraftForm::digest()) {
                throw new \RuntimeException('Draft integrity mismatch.');
            }
            $data = ['profile' => $payload['profile'], 'questionnaire' => $payload['questionnaire']];
        }

        return ['revision' => (int) ($row['revision'] ?? 0), 'savedAt' => $row ? $row['created_at']->toDateTime()->format(DATE_ATOM) : null,
            'state' => 'draft', 'formVersion' => ReviewerDraftForm::VERSION, 'form' => ReviewerDraftForm::definition(), ...$data,
            'requirements' => [
                ['id' => 'identity', 'label' => 'Institutional identity', 'state' => 'unavailable'],
                ['id' => 'profile', 'label' => 'Profile draft', 'state' => count(array_filter($data['profile'], static fn (string $value): bool => trim($value) !== '')) > 0 ? 'saved' : 'pending'],
                ['id' => 'questionnaire', 'label' => 'Questionnaire draft', 'state' => count(array_filter($data['questionnaire'], static fn (string $value): bool => trim($value) !== '')) > 0 ? 'saved' : 'pending'],
                ['id' => 'submission', 'label' => 'Official submission', 'state' => 'unavailable'],
                ['id' => 'documents', 'label' => 'Document requirements', 'state' => 'unavailable'],
            ]];
    }
}
