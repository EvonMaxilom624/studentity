<?php

namespace App\Infrastructure\Development;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ReviewerDraftController
{
    private function closed(Request $request, array $keys): void
    {
        if (array_diff(array_keys($request->all()), [...$keys, '_token'])) {
            throw ValidationException::withMessages(['request' => 'Unsupported field.']);
        }
    }

    public function load(Request $request, ReviewerDraftStore $store)
    {
        $this->closed($request, []);

        return $this->safe(fn () => $this->contextual($request, $store->load((string) $request->user('development')->getAuthIdentifier())));
    }

    public function history(Request $request, ReviewerDraftStore $store)
    {
        $this->closed($request, []);

        return $this->safe(fn () => $store->history((string) $request->user('development')->getAuthIdentifier()));
    }

    public function revision(Request $request, ReviewerDraftStore $store, string $revision)
    {
        $this->closed($request, []);
        abort_unless(ctype_digit($revision) && strlen($revision) < 11 && (int) $revision > 0, 404);

        return $this->safe(fn () => $store->load((string) $request->user('development')->getAuthIdentifier(), (int) $revision));
    }

    public function save(Request $request, ReviewerDraftStore $store)
    {
        $this->closed($request, ['revision', 'formVersion', 'requestId', 'workspaceContext', 'profile', 'questionnaire']);
        $data = $request->validate([
            'workspaceContext' => 'required|string|max:4096',
            'revision' => 'required|integer|min:0|max:2147483646', 'requestId' => 'required|uuid',
            'formVersion' => 'required|in:'.ReviewerDraftForm::VERSION,
            'profile' => 'required|array:name,city,about', 'profile.name' => 'present|nullable|string|max:80',
            'profile.city' => 'present|nullable|string|max:80', 'profile.about' => 'present|nullable|string|max:500',
            'questionnaire' => 'required|array:preference,goal,note', 'questionnaire.preference' => 'present|nullable|in:reading,practice,discussion',
            'questionnaire.goal' => 'present|nullable|string|max:500', 'questionnaire.note' => 'present|nullable|string|max:500',
        ]);
        try {
            $context = json_decode(Crypt::decryptString($data['workspaceContext']), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(409, 'Workspace context changed. Reload your workspace.');
        }
        abort_unless(($context['account'] ?? null) === (string) $request->user('development')->getAuthIdentifier()
            && ($context['epoch'] ?? null) === $request->session()->get('development.session_epoch')
            && ($context['formVersion'] ?? null) === ReviewerDraftForm::VERSION, 409, 'Workspace context changed. Reload your workspace.');
        $data['revision'] = (int) $data['revision'];
        foreach (['profile', 'questionnaire'] as $section) {
            foreach (ReviewerDraftForm::blank()[$section] as $field => $_) {
                $data[$section][$field] = trim($data[$section][$field] ?? '');
            }
        }

        return $this->safe(fn () => $this->contextual($request, $store->save((string) $request->user('development')->getAuthIdentifier(), (int) $request->session()->get('development.session_epoch'), $data)));
    }

    private function contextual(Request $request, array $workspace): array
    {
        $workspace['workspaceContext'] = Crypt::encryptString(json_encode([
            'account' => (string) $request->user('development')->getAuthIdentifier(),
            'epoch' => $request->session()->get('development.session_epoch'),
            'formVersion' => ReviewerDraftForm::VERSION,
        ], JSON_THROW_ON_ERROR));

        return $workspace;
    }

    private function safe(\Closure $work)
    {
        try {
            return response()->json($work());
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable) {
            return response()->json(['message' => 'Draft storage is unavailable. Keep your changes and retry with the same save request.'], 503);
        }
    }
}
