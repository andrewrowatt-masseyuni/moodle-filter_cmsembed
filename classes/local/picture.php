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

use core_customfield\field_controller;

/**
 * The value of a picture custom field (customfield_picture) in an embed.
 *
 * In an activity, the picture is a file that belongs to the custom field's data record. An embed has no such record, so
 * its picture is a file of the text that the embed is in, as the images of its rich text are. The value is an img tag
 * with the link to it: the link is then found and rewritten wherever Moodle does that for the rest of the text (when it
 * is saved, edited, shown, backed up and restored), which needs the quotes around it.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class picture {
    /**
     * Whether a field holds a picture.
     *
     * @param field_controller $field
     * @return bool
     */
    public static function is_picture(field_controller $field): bool {
        return $field->get('type') === 'picture';
    }

    /**
     * The value for a picture.
     *
     * @param \moodle_url $url The link to its file.
     * @return string
     */
    public static function make_value(\moodle_url $url): string {
        return \html_writer::empty_tag('img', ['src' => $url->out(false)]);
    }

    /**
     * The link to the file of a picture.
     *
     * @param mixed $value The value in the embed.
     * @return string Empty if there is no picture, or its link is not a web address.
     */
    public static function get_url($value): string {
        if (!is_string($value) || !preg_match('~<img\b(?:[^>"]|"[^"]*")*?\ssrc="([^"]*)"~i', $value, $matches)) {
            return '';
        }
        return clean_param(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), PARAM_URL);
    }

    /**
     * Formats a picture as customfield_picture does.
     *
     * @param field_controller $field
     * @param mixed $value The value in the embed.
     * @return string|null HTML, or null if there is no picture.
     */
    public static function export(field_controller $field, $value): ?string {
        $url = self::get_url($value);
        return $url === '' ? null : \html_writer::img($url, $field->get_formatted_name());
    }
}
