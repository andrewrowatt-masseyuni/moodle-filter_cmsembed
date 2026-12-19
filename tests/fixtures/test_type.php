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

/**
 * A CMS type for testing embeds, with every kind of custom field the embeds support.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use filter_cmsembed\local\token;
use mod_cms\local\model\cms_types;

/**
 * Makes a CMS type, activities of it, and the equivalent embeds.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait filter_cmsembed_test_type {
    /** @var string The template of the type: every value, the list, the site and the course. */
    protected static $template = '<div class="testdashboard"><h2>{{{fields.title}}}</h2>'
        . '<div class="body">{{{fields.body}}}</div><p class="choice">{{{fields.choice}}}</p>'
        . '<p class="due">{{{fields.due}}}</p><p class="count">{{fields.count}}</p>'
        . '<ul>{{#userlist.data}}<li>{{{label}}}: {{{note}}} ({{{kind}}})</li>{{/userlist.data}}</ul>'
        . '<p class="where">{{site.shortname}} / {{course.shortname}}</p></div>';

    /**
     * Creates the type.
     *
     * @param string $idnumber
     * @param string $datasources
     * @return cms_types
     */
    protected function create_test_type(
        string $idnumber = 'testdashboard',
        string $datasources = 'fields,userlist,course'
    ): cms_types {
        // Not $this->getDataGenerator(): the trait is used by a Behat context too.
        /** @var mod_cms_generator $generator */
        $generator = \testing_util::get_data_generator()->get_plugin_generator('mod_cms');
        $type = $generator->create_cms_type([
            'name' => 'Test dashboard',
            'idnumber' => $idnumber,
            'datasources' => $datasources,
            'title_mustache' => '{{{fields.title}}}{{^fields.title}}Untitled{{/fields.title}}',
            'mustache' => self::$template,
        ]);
        if (in_array('fields', explode(',', $datasources))) {
            $category = $generator->create_datasource_fields_category($type, ['name' => 'Details']);
            $fields = [
                ['shortname' => 'title', 'type' => 'text'],
                ['shortname' => 'body', 'type' => 'textarea', 'configdata' => ['defaultvalueformat' => FORMAT_HTML]],
                ['shortname' => 'choice', 'type' => 'select',
                    'configdata' => ['options' => "Alpha\nBeta\nGamma", 'defaultvalue' => 'Beta']],
                ['shortname' => 'due', 'type' => 'date', 'configdata' => ['includetime' => 0]],
                ['shortname' => 'count', 'type' => 'number', 'configdata' => ['decimalplaces' => 0, 'display' => '{value}']],
            ];
            foreach ($fields as $sortorder => $field) {
                $generator->create_datasource_fields_field($field + [
                    'categoryid' => $category->get('id'),
                    'name' => ucfirst($field['shortname']),
                    'sortorder' => $sortorder,
                ]);
            }
        }
        if (in_array('userlist', explode(',', $datasources))) {
            // Not the mod_cms generator's userlist field method, which keeps categories by type id across tests.
            $category = \testing_util::get_data_generator()->get_plugin_generator('core_customfield')->create_category([
                'component' => 'mod_cms',
                'area' => 'cmsuserlist',
                'itemid' => $type->get('id'),
            ]);
            $columns = [
                ['shortname' => 'label', 'type' => 'text'],
                ['shortname' => 'note', 'type' => 'textarea', 'configdata' => ['defaultvalueformat' => FORMAT_HTML]],
                ['shortname' => 'kind', 'type' => 'select', 'configdata' => ['options' => "One\nTwo"]],
            ];
            foreach ($columns as $sortorder => $column) {
                $generator->create_datasource_fields_field($column + [
                    'categoryid' => $category->get('id'),
                    'name' => ucfirst($column['shortname']),
                    'sortorder' => $sortorder,
                ]);
            }
        }
        \cache_helper::purge_all();
        return new cms_types($type->get('id'));
    }

    /**
     * Creates a type with pictures, in its fields and in its list. Skips the test if customfield_picture isn't installed.
     *
     * @return cms_types
     */
    protected function create_picture_type(): cms_types {
        if (!class_exists(\customfield_picture\data_controller::class)) {
            $this->markTestSkipped('customfield_picture is not installed.');
        }
        $datagenerator = \testing_util::get_data_generator();
        $type = $datagenerator->get_plugin_generator('mod_cms')->create_cms_type([
            'name' => 'Test team',
            'idnumber' => 'testteam',
            'datasources' => 'fields,userlist',
            'title_mustache' => 'Team',
            'mustache' => '<div class="logo">{{{fields.logo}}}{{^fields.logo}}No logo{{/fields.logo}}</div>'
                . '{{#userlist.data}}<p>{{{who}}}: {{{photo}}}{{^photo}}No photo{{/photo}}</p>{{/userlist.data}}',
        ]);
        $cfgenerator = $datagenerator->get_plugin_generator('core_customfield');
        $fields = [
            'cmsfield' => [['shortname' => 'logo', 'type' => 'picture']],
            'cmsuserlist' => [['shortname' => 'who', 'type' => 'text'], ['shortname' => 'photo', 'type' => 'picture']],
        ];
        foreach ($fields as $area => $areafields) {
            $category = $cfgenerator->create_category([
                'component' => 'mod_cms',
                'area' => $area,
                'itemid' => $type->get('id'),
            ]);
            foreach ($areafields as $sortorder => $field) {
                $cfgenerator->create_field($field + [
                    'categoryid' => $category->get('id'),
                    'name' => ucfirst($field['shortname']),
                    'sortorder' => $sortorder,
                    'configdata' => ['maximumbytes' => 0],
                ]);
            }
        }
        \cache_helper::purge_all();
        return new cms_types($type->get('id'));
    }

    /**
     * Values for the type, as they are stored.
     *
     * @return array [fields, list rows]
     */
    protected function get_test_values(): array {
        $fields = [
            'title' => 'Essay one & "more"',
            'body' => '<p>Hello <strong>world</strong></p><script>alert(1);</script>',
            'choice' => 3,
            'due' => make_timestamp(2026, 3, 14),
            'count' => 42,
        ];
        $rows = [
            ['label' => 'Row A', 'note' => '<p>Note A</p>', 'kind' => 1],
            ['label' => 'Row B', 'note' => '<p>Note <em>B</em></p>', 'kind' => 2],
        ];
        return [$fields, $rows];
    }

    /**
     * Creates an activity of the type with the test values.
     *
     * @param cms_types $type
     * @param int $courseid
     * @param array $options Other module info, such as visible.
     * @return \stdClass Module info.
     */
    protected function create_test_activity(cms_types $type, int $courseid, array $options = []): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');

        [$fields, $rows] = $this->get_test_values();
        $data = $options + [
            'modulename' => 'cms',
            'course' => $courseid,
            'section' => 0,
            'visible' => 1,
            'typeid' => $type->get('id'),
            'name' => 'Ignored',
        ];
        foreach ($fields as $shortname => $value) {
            if ($shortname === 'body') {
                $data['customfield_body_editor'] = [
                    'text' => $value,
                    'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid(),
                ];
            } else {
                $data['customfield_' . $shortname] = $value;
            }
        }
        foreach ($rows as $rownum => $row) {
            $data['userlist_label'][$rownum] = $row['label'];
            $data['userlist_note_editor'][$rownum] = [
                'text' => $row['note'],
                'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid(),
            ];
            $data['userlist_kind'][$rownum] = $row['kind'];
        }
        $data['userlist_option_repeats'] = count($rows);
        return create_module((object) $data);
    }

    /**
     * A new embed with the test values.
     *
     * @param cms_types $type
     * @return token
     */
    protected function create_test_token(cms_types $type): token {
        [$fields, $rows] = $this->get_test_values();
        return token::new_embed($type->get('idnumber'), $fields, $rows);
    }
}
