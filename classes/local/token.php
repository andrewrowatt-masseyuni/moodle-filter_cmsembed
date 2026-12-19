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
 * The data of one embed, as stored in the text.
 *
 * An embed is either new, with its values in the text (the type and the values of its custom fields and list), or a
 * reference to a CMS activity in the course (its course module id, with the type and name to find it again in a
 * restored or imported copy of the course). In the text it is
 * <code>&lt;div class="cmsembed">&lt;span class="nolink" data-cmsembed="{cmsembed:JSON}">Name&lt;/span>&lt;/div></code>.
 * The name is what is left of the embed wherever its data isn't used: where HTML cleaning removes the attribute (as in
 * forum posts), where the filter is off, and in plain text made from the HTML (such as the name of a label).
 *
 * tiny_cmsembed/token builds the same JSON in the editor.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class token {
    /** The start of a token in the text. */
    public const PREFIX = '{cmsembed:';

    /** The version of the JSON. */
    public const VERSION = 1;

    /** The class of the block that holds a token. */
    public const WRAPPER_CLASS = 'cmsembed';

    /** The attribute of the span in the block that has the token. */
    public const ATTRIBUTE = 'data-cmsembed';

    /** @var string The idnumber of the CMS type. */
    public string $type = '';

    /** @var int|null The course module id, for a reference to a CMS activity. */
    public ?int $cmid = null;

    /** @var string The name of the referenced activity, used to find it when the course module id no longer matches. */
    public string $name = '';

    /** @var array Custom field values of a new embed, by short name. Missing fields use their default value. */
    public array $fields = [];

    /** @var array[] Rows of the list of a new embed, each an array of values by short name. */
    public array $list = [];

    /**
     * Creates a token for a new embed.
     *
     * @param string $type The idnumber of the CMS type.
     * @param array $fields Custom field values by short name.
     * @param array[] $list Rows of list values by short name.
     * @return self
     */
    public static function new_embed(string $type, array $fields = [], array $list = []): self {
        $token = new self();
        $token->type = $type;
        $token->fields = $fields;
        $token->list = array_values($list);
        return $token;
    }

    /**
     * Creates a token for a reference to a CMS activity.
     *
     * @param int $cmid The course module id.
     * @param string $type The idnumber of the CMS type.
     * @param string $name The name of the activity.
     * @return self
     */
    public static function reference(int $cmid, string $type, string $name): self {
        $token = new self();
        $token->cmid = $cmid;
        $token->type = $type;
        $token->name = $name;
        return $token;
    }

    /**
     * Whether the token refers to a CMS activity, rather than holding its own values.
     *
     * @return bool
     */
    public function is_reference(): bool {
        return $this->cmid !== null;
    }

    /**
     * Parses the JSON of a token.
     *
     * @param string $json The JSON, without the {cmsembed: and } around it.
     * @return self|null Null if the JSON is not a token.
     */
    public static function from_json(string $json): ?self {
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['type']) || !is_string($data['type']) || trim($data['type']) === '') {
            return null;
        }
        if ((int) ($data['v'] ?? 0) !== self::VERSION) {
            return null;
        }

        $token = new self();
        $token->type = trim($data['type']);
        if (array_key_exists('cmid', $data)) {
            if (!is_numeric($data['cmid']) || (int) $data['cmid'] <= 0) {
                return null;
            }
            $token->cmid = (int) $data['cmid'];
            $token->name = is_string($data['name'] ?? null) ? $data['name'] : '';
            return $token;
        }

        $token->fields = self::clean_values($data['fields'] ?? []);
        $rows = is_array($data['list'] ?? null) ? $data['list'] : [];
        foreach ($rows as $row) {
            $token->list[] = self::clean_values($row);
        }
        return $token;
    }

    /**
     * Parses a token as it is in the text.
     *
     * @param string $text The {cmsembed:JSON} value of the attribute, which may be HTML encoded.
     * @return self|null Null if the text is not a token.
     */
    public static function from_text(string $text): ?self {
        $text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!str_starts_with($text, self::PREFIX) || !str_ends_with($text, '}')) {
            return null;
        }
        return self::from_json(substr($text, strlen(self::PREFIX), -1));
    }

    /**
     * Keeps the scalar values of an array of values by short name.
     *
     * @param mixed $values
     * @return array
     */
    private static function clean_values($values): array {
        if (!is_array($values)) {
            return [];
        }
        $clean = [];
        foreach ($values as $shortname => $value) {
            // PHP turns numeric keys into integers.
            if ((!is_string($shortname) && !is_int($shortname)) || (!is_scalar($value) && $value !== null)) {
                continue;
            }
            $clean[(string) $shortname] = $value;
        }
        return $clean;
    }

    /**
     * The JSON of the token.
     *
     * Slashes are not escaped, so that draft file URLs in rich text values are found and rewritten when the text is
     * saved, as they are in the rest of the text. Tags are escaped (\u003C), so that nothing that looks for tags in the
     * text finds those in the values.
     *
     * @return string
     */
    public function to_json(): string {
        $data = ['v' => self::VERSION, 'type' => $this->type];
        if ($this->is_reference()) {
            $data['cmid'] = $this->cmid;
            $data['name'] = $this->name;
        } else {
            $data['fields'] = (object) $this->fields;
            $data['list'] = array_map(fn($row) => (object) $row, array_values($this->list));
        }
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }

    /**
     * The HTML of the token, as it is stored in the text.
     *
     * @param string $label The name of the embed, as plain text. By default, that of the activity or the type's idnumber.
     *     It is never empty, as the editor removes empty spans.
     * @return string
     */
    public function to_html(string $label = ''): string {
        $label = trim($label) ?: trim($this->name) ?: $this->type;
        // Not s() or html_writer, which leave numeric entities alone: they would be decoded when the token is read back.
        $value = htmlspecialchars(self::PREFIX . $this->to_json() . '}', ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
        $span = '<span class="nolink" ' . self::ATTRIBUTE . '="' . $value . '">' . s($label) . '</span>';
        return \html_writer::div($span, self::WRAPPER_CLASS);
    }

    /**
     * A key that identifies the token, for detecting an embed that contains itself.
     *
     * @return string
     */
    public function get_key(): string {
        return $this->is_reference() ? 'cm:' . $this->cmid : 'new:' . sha1($this->to_json());
    }
}
