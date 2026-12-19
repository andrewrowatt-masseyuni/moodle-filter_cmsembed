# CMS embeds (filter_cmsembed)

Shows mod_cms content, such as an *Assignment dashboard*, inside a text that
Moodle filters but doesn't clean: a Label, a Page, a Book chapter or a section
summary (see [Where embeds work](#where-embeds-work)). Teachers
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
<div class="cmsembed"><span class="nolink" data-cmsembed="{cmsembed:{…}}">Essay 1 dashboard</span></div>
```

`{…}` is JSON (with its quotes as `&quot;` in the attribute):

```
{"v":1,"type":"assignmentdashboard","fields":{…},"list":[{…}]}
{"v":1,"type":"assignmentdashboard","cmid":123,"name":"Essay 1 dashboard"}
```

- The span's text is the embed's name, or its type's if it has none. The filter
  replaces it. It shows where the embed doesn't work or the filter is off, and
  mod_label names a label after it. It must not be empty: TinyMCE removes empty
  spans.
- `<` and `>` in the JSON are escaped as `\u003C` and `\u003E`, because Moodle's
  filters take the first `>` as the end of a tag, even in an attribute.
- `span.nolink` stops other filters from linking words of the name.
- Types are named by their **idnumber**, which is the same across sites and
  YAML imports. A select field stores the option's index, as mod_cms does.
- Image URLs in rich-text fields are stored as-is, so they live in the host
  text's file area and are rewritten with it.
- A picture field (`customfield_picture`) is stored as `<img src="…">`, with its
  file in the host text's file area too. In an activity the file belongs to the
  custom field's data record, which an embed doesn't have. It is shown with the
  same HTML as in an activity.

### Where embeds work

HTMLPurifier removes `data-*` attributes, so an embed works only in text that
Moodle shows without cleaning. Where the text is cleaned, readers see the
embed's name as plain text, and no error.

- **Work:** activity descriptions, Labels, Pages, Book chapters and section
  summaries.
- **Don't work:** forum posts and other text that students can write, unless it
  is trusted (`enabletrusttext`); the rich-text fields of CMS content, so an
  embed can't hold another embed; and all text if `forceclean` is on.

The editor still offers *CMS content* in those places, and previews it. If such
a text is edited after it was cleaned, the embed is gone and only its name is
left.

## Which types can be embedded

A type can be added with its content in the text only if all its datasources
are among `fields`, `userlist`, `site` and `course`. Types that use any other
datasource, such as `images` or `roles`, need a course module, so they can
only be added as a reference to an activity. All the types in `cms_types/`
qualify.

## Turning it on, and filter order

The filter is off when it is installed. Turn it on in *Site administration >
Plugins > Filters > Manage filters*, then move it up to the top of the list (or
just below *Display H5P*). Moodle adds it below the filters that are already on,
but it must run before filters that would change the JSON. Most filters leave
attributes alone, but *MathJax* and *TeX notation* don't: if they run first, an
embed with `$$…$$` in its values can't be read.

The filters after it don't change an embed. mod_cms doesn't filter its
activities' content a second time either: their values were filtered when
they were formatted. The whole embed is put in `<nolink>`, which the filters
that link words (activity names, glossary, database) skip. Each `<style>` and
`<script>` is also put in a `span.nolink`, which the URL-to-link and emoticon
filters skip too; otherwise they would turn URLs in a style sheet, such as an
SVG's `xmlns`, into links. The filter manager removes `<nolink>` after the
last filter. A filter that ignores both can still change an embed.

While the filter is off, each embed shows as its name, and the editor doesn't
offer *CMS content*.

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
- Embeds work only in text that isn't cleaned: see
  [Where embeds work](#where-embeds-work).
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
