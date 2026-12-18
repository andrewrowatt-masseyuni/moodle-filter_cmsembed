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
 * Strings for filter_cmsembed.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['filtername'] = 'CMS embeds';
$string['notice:invalid'] = 'This embedded CMS content can\'t be read, so it isn\'t shown. Edit the text to remove it or add it again.';
$string['notice:loop'] = 'This embedded CMS content is inside itself, so it isn\'t shown again.';
$string['notice:notfound'] = 'The CMS activity "{$a->name}" embedded here isn\'t in this course, so it isn\'t shown. Only staff see this notice.';
$string['notice:notvisible'] = 'The CMS activity "{$a->name}" embedded here isn\'t visible.';
$string['notice:unknowntype'] = 'There is no CMS type "{$a->type}" on this site, so the content embedded here isn\'t shown. Only staff see this notice.';
$string['notice:unsupported'] = 'The CMS type "{$a->type}" needs an activity, so it can\'t be embedded with its values in the text. Embed a CMS activity of this type instead. Only staff see this notice.';
$string['privacy:metadata'] = 'The CMS embeds filter does not store any personal data.';
