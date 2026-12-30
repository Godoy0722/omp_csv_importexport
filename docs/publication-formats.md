# Publication Formats

[← Prev: Monograph Versions](monograph-versions.md) | [README](../README.md) | [Next: Dry Mode →](dry-mode.md)

OMP offers a monograph to readers in **publication formats** (PDF, EPUB, HTML and so on). The import creates one digital format per file:

| Column | Formats created | Name |
|--------|-----------------|------|
| `filename` | One per file | The label in `formatLabels`, or the file type (PDF, EPUB) |
| `htmlGalley` | One, with the files the HTML uses | HTML |
| `suppFilenames` | One per file | The label in `suppLabels` |
| `chapterFiles` | None when a format of that file type exists, otherwise one | The file type |

A row without any file gets one empty format named PDF.

Every format is approved and available, with the ONIX codes `DA` (digital) and `20` (available). Its files are open access and free. The `year` becomes the publication date of each format (ONIX role `01`, date format `05`). The `doi` belongs to the monograph version, not to a format.

### Formats of a New Version

| The new version row has | Result |
|-------------------------|--------|
| No `filename` and no `htmlGalley` | It keeps the formats and files of the version before it |
| Only `suppFilenames` | It keeps them, and the new supplementary files are added |
| `filename` or `htmlGalley` | The row's files replace all formats, supplementary ones included |

An empty `year` keeps the year of the version before it.

Formats are shared by all languages of a version, so a row that adds a language ignores the file, label, view and `year` columns. Its `chapterFiles` are still added.

[← Prev: Monograph Versions](monograph-versions.md) | [README](../README.md) | [Next: Dry Mode →](dry-mode.md)
