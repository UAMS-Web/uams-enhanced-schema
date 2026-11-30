Written against v1.0.2.

The plugin runs in one of two modes, set by the `UAMS_SCHEMA_MODE` constant. The mode decides two things: whether the original inline schema on provider and location pages is removed, and whether the plugin writes its own per-type blocks. In both modes a page carries one block of each type, never two.

| | Replace mode (default) | Safe mode |
| --- | --- | --- |
| Original inline schema on provider and location pages | removed | kept |
| `Physician`, `MedicalClinic`, `MedicalCondition`, `MedicalProcedure` | written | not written |
| `FAQPage`, `BreadcrumbList`, front-page `MedicalOrganization` | written | written |
| Result on a provider or location page | the plugin's blocks only | the original block and the plugin's `BreadcrumbList` |

## Use replace mode

Replace mode is the default, so a site that does not define the constant is already in it.

1. Confirm that `wp-config.php` does not define `UAMS_SCHEMA_MODE`, or defines it as `'replace'`.
2. Open a provider page's source and find the comment `UAMS Enhanced Schema: original schema replaced` where the original block was.

## Use safe mode

Use safe mode when another plugin or the theme already depends on the original inline block. To compare the original block with the plugin's, compare a page in each mode; no single page carries both.

1. Add this line to `wp-config.php`, above the line that loads `wp-settings.php`:

   ```php
   define('UAMS_SCHEMA_MODE', 'safe');
   ```

2. Open a provider page's source. The original block, with `"@context": "http://www.schema.org"`, is back, and the plugin writes no `Physician` block of its own; only its `BreadcrumbList` follows in the footer.

Any other string behaves as safe mode does: nothing is removed and the per-type blocks are not written. The value must be a string; a `true`, `false` or number stops the plugin with a type error when it loads.

## Reference

- [Configuration](Configuration.md#uams_schema_mode): the constant and what reads it.
- [Schema by page type](Schema-by-page-type.md): the blocks written in replace mode.
