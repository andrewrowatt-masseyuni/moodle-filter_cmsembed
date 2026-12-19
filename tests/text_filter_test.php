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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/test_type.php');

/**
 * Tests for the CMS embed filter.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_cmsembed\text_filter
 * @covers     \filter_cmsembed\local\resolver
 * @covers     \filter_cmsembed\local\embed
 */
final class text_filter_test extends \advanced_testcase {
    use \filter_cmsembed_test_type;

    /**
     * Filters text in a context, and removes <nolink> as the filter manager does after the last filter.
     *
     * @param string $text
     * @param \context $context
     * @return string
     */
    protected function filter(string $text, \context $context): string {
        return str_replace(['<nolink>', '</nolink>'], '', (new text_filter($context, []))->filter($text));
    }

    /**
     * Turns the filter on, and moves it above the filters that change text, as the README says to.
     *
     * Only texts that go through format_text() need it: filter() uses the filter whether it is on or not.
     */
    protected function turn_on_filter(): void {
        filter_set_global_state('cmsembed', TEXTFILTER_ON);
        // The function moves a filter one place at a time.
        $position = array_search('cmsembed', array_keys(filter_get_global_states()));
        for ($i = 0; $i < $position; $i++) {
            filter_set_global_state('cmsembed', TEXTFILTER_ON, -1);
        }
    }

    /**
     * The filter is not turned on when it is installed, as that interferes with core's tests.
     */
    public function test_not_on_when_installed(): void {
        $this->assertArrayNotHasKey('cmsembed', filter_get_globally_enabled());
    }

    /**
     * Embeds in their blocks, and without them, are replaced. Other text is left alone.
     */
    public function test_replaces_embeds(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $context = \context_course::instance($course->id);
        $token = $this->create_test_token($type);

        $out = $this->filter('<p>Before</p>' . $token->to_html() . '<p>After</p>', $context);
        $this->assertStringStartsWith('<p>Before</p><div class="cmsembed-content" data-cmsembed-type="testdashboard">', $out);
        $this->assertStringEndsWith('</div><p>After</p>', $out);
        $this->assertStringContainsString('<h2>Essay one &amp; "more"</h2>', $out);
        $this->assertStringNotContainsString('{cmsembed:', $out);

        // With attributes in another order, a > in one of them, and tags in the name.
        $span = '<span title="a > b" data-cmsembed="' . htmlspecialchars('{cmsembed:' . $token->to_json() . '}')
            . '" class="nolink">Essay <em>one</em></span>';
        $out = $this->filter('<div id="x" class="foo cmsembed">' . $span . '</div>', $context);
        $this->assertStringStartsWith('<div class="cmsembed-content"', $out);

        $out = $this->filter('<p>Inline ' . $span . ' here</p>', $context);
        $this->assertStringContainsString('<p>Inline <div class="cmsembed-content"', $out);
        $this->assertStringEndsWith('</div> here</p>', $out);

        $this->assertSame('<p>{cmsembed: is just text</p>', $this->filter('<p>{cmsembed: is just text</p>', $context));
    }

    /**
     * Where a text is cleaned, as a forum post is, an embed is only its name.
     */
    public function test_cleaned_text(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $token = $this->create_test_token($this->create_test_type());
        $context = \context_course::instance($course->id);
        $html = $token->to_html('Essay one');
        $this->turn_on_filter();

        $this->assertStringContainsString(
            'class="testdashboard"',
            format_text($html, FORMAT_HTML, ['context' => $context, 'noclean' => true])
        );
        $this->assertSame(
            '<div class="cmsembed"><span class="nolink">Essay one</span></div>',
            format_text($html, FORMAT_HTML, ['context' => $context])
        );
    }

