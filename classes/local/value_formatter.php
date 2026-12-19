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

use core_customfield\data_controller;
use core_customfield\field_controller;
use mod_cms\customfield\cmsfield_handler;
use mod_cms\customfield\cmsuserlist_handler;
use mod_cms\local\model\cms_types;

/**
 * Formats the values of a new embed as mod_cms formats those of an activity.
 *
 * mod_cms gives its templates the export_value() of each custom field. This builds the same data controllers in
 * memory, from the values in the text rather than the database, so that each value is formatted exactly as it would
 * be in an activity: text by format_string, rich text by format_text, a select as the text of its option, a date by
 * userdate, and so on. Pictures are the exception: see picture.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class value_formatter {
    /**
     * The id given to a data controller that has a value.
     *
     * Data controllers without an id give their default value, so one is needed. It is never saved.
     */
    private const DATA_ID = -1;

    /**
     * Constructor.
     *
     * @param cms_types $type The CMS type.
     * @param \context $context The context the values are shown in, used to format them.
     */
    public function __construct(
        /** @var cms_types The CMS type. */
        protected cms_types $type,
        /** @var \context The context the values are shown in. */
        protected \context $context
    ) {
    }

    /**
     * The fields of the type's custom fields datasource.
     *
     * @return field_controller[]
     */
    public function get_fields(): array {
        return cmsfield_handler::create($this->type->get('id'))->get_fields();
    }

    /**
     * The columns of the type's list datasource.
     *
     * @return field_controller[]
     */
    public function get_columns(): array {
        return cmsuserlist_handler::create($this->type->get('id'))->get_fields();
    }

    /**
     * The data of the custom fields datasource, as mod_cms\local\datasource\fields::get_data() gives it.
     *
     * @param array $values Values by short name. A field that is missing has its default value.
     * @return \stdClass
     */
    public function get_fields_data(array $values): \stdClass {
        return $this->export_row($this->get_fields(), $values);
    }

    /**
     * The data of the list datasource, as mod_cms\local\datasource\userlist::get_data() gives it.
     *
     * @param array[] $rows Rows of values by short name.
     * @return \stdClass
     */
    public function get_list_data(array $rows): \stdClass {
        $data = new \stdClass();
        $config = $this->type->get_custom_data('userlist_config');
        if (!empty($config->heading)) {
            $data->heading = $config->heading;
        }
        $columns = $this->get_columns();
        $data->columns = [];
        $data->numcolumns = count($columns);
        foreach ($columns as $column) {
            $data->columns[] = (object) [
                'shortname' => $column->get('shortname'),
                'name' => $column->get_formatted_name(),
            ];
        }
        $data->data = [];
        foreach ($rows as $row) {
            $data->data[] = $this->export_row($columns, (array) $row);
        }
        $data->numrows = count($data->data);
        return $data;
    }

    /**
     * Exports the values of a set of fields.
     *
     * @param field_controller[] $fields
     * @param array $values Values by short name.
     * @return \stdClass Exported values by short name.
     */
    protected function export_row(array $fields, array $values): \stdClass {
        $row = new \stdClass();
        foreach ($fields as $field) {
            $shortname = $field->get('shortname');
            $value = array_key_exists($shortname, $values) ? $values[$shortname] : null;
            // A picture's data controller would look for a file of its data record, which an embed doesn't have.
            $row->$shortname = picture::is_picture($field)
                ? picture::export($field, $value)
                : $this->make_data($field, $value)->export_value();
        }
        return $row;
    }

    /**
     * Creates a data controller for a value, without saving it.
     *
     * @param field_controller $field
     * @param mixed $value The value as it is stored in the database (for a select, the index of the option), or null for
     *     the field's default value.
     * @param bool $asinstance With a null value, whether to give the default value as if it had been set, rather than
     *     leave it unset. An unset value takes the field's context for its editor and files: the context of the embed is
     *     wanted when editing.
     * @return data_controller
     */
    public function make_data(field_controller $field, $value, bool $asinstance = false): data_controller {
        $record = (object) ['instanceid' => 0, 'contextid' => $this->context->id];
        $data = data_controller::create(0, clone $record, $field);
        if ($value === null) {
            if (!$asinstance) {
                return $data;
            }
            $value = $data->get_default_value() ?? '';
        }

        $datafield = $data->datafield();
        $value = self::normalise_value($datafield, $value);
        $record->id = self::DATA_ID;
        $record->{$datafield} = $value;
        $record->value = $datafield === 'value' ? (string) $value : (string) ($value ?? '');
        $record->valueformat = FORMAT_HTML;
        $record->valuetrust = 0;
        return data_controller::create(0, $record, $field);
    }

    /**
     * Converts a value to the type of the column it is stored in.
     *
     * @param string $datafield The data column: intvalue, decvalue, charvalue, shortcharvalue or value.
     * @param mixed $value
     * @return mixed
     */
    public static function normalise_value(string $datafield, $value) {
        switch ($datafield) {
            case 'intvalue':
                return (int) $value;
            case 'decvalue':
                return ($value === '' || $value === null) ? null : (float) $value;
            default:
                return (string) $value;
        }
    }
}
