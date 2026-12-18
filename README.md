# CMS embeds (filter_cmsembed)

Shows mod_cms content, such as an *Assignment dashboard*, inside any text that
Moodle filters: a Label, a Page, a Book chapter or a section summary. Teachers
add the content with the TinyMCE plugin *CMS content* (`tiny_cmsembed`), which
depends on this filter. mod_cms itself is not changed.

Requires Moodle 4.5 and mod_cms 2024090322 or later.

## Two kinds of embed

- **Content kept in the text** (*Add new* in the editor). The values of the
  type's fields and list are stored in the text itself, so they are copied,
  duplicated, backed up, restored and imported along with it. No course
  module is created. The filter formats the values exactly as mod_cms does
  and renders them with the type's own templates, CSS and JavaScript.
- **A reference to a CMS activity** (*Add existing*). The filter shows the
  activity's content, as the course page would. The content is changed in
  the activity's settings.

### What the text holds

Each embed is one block:

```html
<div class="cmsembed"><span class="nolink">{cmsembed:{"v":1,"type":"assignmentdashboard","fields":{…},"list":[{…}]}}</span></div>
<div class="cmsembed"><span class="nolink">{cmsembed:{"v":1,"type":"assignmentdashboard","cmid":123,"name":"Essay 1 dashboard"}}</span></div>
```

- The JSON is in a text node, not in attributes, because HTMLPurifier removes
  `data-*` attributes. HTML inside values stays entity-escaped.
- `span.nolink` stops the URL-to-link, emoticon and glossary or activity-name
  filters from changing the JSON.
- Types are named by their **idnumber**, which is the same across sites and
  YAML imports. A select field stores the option's index, as mod_cms does.
- Image URLs in rich-text fields are stored as-is, so they live in the host
  text's file area and are rewritten with it.

## Which types can be embedded

A type can be added with its content in the text only if all its datasources
are among `fields`, `userlist`, `site` and `course`. Types that use any other
datasource, such as `images` or `roles`, need a course module, so they can
only be added as a reference to an activity. All the types in `cms_types/`
qualify.

## Filter order

On install, the filter is turned on and moved to the top of the filter list,
so that it runs before filters that would change the JSON. On a new site,
*Display H5P* moves itself above it; that doesn't matter. Keep the filter
near the top if you reorder filters.

The filters after it don't change an embed. mod_cms doesn't filter its
activities' content a second time either: their values were filtered when
they were formatted. The whole embed is put in `<nolink>`, which the filters
that link words (activity names, glossary, database) skip. Each `<style>` and
`<script>` is also put in a `span.nolink`, which the URL-to-link and emoticon
filters skip too; otherwise they would turn URLs in a style sheet, such as an
SVG's `xmlns`, into links. The filter manager removes `<nolink>` after the
last filter. A filter that ignores both can still change an embed.

If the filter is turned off, the stylesheet hides the raw JSON, so the embed
shows as nothing rather than as code.

## References to activities

- A reference names the activity by its course module id, and also by its
  type and name. If the id isn't a CMS activity in this course (for example
  after a restore, an import or a course copy), the filter uses the first
  CMS activity in the course with the same type and name.
- Students see a referenced activity only if they could open it. Content of
  a hidden activity is shown to staff only.
- To show an activity's content only inside a text, make it **available but
  not shown on the course page** (stealth). That needs *Allow stealth
  activities* (`allowstealth`) on.
- Editing the referenced activity's content changes it everywhere it is
  embedded. Duplicating a label that holds a reference doesn't duplicate the
  activity.

## Notices

Problems are shown only to users who can manage activities in the context.
Other users see nothing:

| Problem | Notice |
|---|---|
| The JSON can't be read | Can't be read |
| No type with that idnumber on this site | Unknown type |
| The type needs an activity | Embed an activity instead |
| The referenced activity isn't in the course | Not found |
| An embed is inside itself, or embeds are nested more than 3 deep | Not shown again |

## Limits

- Content kept in the text has no completion, grades, logs, search or
  permissions of its own, and doesn't support activity-only datasources.
- mod_cms caches each activity's formatted values. If an activity refers to
  itself, its content may appear once inside itself before the loop is
  stopped.
- Anyone who can edit a text can write an embed by hand. Its values go
  through the same formatting as mod_cms, so this allows nothing that
  pasting HTML doesn't.
- The filter uses mod_cms's internal classes (`local\renderer`,
  `local\model\*`, the custom field handlers and datasources). The PHPUnit
  parity test in `tests/embed_test.php` checks that the output still matches
  mod_cms after an upgrade.

## Known mod_cms issue

mod_cms's backup encodes links to `view.php` as `CMSVIEWBYID`, but its
restore decodes `CMSEVIEWBYID`
(`mod/cms/backup/moodle2/restore_cms_activity_task.class.php`), so those
links aren't remapped on restore. References don't use those links: they
fall back to the type and name. Report the issue to mod_cms's maintainers
(Catalyst IT).

## Tests

```
vendor/bin/phpunit --test-suffix=_test.php filter/cmsembed/tests
```

`tests/fixtures/test_type.php` creates a test type and activity. The
`tiny_cmsembed` PHPUnit and Behat tests use it too.
