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

use filter_cmsembed\local\embed;
use filter_cmsembed\local\token;

/**
 * CMS embed filter.
 *
 * Replaces the embeds that tiny_cmsembed puts in the text with the content of their CMS type, rendered by mod_cms:
 * <code>&lt;div class="cmsembed">&lt;span class="nolink" data-cmsembed="{cmsembed:JSON}">Name&lt;/span>&lt;/div></code>, see
 * local\token. Where the text has been cleaned the attribute is gone, and the name is left as it is.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_filter extends \core_filters\text_filter {
    /**
     * The span of an embed, up to its first </span>. The group is the value of the attribute, which has the token.
     *
     * Attributes can be in any order, and their values can have a > in them.
     */
    const PATTERN_SPAN = '<span\b(?:[^>"]|"[^"]*")*?\s' . token::ATTRIBUTE . '="([^"]*)"(?:[^>"]|"[^"]*")*>'
        . '[^<]*+(?:<(?!/span\b)[^<]*+)*+</span>';

    /** An embed in its block. */
    const PATTERN_BLOCK = '~<div\b[^>]*\bclass="(?:[^"]*\s)?cmsembed(?:\s[^"]*)?"[^>]*>\s*'
        . self::PATTERN_SPAN . '\s*</div>~is';

    /** An embed without its block, such as one pasted into a paragraph. */
    const PATTERN_TOKEN = '~' . self::PATTERN_SPAN . '~is';

    /**
     * Replaces embeds with their content.
     *
     * @param string $text The HTML content to process.
     * @param array $options Filter options.
     * @return string The processed content.
     */
    public function filter($text, array $options = []) {
        if (!is_string($text) || stripos($text, token::ATTRIBUTE . '=') === false) {
            return $text;
        }
        $courseid = $this->derive_courseid();
        $callback = fn(array $matches) => $this->render_embed($matches[1], $courseid);
        $text = preg_replace_callback(self::PATTERN_BLOCK, $callback, $text) ?? $text;
        return preg_replace_callback(self::PATTERN_TOKEN, $callback, $text) ?? $text;
    }

    /**
     * Renders one embed, or a notice for those who can fix it when it can't be shown.
     *
     * @param string $text The {cmsembed:JSON} value of the attribute, HTML encoded.
     * @param int $courseid
     * @return string HTML.
     */
    protected function render_embed(string $text, int $courseid): string {
        $token = token::from_text($text);
        $result = embed::render($token, $this->context, $courseid);
        if ($result->status === embed::STATUS_OK) {
            return self::protect($result->html);
        }
        if ($result->status !== embed::STATUS_NOTVISIBLE && has_capability('moodle/course:manageactivities', $this->context)) {
            return embed::render_notice($result, $token);
        }
        return '';
    }

    /**
     * Keeps the filters that run after this one from changing an embed, as mod_cms's own content isn't filtered again.
     *
     * Its values were filtered when they were formatted. The filters that link words (activity names, glossary, database)
     * skip what is in <nolink>, which the filter manager removes after the last filter. Those that link URLs or show
     * emoticons skip a span.nolink, up to its first </span>, so each style sheet and script is put in one: their text
     * must not change at all.
     *
     * @param string $html An embed's HTML.
     * @return string
     */
    protected static function protect(string $html): string {
        $wrapped = preg_replace_callback(
            '~<(style|script)\b[^>]*>.*?</\1\s*>~is',
            fn(array $match): string => '<span class="nolink">' . $match[0] . '</span>',
            $html
        );
        return '<nolink>' . ($wrapped ?? $html) . '</nolink>';
    }

    /**
     * Discovers the course id for the filtered content.
     *
     * @return int The course id, or 0 when none can be determined.
     */
    protected function derive_courseid(): int {
        global $PAGE;

        $coursecontext = $this->context->get_course_context(false);
        if ($coursecontext) {
            return (int) $coursecontext->instanceid;
        }
        if (isset($PAGE) && is_object($PAGE) && isset($PAGE->course) && (int) $PAGE->course->id !== SITEID) {
            return (int) $PAGE->course->id;
        }
        return 0;
    }
}
