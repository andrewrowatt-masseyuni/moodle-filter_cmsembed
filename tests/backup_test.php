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
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests that embeds still work in a restored copy of a course.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_cmsembed\text_filter
 * @covers     \filter_cmsembed\local\resolver
 */
final class backup_test extends \advanced_testcase {
    use \filter_cmsembed_test_type;

    /**
     * Backs up a course and restores it as a new course.
     *
     * @param \stdClass $course
     * @return int The id of the new course.
     */
    protected function backup_and_restore(\stdClass $course): int {
        global $CFG, $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $folder = 'filter_cmsembed_test';
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $folder);
        $newcourseid = \restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $rc = new \restore_controller(
            $folder,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * A label with a new embed and a reference shows both in the restored course, the reference to the restored activity.
     */
    public function test_restored_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $type = $this->create_test_type();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->create_test_activity($type, $course->id);
        $name = get_fast_modinfo($course)->get_cm($activity->coursemodule)->name;
        $intro = '<p>Intro</p>' . $this->create_test_token($type)->to_html()
            . token::reference($activity->coursemodule, 'testdashboard', $name)->to_html();
        $this->getDataGenerator()->create_module('label', ['course' => $course->id, 'intro' => $intro]);

        $newcourseid = $this->backup_and_restore($course);

        $newlabel = $DB->get_record('label', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame($intro, $newlabel->intro);
        $newcm = get_fast_modinfo($newcourseid)->get_instances_of('label');
        $newcm = reset($newcm);
        $newcms = get_fast_modinfo($newcourseid)->get_instances_of('cms');
        $newcms = reset($newcms);

        $context = \context_module::instance($newcm->id);
        $out = (new text_filter($context, []))->filter($newlabel->intro);
        $this->assertSame(2, substr_count($out, 'class="testdashboard"'));
        $this->assertStringNotContainsString('filter-cmsembed-notice', $out);

        $result = local\embed::render(
            token::reference($activity->coursemodule, 'testdashboard', $name),
            $context,
            $newcourseid
        );
        $this->assertEquals($newcms->id, $result->cm->id);
    }
}
