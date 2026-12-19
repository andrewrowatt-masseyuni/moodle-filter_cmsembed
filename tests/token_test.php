<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace filter_cmsembed;

use filter_cmsembed\local\token;

/**
 * Tests for the token of an embed.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_cmsembed\local\token
 */
final class token_test extends \basic_testcase {
    /**
     * A new embed survives being written to the text and read back, HTML and URLs included.
     */
    public function test_new_embed_round_trip(): void {
        $token = token::new_embed('dashboard', [
            'title' => 'A & B "quoted" <b>bold</b> &#123;',
            'body' => '<p><img src="https://example.com/draftfile.php/5/user/draft/12/a.png"></p>',
            'count' => 3,
            'empty' => '',
        ], [['label' => 'Row', 'kind' => 2]]);

        $html = $token->to_html('A & B');
        $this->assertStringStartsWith('<div class="cmsembed"><span class="nolink" data-cmsembed="{cmsembed:', $html);
        $this->assertStringEndsWith('}">A &amp; B</span></div>', $html);
        // The URL is kept as it is, so that draft file URLs are rewritten when the text is saved.
        $this->assertStringContainsString('https://example.com/draftfile.php/5/user/draft/12/a.png', $html);
        // No tags in the attribute, even if it is decoded: only the div and the span open and close.
        $this->assertSame(4, substr_count(html_entity_decode($html), '<'));
        $this->assertSame(4, substr_count(html_entity_decode($html), '>'));

        preg_match('~ data-cmsembed="([^"]*)"~', $html, $matches);
        $read = token::from_text($matches[1]);
        $this->assertNotNull($read);
        $this->assertFalse($read->is_reference());
        $this->assertSame($token->fields, $read->fields);
        $this->assertSame($token->list, $read->list);
        $this->assertSame($token->to_json(), $read->to_json());
    }

    /**
     * A reference survives being written and read.
     */
    public function test_reference_round_trip(): void {
        $token = token::reference(42, 'dashboard', 'Essay 1');
        $read = token::from_json($token->to_json());
        $this->assertTrue($read->is_reference());
        $this->assertSame(42, $read->cmid);
        $this->assertSame('dashboard', $read->type);
        $this->assertSame('Essay 1', $read->name);
        $this->assertSame('cm:42', $read->get_key());
    }

    /**
     * The text of an embed is never empty, as the editor would remove its span.
     */
    public function test_default_label(): void {
        $this->assertStringEndsWith('>Essay 1</span></div>', token::reference(42, 'dashboard', 'Essay 1')->to_html());
        $this->assertStringEndsWith('>dashboard</span></div>', token::reference(42, 'dashboard', '')->to_html());
        $this->assertStringEndsWith('>dashboard</span></div>', token::new_embed('dashboard')->to_html(' '));
    }

    /**
     * Text that isn't a token is not read.
     *
     * @dataProvider invalid_provider
     * @param string $text
     */
    public function test_invalid(string $text): void {
        $this->assertNull(token::from_text($text));
    }

    /**
     * Texts that aren't tokens.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'not json' => ['{cmsembed:nope}'],
            'no type' => ['{cmsembed:{"v":1,"fields":{}}}'],
            'wrong version' => ['{cmsembed:{"v":2,"type":"x"}}'],
            'bad cmid' => ['{cmsembed:{"v":1,"type":"x","cmid":"abc"}}'],
            'no prefix' => ['{"v":1,"type":"x"}'],
        ];
    }

    /**
     * Values that aren't scalars are dropped.
     */
    public function test_values_are_cleaned(): void {
        $read = token::from_json('{"v":1,"type":"x","fields":{"a":"1","b":{"c":1},"7":"seven"},"list":[{"d":[1]},"bad"]}');
        $this->assertSame(['a' => '1', '7' => 'seven'], $read->fields);
        $this->assertSame([[], []], $read->list);
    }
}
