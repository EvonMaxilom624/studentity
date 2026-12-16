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

class ReviewerDraftStore
{
    protected const COLLECTION = 'development_profile_revisions';

    protected function form(): string
    {
        return ReviewerDraftForm::class;
    }

    protected function db(): Database
    {
        return app('db')->connection('development')->getDatabase();
    }

    public function load(string $account, ?int $revision = null): array
    {
        $filter = ['account_id' => $account];
        if ($revision !== null) {
            $filter['revision'] = $revision;
        }
        $row = $this->db()->selectCollection(static::COLLECTION)->findOne($filter, ['sort' => ['revision' => -1]]);
        if ($revision !== null) {
            abort_unless($row, 404);
        }

        return $this->present($row);
    }

    public function history(string $account): array
    {
        $rows = $this->db()->selectCollection(static::COLLECTION)->find(['account_id' => $account], ['sort' => ['revision' => -1], 'limit' => 20]);
        $result = [];
        foreach ($rows as $row) {
            $result[] = ['revision' => $row['revision'], 'savedAt' => $row['created_at']->toDateTime()->format(DATE_ATOM), 'formVersion' => $row['form_version']];
        }

        return ['revisions' => $result, 'limit' => 20];
    }

    public function save(string $account, int $epoch, array $input): array
    {
        $form = $this->form();
        $db = $this->db();
        $accounts = app('db')->connection('development')->getDatabase()->selectCollection('development_accounts');
        $session = $db->getManager()->startSession();
        $result = null;
        $content = ['formVersion' => $input['formVersion'], 'revision' => $input['revision'], 'profile' => $input['profile'], 'questionnaire' => $input['questionnaire']];
        $binding = hash_hmac('sha256', json_encode($content, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
        try {
            with_transaction($session, function ($tx) use ($db, $accounts, $form, $account, $epoch, $input, $binding, &$result) {
                $options = ['session' => $tx];
                // A write fence serializes save against logout/disable on the same account.
                $actor = $accounts->findOneAndUpdate([
                    '_id' => $account, 'enabled' => true, 'role' => ['$in' => ['developer', 'reviewer']],
                    '$expr' => ['$eq' => [['$ifNull' => ['$session_epoch', 0]], $epoch]],
                ], ['$inc' => ['profile_write_fence' => 1]], $options);
                abort_unless($actor, 401);
                $collection = $db->selectCollection(static::COLLECTION);
                $old = $collection->findOne(['account_id' => $account, 'request_id' => $input['requestId']], $options);
                if ($old) {
                    abort_unless(hash_equals($old['content_binding'], $binding), 409);
                    $result = $this->present($old);

                    return;
                }
                $latest = $collection->findOne(['account_id' => $account], $options + ['sort' => ['revision' => -1]]);
                abort_unless((int) ($latest['revision'] ?? 0) === $input['revision'], 409);
                $revision = $input['revision'] + 1;
                $payload = ['accountId' => $account, 'revision' => $revision, 'formVersion' => $form::VERSION,
                    'definitionHash' => $form::digest(), 'profile' => $input['profile'], 'questionnaire' => $input['questionnaire']];
                $row = ['_id' => (string) Str::uuid(), 'account_id' => $account, 'revision' => $revision, 'request_id' => $input['requestId'],
                    'form_version' => $form::VERSION, 'definition_hash' => $form::digest(), 'content_binding' => $binding,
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
        $form = $this->form();
        $data = $form::blank();
        if ($row) {
            $payload = json_decode(Crypt::decryptString($row['ciphertext']->getData()), true, 16, JSON_THROW_ON_ERROR);
            if (($payload['accountId'] ?? null) !== $row['account_id'] || ($payload['revision'] ?? null) !== $row['revision']
                || ($payload['formVersion'] ?? null) !== $form::VERSION || ($payload['definitionHash'] ?? null) !== $form::digest()
                || $row['form_version'] !== $form::VERSION || $row['definition_hash'] !== $form::digest()) {
                throw new \RuntimeException('Draft integrity mismatch.');
            }
            $data = ['profile' => $payload['profile'], 'questionnaire' => $payload['questionnaire']];
        }

        return ['revision' => (int) ($row['revision'] ?? 0), 'savedAt' => $row ? $row['created_at']->toDateTime()->format(DATE_ATOM) : null,
            'state' => 'draft', 'formVersion' => $form::VERSION, 'form' => $form::definition(), ...$data,
            'completion' => method_exists($form, 'completion') ? $form::completion($data) : null,
            'requirements' => $form::requirements($data)];
    }
}