    /**
     * A label with only an embed is named after it.
     */
    public function test_label_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $token = $this->create_test_token($this->create_test_type());
        $label = $this->getDataGenerator()->create_module('label', [
            'course' => $course->id,
            'intro' => $token->to_html('Essay one'),
        ]);
        $this->assertSame('Essay one', get_fast_modinfo($course)->get_cm($label->cmid)->name);
    }

    /**
     * Images in an embed's values are saved with the text, and are not taken for unused files.
     */
    public function test_draft_files(): void {
        global $CFG, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $draftitemid = file_get_unused_draft_itemid();
        $usercontext = \context_user::instance($USER->id);
        foreach (['my photo.png', 'unused.png'] as $filename) {
            get_file_storage()->create_file_from_string([
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ], $filename);
        }
        $url = "{$CFG->wwwroot}/draftfile.php/{$usercontext->id}/user/draft/{$draftitemid}/my%20photo.png";
        $html = token::new_embed('testdashboard', ['body' => '<p><img src="' . $url . '" alt=""></p>'])->to_html();

        file_remove_editor_orphaned_files(['text' => $html, 'itemid' => $draftitemid]);
        $files = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false);
        $this->assertSame(['my photo.png'], array_values(array_map(fn($file) => $file->get_filename(), $files)));

        $saved = file_rewrite_urls_to_pluginfile($html, $draftitemid);
        $this->assertStringNotContainsString('draftfile.php', $saved);
        preg_match('~ data-cmsembed="([^"]*)"~', $saved, $matches);
        $this->assertSame(
            '<p><img src="@@PLUGINFILE@@/my%20photo.png" alt=""></p>',
            token::from_text($matches[1])->fields['body']
        );
    }

    /**
     * Filters after this one don't change an embed, as they don't change mod_cms's content on the course page.
     *
     * Link filters would break a style sheet's URLs, and link words of the type's template.
     */
    public function test_later_filters_leave_embeds_alone(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('urltolink', TEXTFILTER_ON);
        filter_set_global_state('activitynames', TEXTFILTER_ON);
        $this->turn_on_filter();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Room']);
        $type = $this->create_test_type();
        $style = '<style>.plan { background: url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\'%3E%3C/svg%3E"); }'
            . ' .plan::after { content: "see https://example.com/room"; }</style>';
        $type->set('mustache', $style . '<p class="plan">Room plan</p><h2>{{{fields.title}}}</h2>');
        $type->update();
        $context = \context_course::instance($course->id);
        $token = $this->create_test_token($type);

        $text = '<p>Room 5, https://example.com/a</p>' . $token->to_html();
        $out = format_text($text, FORMAT_HTML, ['context' => $context, 'noclean' => true]);

        // The filters work outside the embed.
        $this->assertMatchesRegularExpression('~<p><a [^>]*>Room</a> 5, <a href="https://example.com/a"~', $out);
        // But not inside it.
        $this->assertStringContainsString('<span class="nolink">' . $style . '</span>', $out);
        $this->assertStringContainsString('<p class="plan">Room plan</p>', $out);
        $this->assertStringNotContainsString('nolink>', $out);
    }

    /**
     * Embeds that can't be shown give a notice to those who can fix them, and nothing to others.
     */
    public function test_notices(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $broken = token::new_embed('missingtype')->to_html();

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $out = $this->filter($broken, $context);
        $this->assertStringContainsString('filter-cmsembed-notice', $out);
        $this->assertStringContainsString('missingtype', $out);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertSame('', $this->filter($broken, $context));
    }

    /**
     * References show their activity to those who can see it.
     */
    public function test_references(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $visible = $this->create_test_activity($type, $course->id);
        $hidden = $this->create_test_activity($type, $course->id, ['visible' => 0]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id]);
        $context = \context_module::instance($label->cmid);
        $name = get_fast_modinfo($course)->get_cm($visible->coursemodule)->name;

        $text = token::reference($visible->coursemodule, 'testdashboard', $name)->to_html()
            . token::reference($hidden->coursemodule, 'testdashboard', $name)->to_html();

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $out = $this->filter($text, $context);
        $this->assertSame(1, substr_count($out, 'class="testdashboard"'), 'The hidden activity is not shown');

        $this->setAdminUser();
        $out = $this->filter($text, $context);
        $this->assertSame(2, substr_count($out, 'class="testdashboard"'));
    }

    /**
     * A reference whose course module id is not in the course (as in a copy of the course) finds the activity by type
     * and name.
     */
    public function test_reference_fallback_by_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $type = $this->create_test_type();
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $original = $this->create_test_activity($type, $course1->id);
        $copy = $this->create_test_activity($type, $course2->id);
        $name = get_fast_modinfo($course1)->get_cm($original->coursemodule)->name;

        $context = \context_course::instance($course2->id);
        $token = token::reference($original->coursemodule, 'testdashboard', $name);
        $result = local\embed::render($token, $context, $course2->id);
        $this->assertSame(local\embed::STATUS_OK, $result->status);
        $this->assertEquals($copy->coursemodule, $result->cm->id);

        // Not with another name or type.
        $token = token::reference($original->coursemodule, 'testdashboard', 'Other name');
        $this->assertSame(local\embed::STATUS_NOTFOUND, local\embed::render($token, $context, $course2->id)->status);
        $token = token::reference($original->coursemodule, 'othertype', $name);
        $this->assertSame(local\embed::STATUS_NOTFOUND, local\embed::render($token, $context, $course2->id)->status);
    }

    /**
     * Saves the title and body of an activity, as its form does.
     *
     * @param \stdClass $moduleinfo The activity, from create_test_activity().
     * @param \mod_cms\local\model\cms_types $type
     * @param string $title
     * @param string $body
     */
    protected function save_activity(
        \stdClass $moduleinfo,
        \mod_cms\local\model\cms_types $type,
        string $title,
        string $body
    ): void {
        \mod_cms\customfield\cmsfield_handler::create($type->get('id'))->instance_form_save((object) [
            'id' => $moduleinfo->instance,
            'customfield_title' => $title,
            'customfield_body_editor' => ['text' => $body, 'format' => FORMAT_HTML],
        ]);
        (new \mod_cms\local\datasource\fields(new \mod_cms\local\model\cms($moduleinfo->instance)))
            ->update_instance_cache_key();
        rebuild_course_cache($moduleinfo->course, true);
    }

    /**
     * The rich text in an embed's values is cleaned, so an embed inside it is only its name.
     */
    public function test_embed_in_values(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->turn_on_filter();
        $course = $this->getDataGenerator()->create_course();
        $this->create_test_type();
        $inner = token::new_embed('testdashboard', ['title' => 'Inner title']);
        $outer = token::new_embed('testdashboard', ['title' => 'Outer title', 'body' => $inner->to_html('Inner name')]);

        $out = $this->filter($outer->to_html(), \context_course::instance($course->id));
        $this->assertSame(1, substr_count($out, 'class="testdashboard"'));
        $this->assertStringContainsString('Outer title', $out);
        $this->assertStringContainsString('Inner name', $out);
        $this->assertStringNotContainsString('Inner title', $out);
    }

    /**
     * Embeds inside embeds stop at the deepest level allowed.
     *
     * They are only possible in activities whose rich text is trusted, and so isn't cleaned.
     */
    public function test_nesting_depth(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->turn_on_filter();
        set_config('enabletrusttext', 1);
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $activities = [];
        for ($level = 1; $level <= 5; $level++) {
            $activities[$level] = $this->create_test_activity($type, $course->id);
        }
        foreach ($activities as $level => $activity) {
            $next = $activities[$level + 1] ?? null;
            $body = $next ? token::reference($next->coursemodule, 'testdashboard', '')->to_html() : '';
            $this->save_activity($activity, $type, "Level $level", $body);
        }
        // So that each activity's values are formatted inside the embed, rather than taken from when it was saved.
        \cache_helper::purge_all();
        get_fast_modinfo($course);

        $token = token::reference($activities[1]->coursemodule, 'testdashboard', '');
        $out = $this->filter($token->to_html(), \context_course::instance($course->id));
        $this->assertSame(local\embed::MAX_DEPTH, substr_count($out, 'class="testdashboard"'));
        $this->assertStringContainsString('Level 3', $out);
        $this->assertStringNotContainsString('Level 4', $out);
        $this->assertStringContainsString('filter-cmsembed-notice', $out);
    }

    /**
     * An activity whose content refers to itself is shown without recursing.
     *
     * Its rich text is filtered when mod_cms caches its values, outside any embed: that may show its previous content
     * once. The embed itself is then not rendered again inside itself.
     */
    public function test_reference_to_itself(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->turn_on_filter();
        // Otherwise the embed in its rich text is cleaned.
        set_config('enabletrusttext', 1);
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $moduleinfo = $this->create_test_activity($type, $course->id);
        $name = get_fast_modinfo($course)->get_cm($moduleinfo->coursemodule)->name;
        $token = token::reference($moduleinfo->coursemodule, 'testdashboard', $name);

        $this->save_activity($moduleinfo, $type, 'Itself', $token->to_html());

        $out = $this->filter($token->to_html(), \context_course::instance($course->id));
        $this->assertGreaterThanOrEqual(1, substr_count($out, 'class="testdashboard"'));
        $this->assertLessThanOrEqual(2, substr_count($out, 'class="testdashboard"'));
        $this->assertStringContainsString('<h2>Itself</h2>', $out);
    }
}
