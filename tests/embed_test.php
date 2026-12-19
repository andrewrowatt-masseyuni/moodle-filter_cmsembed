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

use filter_cmsembed\local\embed;
use filter_cmsembed\local\embed_renderer;
use filter_cmsembed\local\picture;
use filter_cmsembed\local\token;
use filter_cmsembed\local\types;
use mod_cms\local\model\cms;
use mod_cms\local\renderer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/test_type.php');

/**
 * Tests for rendering embeds.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_cmsembed\local\embed
 * @covers     \filter_cmsembed\local\embed_renderer
 * @covers     \filter_cmsembed\local\value_formatter
 * @covers     \filter_cmsembed\local\picture
 * @covers     \filter_cmsembed\local\types
 */
final class embed_test extends \advanced_testcase {
    use \filter_cmsembed_test_type;

    /**
     * A new embed renders exactly as an activity of its type with the same values.
     */
    public function test_new_embed_matches_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1']);
        $type = $this->create_test_type();
        $moduleinfo = $this->create_test_activity($type, $course->id);
        $context = \context_module::instance($moduleinfo->coursemodule);

        $cms = new cms($moduleinfo->instance);
        $expected = (new renderer($cms))->get_html();

        $renderer = new embed_renderer($type, $course->id, $this->create_test_token($type), $context);
        $this->assertSame($expected, $renderer->get_html());
        $this->assertSame($cms->get('name'), $renderer->get_embed_name());

        // And the values are what they should be.
        $this->assertStringContainsString('<h2>Essay one &amp; "more"</h2>', $expected);
        $this->assertStringContainsString('<strong>world</strong>', $expected);
        $this->assertStringNotContainsString('<script', $expected);
        $this->assertStringContainsString('<p class="choice">Gamma</p>', $expected);
        $this->assertStringContainsString('<p class="count">42</p>', $expected);
        $this->assertStringContainsString('Row B: <p>Note <em>B</em></p> (Two)', $expected);
        $this->assertStringContainsString(' / C1</p>', $expected);
    }

    /**
     * Missing values are the defaults, as in a new activity.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $html = embed::render(token::new_embed('testdashboard'), \context_course::instance($course->id), $course->id)->html;
        $this->assertStringContainsString('<p class="choice">Beta</p>', $html);
        $this->assertStringContainsString('<h2></h2>', $html);
        $this->assertStringContainsString('<ul></ul>', $html);
        $this->assertSame('Untitled', embed::render(
            token::new_embed('testdashboard'),
            \context_course::instance($course->id),
            $course->id
        )->name);
        unset($type);
    }

    /**
     * A picture is shown from the link in its value, with the HTML that its custom field gives.
     */
    public function test_pictures(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->create_picture_type();
        $render = fn(array $fields, array $list) => embed::render(
            token::new_embed('testteam', $fields, $list),
            $context,
            $course->id
        )->html;

        $url = new \moodle_url('/pluginfile.php/1/mod_label/intro/My%20%22best%22%20photo%20%281%29.png');
        $value = picture::make_value($url);
        $html = $render(['logo' => $value], [['who' => 'Ann', 'photo' => $value], ['who' => 'Bob', 'photo' => '']]);
        $this->assertStringContainsString('<div class="logo">' . \html_writer::img($url->out(), 'Logo') . '</div>', $html);
        $this->assertStringContainsString('<p>Ann: ' . \html_writer::img($url->out(), 'Photo') . '</p>', $html);
        $this->assertStringContainsString('<p>Bob: No photo</p>', $html);

        // Neither of these is a picture: the draft area that embeds had before they could have pictures, and a script.
        foreach ([330139745, '<img src="javascript:alert(1)">', 'text', null] as $value) {
            $html = $render(['logo' => $value], [['who' => 'Ann', 'photo' => $value]]);
            $this->assertStringContainsString('<div class="logo">No logo</div><p>Ann: No photo</p>', $html);
        }
    }

    /**
     * Embeds that can't be shown say why.
     */
    public function test_statuses(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->create_test_type('withimages', 'fields,images');

        $this->assertSame(embed::STATUS_INVALID, embed::render(null, $context, $course->id)->status);
        $this->assertSame(embed::STATUS_UNKNOWNTYPE, embed::render(token::new_embed('nope'), $context, $course->id)->status);
        $this->assertSame(
            embed::STATUS_UNSUPPORTED,
            embed::render(token::new_embed('withimages'), $context, $course->id)->status
        );
        $this->assertSame(
            embed::STATUS_NOTFOUND,
            embed::render(token::reference(999999, 'withimages', 'x'), $context, $course->id)->status
        );
    }

    /**
     * Only types whose datasources need no activity can be new embeds, and hidden types only for those who see all.
     */
    public function test_embeddable_types(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->create_test_type('plain', 'fields,userlist,course');
        $this->create_test_type('nodatasources', '');
        $this->create_test_type('withroles', 'fields,roles');
        $hidden = $this->create_test_type('hiddentype', 'fields');
        $hidden->set('isvisible', 0);
        $hidden->save();

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $idnumbers = array_map(fn($type) => $type->get('idnumber'), types::get_embeddable_types($context));
        sort($idnumbers);
        $this->assertSame(['nodatasources', 'plain'], $idnumbers);

        $this->setAdminUser();
        $idnumbers = array_map(fn($type) => $type->get('idnumber'), types::get_embeddable_types($context));
        sort($idnumbers);
        $this->assertSame(['hiddentype', 'nodatasources', 'plain'], $idnumbers);
    }
}
