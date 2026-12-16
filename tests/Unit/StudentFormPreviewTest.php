<?php

namespace Tests\Unit;

use App\Infrastructure\Development\StudentFormPreview;
use PHPUnit\Framework\TestCase;

final class StudentFormPreviewTest extends TestCase
{
    private function candidate(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../docs/proposals/m2_student_configuration_candidate_v1.json'), true, 64, JSON_THROW_ON_ERROR);
    }

    public function test_all_four_school_scenarios_and_proposed_limits(): void
    {
        foreach (['neither' => 11, 'senior_high' => 14, 'tertiary_vocational' => 14, 'both' => 17] as $scenario => $required) {
            $preview = StudentFormPreview::describe($this->candidate(), $scenario);
            self::assertSame($required, $preview['proposedRequiredCount']);
            $fields = array_column($preview['questions'], null, 'key');
            self::assertSame($scenario === 'both', $fields['last_school_pathway']['applicable']);
            self::assertSame($scenario !== 'neither', $fields['last_school_address']['applicable']);
            self::assertSame(in_array($scenario, ['senior_high', 'both']), $fields['senior_high_school']['applicable']);
            self::assertSame(in_array($scenario, ['tertiary_vocational', 'both']), $fields['tertiary_vocational_school']['applicable']);
            self::assertFalse($fields['talents']['proposedRequired']);
            self::assertFalse($fields['sports']['proposedRequired']);
            self::assertSame(2000, $fields['bsit_motivation']['maxLength']);
            self::assertSame(500, $fields['last_school_address']['maxLength']);
            self::assertFalse($preview['studentCollectionAllowed']);
        }
    }

    public function test_activation_and_unsupported_rule_changes_fail_closed(): void
    {
        $mutations = [
            fn (&$c) => $c['runtime_activation'] = true,
            fn (&$c) => $c['form_candidate']['questions'][0]['conditional_rules'] = ['field' => 'unrecognized_field', 'equals' => true],
            fn (&$c) => $c['fields'][4]['validation']['unknown_rule'] = true,
            fn (&$c) => $c['fields'][0]['permissions'] = ['allow'],
            fn (&$c) => $c['approval_gates'][0]['accepted'] = true,
        ];
        $candidate = $this->candidate();
        $index = array_search('senior_high_school', array_column($candidate['fields'], 'field_key'));
        $mutations[] = fn (&$c) => $c['fields'][$index]['applicability'] = ['unknown' => true];
        $mutations[] = fn (&$c) => $c['fields'][$index]['applicability']['field'] = 'unrecognized_field';
        $mutations[] = fn (&$c) => $c['fields'][$index]['validation']['proposed_max_length'] = -1;
        foreach ($mutations as $mutate) {
            $copy = $candidate;
            $mutate($copy);
            try {
                StudentFormPreview::describe($copy, 'both');
                self::fail('Invalid configuration was accepted.');
            } catch (\LogicException) {
                self::assertTrue(true);
            }
        }
    }
}
