<?php

namespace App\Infrastructure\Development;

use Illuminate\Validation\ValidationException;

final class LocalProfileForm
{
    public const VERSION = 'local-bsit-draft-v1';

    private const SNAPSHOT_HASH = '8c69ad7868a1147975d5c77ae83bbb52e42bfc26bb8d4c7b8f22933b6b67411e';

    public static function definition(): array
    {
        $bytes = file_get_contents(resource_path('forms/local-bsit-v1.json'));
        if (! hash_equals(self::SNAPSHOT_HASH, hash('sha256', str_replace("\r\n", "\n", $bytes)))) {
            throw new \LogicException('Local form snapshot changed; new version review required.');
        }
        $data = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        $sections = ['profile' => [], 'questionnaire' => []];
        foreach ($data['fields'] as $field) {
            $field['multiline'] = $field['type'] === 'multiline';
            $sections[$field['section']][] = $field;
        }

        return ['version' => self::VERSION, 'scope' => 'local-owner-testing-only',
            'officialSubmissionAllowed' => false, 'sections' => $sections];
    }

    public static function digest(): string
    {
        return hash('sha256', json_encode(self::definition(), JSON_THROW_ON_ERROR));
    }

    public static function blank(): array
    {
        $data = [];
        foreach (self::definition()['sections'] as $section => $fields) {
            foreach ($fields as $field) {
                $data[$section][$field['key']] = $field['type'] === 'boolean' ? null : '';
            }
        }

        return $data;
    }

    public static function rules(): array
    {
        $rules = [];
        foreach (self::definition()['sections'] as $section => $fields) {
            $rules[$section] = 'required|array:'.implode(',', array_column($fields, 'key'));
            foreach ($fields as $field) {
                $checks = ['present', 'nullable'];
                if ($field['type'] === 'boolean') {
                    $checks[] = function ($attribute, $value, $fail) {
                        if (! is_bool($value)) {
                            $fail('Choose Yes or No.');
                        }
                    };
                } else {
                    $checks[] = 'string';
                    $checks[] = isset($field['options']) ? 'in:'.implode(',', array_column($field['options'], 'value')) : 'max:'.$field['maxLength'];
                }
                $rules[$section.'.'.$field['key']] = $checks;
            }
        }

        return $rules;
    }

    public static function applicable(array $field, array $profile): bool
    {
        $senior = ($profile['senior_high_attended'] ?? null) === true;
        $tertiary = ($profile['tertiary_vocational_attended'] ?? null) === true;

        return match ($field['when']) {
            'always' => true, 'senior_high' => $senior, 'tertiary_vocational' => $tertiary,
            'both' => $senior && $tertiary, 'any' => $senior || $tertiary,
            default => throw new \LogicException('Unknown local applicability rule.'),
        };
    }

    public static function normalize(array $data): array
    {
        foreach (self::definition()['sections'] as $section => $fields) {
            foreach ($fields as $field) {
                $key = $field['key'];
                if ($field['type'] !== 'boolean') {
                    $data[$section][$key] = trim($data[$section][$key] ?? '');
                }
                if ($key !== 'last_school_pathway' && ! self::applicable($field, $data['profile']) && self::answered($data[$section][$key])) {
                    throw ValidationException::withMessages([$section.'.'.$key => 'This field does not apply to the selected school history.']);
                }
            }
        }
        $profile = &$data['profile'];
        $senior = $profile['senior_high_attended'] === true;
        $tertiary = $profile['tertiary_vocational_attended'] === true;
        $choice = $profile['last_school_pathway'];
        if (($choice === 'senior_high' && ! $senior) || ($choice === 'tertiary_vocational' && ! $tertiary)) {
            throw ValidationException::withMessages(['profile.last_school_pathway' => 'Choose only an attended pathway.']);
        }
        if ($senior xor $tertiary) {
            $profile['last_school_pathway'] = $senior ? 'senior_high' : 'tertiary_vocational';
        }

        return $data;
    }

    private static function answered(mixed $value): bool
    {
        return is_bool($value) || (is_string($value) && trim($value) !== '');
    }

    public static function completion(array $data): array
    {
        $required = $answered = 0;
        foreach (self::definition()['sections'] as $section => $fields) {
            foreach ($fields as $field) {
                if ($field['required'] && self::applicable($field, $data['profile'])) {
                    $required++;
                    $answered += (int) self::answered($data[$section][$field['key']]);
                }
            }
        }

        return ['required' => $required, 'answered' => $answered, 'scope' => 'local-draft-only'];
    }

    public static function requirements(array $data): array
    {
        $items = ReviewerDraftForm::requirements(ReviewerDraftForm::blank());
        foreach (['profile' => 1, 'questionnaire' => 2] as $section => $index) {
            $items[$index]['state'] = count(array_filter($data[$section], fn ($value) => self::answered($value))) > 0 ? 'saved' : 'pending';
        }
        $items[] = ['id' => 'portrait', 'label' => 'Private portrait integration', 'state' => 'unavailable'];

        return $items;
    }
}
