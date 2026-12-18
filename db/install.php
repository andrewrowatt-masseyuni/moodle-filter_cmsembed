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
 * Turns the filter on when it is installed, and puts it first.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Turns the filter on, and moves it to the top of the filter order.
 *
 * Embeds are only useful with the filter on, as the Tiny plugin that makes them relies on it. It goes first so that no
 * other filter sees the data of an embed before it is rendered: it is JSON in the text, which filters such as
 * emoticons or multimedia would otherwise change.
 *
 * @return bool
 */
function xmldb_filter_cmsembed_install() {
    global $CFG;
    require_once($CFG->libdir . '/filterlib.php');

    filter_set_global_state('cmsembed', TEXTFILTER_ON);
    // The function moves a filter one place at a time.
    $states = filter_get_global_states();
    $position = array_search('cmsembed', array_keys($states));
    for ($i = 0; $i < (int) $position; $i++) {
        filter_set_global_state('cmsembed', TEXTFILTER_ON, -1);
    }
    return true;
}
