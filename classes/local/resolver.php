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

namespace filter_cmsembed\local;

/**
 * Finds the CMS activity that a reference embed refers to.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resolver {
    /**
     * Finds the activity of a reference in a course.
     *
     * The course module id is used when it is a CMS activity of the course. Otherwise (in a restored or imported copy
     * of the course, where the activity has a new id) it is the first CMS activity of the course, in course order,
     * with the same type and name.
     *
     * @param int $courseid
     * @param token $token A reference.
     * @return \cm_info|null
     */
    public static function find_cm(int $courseid, token $token): ?\cm_info {
        if (!$token->is_reference() || $courseid <= 0) {
            return null;
        }
        $modinfo = get_fast_modinfo($courseid);
        $cms = $modinfo->get_cms();
        $cm = $cms[$token->cmid] ?? null;
        if ($cm && $cm->modname === 'cms') {
            return $cm;
        }

        $name = \core_text::strtolower(trim($token->name));
        if ($name === '') {
            return null;
        }
        $typeidnumbers = self::get_type_idnumbers($courseid);
        foreach ($modinfo->get_instances_of('cms') as $cm) {
            if (
                ($typeidnumbers[$cm->instance] ?? null) === $token->type
                && \core_text::strtolower(trim($cm->name)) === $name
            ) {
                return $cm;
            }
        }
        return null;
    }

    /**
     * The type idnumber of each CMS activity in a course.
     *
     * @param int $courseid
     * @return string[] Type idnumbers by CMS instance id.
     */
    public static function get_type_idnumbers(int $courseid): array {
        global $DB;
        $sql = "SELECT c.id, t.idnumber
                  FROM {cms} c
                  JOIN {cms_types} t ON t.id = c.typeid
                 WHERE c.course = :courseid";
        return $DB->get_records_sql_menu($sql, ['courseid' => $courseid]);
    }
}
