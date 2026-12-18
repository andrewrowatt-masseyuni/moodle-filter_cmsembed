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

use mod_cms\local\datasource\base as dsbase;
use mod_cms\local\model\cms;
use mod_cms\local\model\cms_types;
use mod_cms\local\renderer;

/**
 * Renders a new embed with the template of its CMS type.
 *
 * It is mod_cms's own renderer, given an unsaved CMS (the type and the course) and the values of the embed rather than
 * those of an activity. So the template, the name template, the activity header and the type's JavaScript all work as
 * they do in an activity.
 *
 * @package    filter_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed_renderer extends renderer {
    /** @var \stdClass|null The data of the datasources, worked out once. */
    protected ?\stdClass $dsdata = null;

    /**
     * Constructor.
     *
     * @param cms_types $type The CMS type, which must be embeddable (see types::is_embeddable()).
     * @param int $courseid The course the embed is in, for the course datasource.
     * @param token $token The embed.
     * @param \context $context The context the embed is shown in.
     */
    public function __construct(
        cms_types $type,
        int $courseid,
        /** @var token The embed. */
        protected token $token,
        /** @var \context The context the embed is shown in. */
        protected \context $context
    ) {
        $cms = new cms();
        $cms->set('typeid', $type->get('id'));
        $cms->set('course', $courseid);
        $cms->set('name', '');
        parent::__construct($cms);

        // As in lib::add_instance(), the name comes from the name template, rendered with an empty name.
        $this->cms->set('name', $this->get_name());
    }

    /**
     * The name of the embed, from the name template of its type.
     *
     * @return string
     */
    public function get_embed_name(): string {
        return $this->cms->get('name');
    }

    /**
     * Gets the data for the templates, with the values of the embed.
     *
     * @return \stdClass
     */
    public function get_data(): \stdClass {
        if ($this->dsdata === null) {
            $this->dsdata = $this->get_datasource_data();
        }

        $data = new \stdClass();
        $data->name = $this->cms->get('name');
        $data->icon = $this->cms->get_type()->get_type_icon();
        if ($data->icon instanceof \moodle_url) {
            $data->icon = $data->icon->out();
        }
        foreach ($this->dsdata as $name => $value) {
            $data->$name = $value;
        }

        // As in the parent, a variable with the whole structure.
        $debug = json_encode($data, JSON_PRETTY_PRINT);
        $data->debug = "<pre>$debug</pre>";

        return $data;
    }

    /**
     * Gets the data of each datasource of the type.
     *
     * @return \stdClass
     */
    protected function get_datasource_data(): \stdClass {
        $formatter = new value_formatter($this->cms->get_type(), $this->context);
        $data = new \stdClass();
        foreach (dsbase::get_datasources($this->cms) as $ds) {
            $name = $ds::get_shortname();
            switch ($name) {
                case 'fields':
                    $data->$name = $formatter->get_fields_data($this->token->fields);
                    break;
                case 'userlist':
                    $data->$name = $formatter->get_list_data($this->token->list);
                    break;
                default:
                    // These don't depend on the instance (see types::INSTANCE_FREE_DATASOURCES). They are not cached,
                    // as their cache keys would be those of an unsaved instance, shared by every embed.
                    if (in_array($name, types::INSTANCE_FREE_DATASOURCES)) {
                        $data->$name = $ds->get_data();
                    }
            }
        }
        return $data;
    }

    /**
     * Embeds are not cached: their values are in the text, which is not a cache key.
     *
     * @return string|null
     */
    public function get_cache_key(): ?string {
        return null;
    }
}
