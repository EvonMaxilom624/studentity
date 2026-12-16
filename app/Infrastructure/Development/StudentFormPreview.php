<?php

namespace App\Infrastructure\Development;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Reviews inactive configuration only. Never accepts student answers or writes records. */
final class StudentFormPreview
{
    public const SCENARIOS = [
        'neither' => [false, false],
        'senior_high' => [true, false],
        'tertiary_vocational' => [false, true],
        'both' => [true, true],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        if (array_diff(array_keys($request->query()), ['scenario']) !== [] || ! in_array(trim($request->getContent()), ['', '[]', '{}'], true)) {
            throw ValidationException::withMessages(['scenario' => 'Only a named review scenario is supported.']);
        }
        $request->validate(['scenario' => 'sometimes|string|in:'.implode(',', array_keys(self::SCENARIOS))]);
        try {
            $candidate = json_decode(file_get_contents(base_path('docs/proposals/m2_student_configuration_candidate_v1.json')), true, 64, JSON_THROW_ON_ERROR);

            return response()->json(self::describe($candidate, $request->query('scenario', 'neither')));
        } catch (\Throwable) {
            return response()->json(['message' => 'Form configuration review is temporarily unavailable.'], 503);
        }
    }

    public static function describe(array $candidate, string $scenario): array
    {
        foreach (['runtime_activation', 'student_collection_allowed', 'official_submission_allowed', 'direct_database_import_allowed'] as $flag) {
            self::check(($candidate[$flag] ?? null) === false);
        }
        self::check(isset(self::SCENARIOS[$scenario]));
        $fields = [];
        foreach ($candidate['fields'] as $field) {
            self::check(! isset($fields[$field['field_key']]));
            self::check($field['collection_rule'] === 'not_collected' && $field['permissions'] === []);
            $fields[$field['field_key']] = $field;
        }
        [$senior, $tertiary] = self::SCENARIOS[$scenario];
        $context = ['senior_high_attended' => $senior, 'tertiary_vocational_attended' => $tertiary];
        $questions = [];
        $seen = [];
        foreach ($candidate['form_candidate']['questions'] as $index => $question) {
            $key = $question['field_key'];
            self::check(isset($fields[$key]) && ! isset($seen[$key]) && $question['question_order'] === $index + 1);
            $seen[$key] = true;
            $field = $fields[$key];
            $rule = $field['proposed_collection_rule'];
            self::check(in_array($rule, ['mandatory', 'conditional', 'optional'], true));
            $applicable = self::applies($field['applicability'], $context);
            self::check(($rule === 'conditional') === isset($field['applicability']['required_when_applicable']));
            if ($rule === 'conditional') {
                self::check($field['applicability']['required_when_applicable'] === true);
                self::check($question['conditional_rules'] === $field['applicability']);
            } else {
                self::check($question['proposed_is_required'] === ($rule === 'mandatory'));
                self::check($question['conditional_rules'] === []);
            }
            $validation = $field['validation'];
            self::check(in_array($validation['type'], ['text', 'multiline', 'boolean', 'enum'], true));
            $allowed = $validation['type'] === 'enum'
                ? ['type', 'options', 'only_attended_paths_allowed', 'derive_if_single_attended_path']
                : ['type', 'trim', 'unknown_fields', 'proposed_max_length'];
            self::check(array_diff(array_keys($validation), $allowed) === []);
            if ($validation['type'] !== 'enum') {
                self::check($validation['unknown_fields'] === 'reject');
                self::check($validation['trim'] === ($validation['type'] !== 'boolean'));
            }
            if (in_array($validation['type'], ['text', 'multiline'], true)) {
                self::check(is_int($validation['proposed_max_length'] ?? null) && $validation['proposed_max_length'] > 0);
            }
            if ($validation['type'] === 'enum') {
                self::check($key === 'last_school_pathway' && $validation['options'] === ['senior_high', 'tertiary_vocational']);
                self::check($validation['only_attended_paths_allowed'] === true && $validation['derive_if_single_attended_path'] === true);
            }
            $questions[] = ['key' => $key, 'label' => $field['label'], 'section' => $field['layer'],
                'applicable' => $applicable, 'proposedRule' => $rule,
                'proposedRequired' => $applicable && $rule !== 'optional',
                'type' => $validation['type'], 'maxLength' => $validation['proposed_max_length'] ?? null,
                'options' => $validation['options'] ?? []];
        }
        $gates = [];
        foreach ($candidate['approval_gates'] as $gate) {
            self::check($gate['accepted'] === false);
            $gates[] = ['id' => $gate['id'], 'decision' => $gate['decision']];
        }

        return ['version' => $candidate['candidate_version'], 'mode' => 'read_only_configuration_review',
            'studentCollectionAllowed' => false, 'officialSubmissionAllowed' => false,
            'scenario' => $scenario, 'questions' => $questions, 'pendingApprovals' => $gates,
            'lastSchool' => $senior && $tertiary ? 'Choice required between the two attended pathways.'
                : ($senior ? 'Derived: senior high school.' : ($tertiary ? 'Derived: tertiary/vocational school.' : 'Not applicable.')),
            'proposedRequiredCount' => count(array_filter($questions, fn ($q) => $q['proposedRequired'])),
        ];
    }

    private static function applies(array $rule, array $context): bool
    {
        $condition = array_diff_key($rule, ['required_when_applicable' => true]);
        if (array_keys($condition) === ['mode']) {
            self::check(in_array($condition['mode'], ['initial_bsit_profile', 'all_applicable_profiles'], true));

            return true;
        }
        if (array_keys($condition) === ['field', 'equals']) {
            self::check(array_key_exists($condition['field'], $context) && is_bool($condition['equals']));

            return $context[$condition['field']] === $condition['equals'];
        }
        foreach (['all', 'any'] as $operator) {
            if (array_keys($condition) === [$operator]) {
                self::check(is_array($condition[$operator]) && array_is_list($condition[$operator]) && count($condition[$operator]) > 0);
                $values = array_map(fn ($child) => self::applies($child, $context), $condition[$operator]);

                return $operator === 'all' ? ! in_array(false, $values, true) : in_array(true, $values, true);
            }
        }
        throw new \LogicException('Unsupported candidate applicability rule.');
    }

    private static function check(bool $valid): void
    {
        if (! $valid) {
            throw new \LogicException('Invalid inactive student configuration.');
        }
    }
}
