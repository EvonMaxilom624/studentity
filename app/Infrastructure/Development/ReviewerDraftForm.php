<?php

namespace App\Infrastructure\Development;

/** Owner-approved optional reviewer fields; never an institutional questionnaire. */
final class ReviewerDraftForm
{
    public const VERSION = 'reviewer-draft-v1';

    public static function definition(): array
    {
        return ['version' => self::VERSION, 'scope' => 'own-reviewer-draft', 'officialSubmissionAllowed' => false,
            'sections' => [
                'profile' => [
                    ['key' => 'name', 'label' => 'Name', 'maxLength' => 80],
                    ['key' => 'city', 'label' => 'City', 'maxLength' => 80],
                    ['key' => 'about', 'label' => 'About you', 'maxLength' => 500, 'multiline' => true],
                ],
                'questionnaire' => [
                    ['key' => 'preference', 'label' => 'Preferred way to learn', 'maxLength' => 20, 'options' => [
                        ['value' => 'reading', 'label' => 'Reading'], ['value' => 'practice', 'label' => 'Practice'], ['value' => 'discussion', 'label' => 'Discussion']]],
                    ['key' => 'goal', 'label' => 'Learning goal', 'maxLength' => 500, 'multiline' => true],
                    ['key' => 'note', 'label' => 'Additional note', 'maxLength' => 500, 'multiline' => true],
                ],
            ]];
    }

    public static function rules(): array
    {
        return ['profile' => 'required|array:name,city,about', 'profile.name' => 'present|nullable|string|max:80',
            'profile.city' => 'present|nullable|string|max:80', 'profile.about' => 'present|nullable|string|max:500',
            'questionnaire' => 'required|array:preference,goal,note', 'questionnaire.preference' => 'present|nullable|in:reading,practice,discussion',
            'questionnaire.goal' => 'present|nullable|string|max:500', 'questionnaire.note' => 'present|nullable|string|max:500'];
    }

    public static function normalize(array $data): array
    {
        foreach (self::blank() as $section => $fields) {
            foreach ($fields as $key => $_) {
                $data[$section][$key] = trim($data[$section][$key] ?? '');
            }
        }

        return $data;
    }

    public static function requirements(array $data): array
    {
        return [
            ['id' => 'identity', 'label' => 'Institutional identity', 'state' => 'unavailable'],
            ['id' => 'profile', 'label' => 'Profile draft', 'state' => count(array_filter($data['profile'], static fn (string $value): bool => trim($value) !== '')) > 0 ? 'saved' : 'pending'],
            ['id' => 'questionnaire', 'label' => 'Questionnaire draft', 'state' => count(array_filter($data['questionnaire'], static fn (string $value): bool => trim($value) !== '')) > 0 ? 'saved' : 'pending'],
            ['id' => 'submission', 'label' => 'Official submission', 'state' => 'unavailable'],
            ['id' => 'documents', 'label' => 'Document requirements', 'state' => 'unavailable'],
        ];
    }

    public static function digest(): string
    {
        return hash('sha256', json_encode(self::definition(), JSON_THROW_ON_ERROR));
    }

    public static function blank(): array
    {
        return ['profile' => ['name' => '', 'city' => '', 'about' => ''], 'questionnaire' => ['preference' => '', 'goal' => '', 'note' => '']];
    }
}
