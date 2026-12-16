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

    public static function digest(): string
    {
        return hash('sha256', json_encode(self::definition(), JSON_THROW_ON_ERROR));
    }

    public static function blank(): array
    {
        return ['profile' => ['name' => '', 'city' => '', 'about' => ''], 'questionnaire' => ['preference' => '', 'goal' => '', 'note' => '']];
    }
}
