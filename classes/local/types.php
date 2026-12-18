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

use mod_cms\local\model\cms_types;

/**
 * Which CMS types can be embedded as new embeds.
 *
 * A new embed has no activity, so its type can only use datasources that need no instance: custom fields and the
 * list (whose values are in the text), and the site and course. Other types, such as those showing images or roles,
 * can still be embedded as references to an activity.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class types {
    /** Datasources whose values are kept in the text. */
    public const VALUE_DATASOURCES = ['fields', 'userlist'];

    /** Datasources that need no instance. */
    public const INSTANCE_FREE_DATASOURCES = ['site', 'course'];

    /**
     * Finds a type by its idnumber.
     *
     * @param string $idnumber
     * @return cms_types|null
     */
    public static function get_by_idnumber(string $idnumber): ?cms_types {
        if ($idnumber === '') {
            return null;
        }
        $type = cms_types::get_record(['idnumber' => $idnumber]);
        return $type ?: null;
    }

    /**
     * Whether a type can be a new embed.
     *
     * @param cms_types $type
     * @return bool
     */
    public static function is_embeddable(cms_types $type): bool {
        $supported = array_merge(self::VALUE_DATASOURCES, self::INSTANCE_FREE_DATASOURCES);
        // A type without optional datasources has [''].
        return array_diff(array_filter($type->get('datasources')), $supported) === [];
    }

    /**
     * The types the current user can add as new embeds, as the activity chooser offers them.
     *
     * @param \context $context The context of the editor.
     * @return cms_types[]
     */
    public static function get_embeddable_types(\context $context): array {
        $filter = [];
        if (!has_capability('mod/cms:seeall', $context)) {
            $filter['isvisible'] = 1;
        }
        $types = cms_types::get_records($filter, 'name');
        return array_values(array_filter($types, [self::class, 'is_embeddable']));
    }
}
