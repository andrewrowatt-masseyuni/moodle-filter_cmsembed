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
 * Renders embeds.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed {
    /** The embed was rendered. */
    public const STATUS_OK = 'ok';
    /** The token could not be read. */
    public const STATUS_INVALID = 'invalid';
    /** No CMS type has the token's idnumber. */
    public const STATUS_UNKNOWNTYPE = 'unknowntype';
    /** The type uses a datasource that needs an activity, so it can't be a new embed. */
    public const STATUS_UNSUPPORTED = 'unsupported';
    /** The referenced activity is not in the course. */
    public const STATUS_NOTFOUND = 'notfound';
    /** The referenced activity is not visible to the user. */
    public const STATUS_NOTVISIBLE = 'notvisible';
    /** The embed is inside itself. */
    public const STATUS_LOOP = 'loop';

    /** The deepest embeds can be inside each other. */
    public const MAX_DEPTH = 3;

    /** @var string[] Keys of the embeds being rendered, outermost first. */
    protected static array $rendering = [];

    /**
     * Renders an embed.
     *
     * @param token|null $token The embed, or null if its token could not be read.
     * @param \context $context The context it is shown in.
     * @param int $courseid The course it is in, or 0 if none.
     * @return \stdClass With status (a STATUS_ constant), html (empty unless the status is ok), name (the name of the
     *     embed, from the name template of its type or of the referenced activity, if known) and cm (the referenced
     *     activity, if found).
     */
    public static function render(?token $token, \context $context, int $courseid): \stdClass {
        $result = (object) ['status' => self::STATUS_INVALID, 'html' => '', 'name' => '', 'cm' => null];
        if ($token === null) {
            return $result;
        }
        $key = $token->get_key();
        if (in_array($key, self::$rendering) || count(self::$rendering) >= self::MAX_DEPTH) {
            $result->status = self::STATUS_LOOP;
            return $result;
        }

        self::$rendering[] = $key;
        try {
            if ($token->is_reference()) {
                self::render_reference($token, $courseid, $result);
            } else {
                self::render_new($token, $context, $courseid, $result);
            }
        } finally {
            array_pop(self::$rendering);
        }
        return $result;
    }

    /**
     * Renders a new embed.
     *
     * @param token $token
     * @param \context $context
     * @param int $courseid
     * @param \stdClass $result
     */
    protected static function render_new(token $token, \context $context, int $courseid, \stdClass $result): void {
        global $PAGE;

        $type = types::get_by_idnumber($token->type);
        if (!$type) {
            $result->status = self::STATUS_UNKNOWNTYPE;
            return;
        }
        if (!types::is_embeddable($type)) {
            $result->status = self::STATUS_UNSUPPORTED;
            return;
        }
        $renderer = new embed_renderer($type, $courseid ?: SITEID, $token, $context);
        $renderer->require_js($PAGE);
        $result->name = $renderer->get_embed_name();
        $result->status = self::STATUS_OK;
        $result->html = self::wrap($renderer->get_html(), $token->type);
    }

    /**
     * Renders a reference to an activity, as the course page shows the activity.
     *
     * @param token $token
     * @param int $courseid
     * @param \stdClass $result
     */
    protected static function render_reference(token $token, int $courseid, \stdClass $result): void {
        $cm = resolver::find_cm($courseid, $token);
        if (!$cm) {
            $result->status = self::STATUS_NOTFOUND;
            return;
        }
        $result->cm = $cm;
        $result->name = $cm->get_formatted_name();
        // Stealth activities (available, but not shown on the course page) are visible to users.
        if (!$cm->uservisible) {
            $result->status = self::STATUS_NOTVISIBLE;
            return;
        }
        // The content is set by mod_cms in cms_cm_info_view(), which also includes the type's JavaScript.
        $result->status = self::STATUS_OK;
        $result->html = self::wrap($cm->get_formatted_content(), $token->type);
    }

    /**
     * Puts rendered content in its block.
     *
     * @param string $html
     * @param string $type The type idnumber.
     * @return string
     */
    protected static function wrap(string $html, string $type): string {
        return \html_writer::div($html, 'cmsembed-content', ['data-cmsembed-type' => $type]);
    }

    /**
     * A notice saying why an embed is not shown, for those who can fix it.
     *
     * @param \stdClass $result A result of render().
     * @param token|null $token
     * @return string HTML.
     */
    public static function render_notice(\stdClass $result, ?token $token): string {
        global $OUTPUT;
        $a = (object) [
            'type' => s($token->type ?? ''),
            'name' => s($token->name ?? ''),
        ];
        return $OUTPUT->render_from_template('filter_cmsembed/notice', [
            'message' => get_string('notice:' . $result->status, 'filter_cmsembed', $a),
        ]);
    }
}
