<?php

namespace Tests\Feature;

use App\Models\Therapist;
use App\Rules\HonestProfessionalTitle;
use App\Support\RichText;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Text from the formatting editor, where only the words can be used. */
class RichTextTest extends TestCase
{
    public function test_formatting_is_left_out(): void
    {
        $cases = [
            '' => '',
            "Plain words\non two lines" => "Plain words\non two lines",
            "**Bold** and *italic*\n\nNext" => "Bold and italic\nNext",
            "- One\n- Two" => "• One\n• Two",
            'Join [our room](https://meet.example.com/a?b=1&c=2)' => 'Join our room (https://meet.example.com/a?b=1&c=2)',
            '[https://meet.example.com](https://meet.example.com)' => 'https://meet.example.com',
            '[Mail us](mailto:help@example.com)' => 'Mail us (help@example.com)',
            'Fees & times: 5 < 6, snake_case \*' => 'Fees & times: 5 < 6, snake_case *',
            '[Click](javascript:alert(1))' => 'Click',
        ];

        foreach ($cases as $text => $expected) {
            $this->assertSame($expected, RichText::plain($text));
        }
    }

    public function test_a_protected_title_cannot_hide_behind_formatting(): void
    {
        $therapist = Therapist::factory()->create();
        $rule = new HonestProfessionalTitle($therapist);
        $this->assertTrue(Validator::make(['intro' => 'I am a **psycho***logist*'], ['intro' => $rule])->fails());
    }

    public function test_search_engines_and_cards_get_plain_words(): void
    {
        $this->seed(DemoSeeder::class);
        $therapist = Therapist::listed()->firstOrFail();
        $therapist->update(['short_intro' => 'I work with **anxiety**.', 'biography' => "- One\n- Two"]);
        $page = $this->get("/therapists/{$therapist->slug}")->assertOk()->viewData('page')['props'];
        $this->assertSame('I work with anxiety.', $page['seo']['description']);
        $this->assertSame('I work with **anxiety**.', $page['therapist']['intro']);
    }
}
