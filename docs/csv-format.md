# CSV Format

[← Prev: CLI Usage](cli-usage.md) | [README](../README.md) | [Next: Multi-Locale Support →](multi-locale.md)

## Users CSV Format

| Column | Required | Description | Example |
|--------|----------|-------------|---------|
| pressPath | Yes | Path of the press | liv |
| firstname | Yes | User's first name | Homer |
| lastname | Yes | User's last name | Simpson |
| email | Yes | User's email address | homer@example.com |
| affiliation | No | User's affiliation | University of British Columbia |
| country | No | Two-letter country code | CA |
| username | No | Username for login (auto-generated if empty) | hsimpson |
| tempPassword | No | Temporary password (auto-generated if empty) | temppassword123 |
| roles | Yes | Semicolon-separated list of roles | Reader;Author |
| reviewInterests | No | Semicolon-separated interests | interest one;interest two |
| orcid | No | User's ORCID identifier | 0000-0002-1825-0097 |

> **User Interests:** User interests in the users CSV use a semicolon-separated format:
>
> ```
> interest one; interest two; another interest
> ```
>
>  - Leading/trailing spaces are automatically trimmed
>  - Empty values are ignored
>  - Each interest will be associated with the created user's profile
>

> **ORCID:** The ORCID field accepts multiple formats and will be automatically normalized to the standard URL format:
>
> Accepted formats:
>  - **Full URL**: `https://orcid.org/0000-0002-1825-0097` or `https://sandbox.orcid.org/0000-0002-1825-0097`
>  - **Dashed format**: `0000-0002-1825-0097`
>  - **Numeric format**: `0000000218250097`
>
> Notes:
>  - The last character can be a digit (0-9) or the letter X (checksum character)
>  - The ORCID checksum is validated during import
>  - Invalid ORCIDs will cause the row to be rejected
>  - Leave empty if the user doesn't have an ORCID
>
> Examples:
>
> ```
> https://orcid.org/0000-0002-1825-0097
> 0000-0001-5109-3700
> 0000000256781235
> ```

### Users CSV Example

You can take a look at the example we provide on the [User CSV file](../examples/users/users_example.csv).

Make sure to follow this CSV structure with all headers present, including the non-required ones. It is ok for non-required fields to have no values as long as the header is present.

## Monographs CSV Format

| Column | Required | Description | Example | Notes |
|--------|----------|-------------|---------|-------|
| pressPath | Yes | Path of the target press | liv | Must exist in the system |
| locale | Yes | Language of the row | en | Must be enabled for submissions in the press |
| versionIdentifier | No | Links the versions and languages of one monograph | monograph-001 | See [Monograph Versions](monograph-versions.md) |
| version | No | Version number | 1 | Positive integer. Required with versionIdentifier |
| monographTitle | Yes | Title | My Research Monograph |  |
| monographSubtitle | No | Subtitle | A Study of... |  |
| monographAbstract | No | Abstract | This monograph examines... | Plain text or HTML |
| authors | Yes | Authors | See [Authors Format](#authors-format) |  |
| submissionFiles | No | Private files for the editorial team, separated by `;` | manuscript.docx;notes.pdf | Stored in the submission stage. Never shown to readers |
| filename | No | Files for readers, separated by `;` | book.pdf;book.epub | Each file becomes a publication format. See [Publication Formats](publication-formats.md) |
| formatLabels | No | Name of each format in `filename` | PDF;EPUB | One per file. An empty label takes the file type, such as PDF |
| formatViews | No | Past downloads of each file in `filename` | 120;15 | One per file. See [View Counts](#view-counts) |
| suppFilenames | No | Supplementary files, separated by `;` | dataset.xlsx;code.zip | See [Supplementary Files](#supplementary-files) |
| suppLabels | No | Name of each supplementary file | Dataset;Source code | Required with suppFilenames, one per file |
| suppDescriptions | No | Description of each supplementary file | Raw data; | One per file. Positions may be empty |
| keywords | No | Keywords, separated by `;` | science;research |  |
| subjects | No | Subjects, separated by `;` | Biology;Ecology |  |
| coverage | No | Coverage | Global study |  |
| categories | No | Categories, separated by `;` | Research Monograph | Created if needed |
| doi | No | DOI of the monograph version | 10.1234/abc123 | Must not exist in the press. See [DOI URL File](#doi-url-file) |
| coverImageFilename | No | Cover image | cover.jpg | JPG, PNG, GIF or WebP |
| coverImageAltText | No | Alternative text of the cover | Book cover |  |
| seriesTitle | No | Series title | Library & Information Studies | See [Series](#series) |
| seriesPath | No | Series path | lis | Identifies the series. See [Series](#series) |
| seriesPosition | No | Position of the monograph in the series | Volume 2 | Needs a series |
| seriesDescription | No | Series description | &lt;p&gt;Books about...&lt;/p&gt; | Used when the series has none in the row language |
| seriesCoverImage | No | Series cover image | series.png | JPG, PNG or GIF. Used when the series has none |
| year | No | Publication year | 2024 | Four digits. Becomes the publication date of the formats |
| isEditedVolume | No | Work type | 1 | 1 = edited volume, 0 or empty = authored work |
| volumeEditors | No | Authors who are volume editors, separated by `;` | Jane,Smith,jane@example.com,, | Exact copies of `authors` entries. Needs an edited volume. See [Volume Editors](#volume-editors) |
| submissionStatus | No | Status | published | `published` (default), `queued` or `scheduled` |
| datePublished | Yes | Publication date | 2024-01-15 | YYYY-MM-DD or DD/MM/YYYY. For a queued or scheduled row it becomes the submission date |
| monographViews | No | Past views of the monograph page | 340 | See [View Counts](#view-counts) |
| copyrightYear | No | Copyright year | 2025 |  |
| copyrightHolder | No | Copyright holder | Public Knowledge Project |  |
| licenseUrl | No | License URL | https://creativecommons.org/licenses/by/4.0 |  |
| references | No | Text file with the references | references.txt | Must be a .txt file |
| htmlGalley | No | HTML file and the files it uses, separated by `;` | book.html;style.css;chart.svg | See [HTML Galleys](#html-galleys) |
| username | No | User who uploads the files, also added as an author | admin | The importing user is used when it is not found |
| funders | No | Funders | See [Funders Format](#funders-format) | Needs the Funding plugin |
| supportingAgencies | No | Supporting agencies, separated by `;` | NSF;DOE |  |
| chapterTitle | No | Chapter titles, separated by `;` | Introduction;Methods | See [Chapters](#chapters) |
| chapterPages | No | Pages of each chapter | 1-20;21-45 | See [Chapters](#chapters) |
| chapterFiles | No | Files of each chapter | ch1.pdf,ch1.epub;ch2.pdf | `;` separates chapters, `,` the files of one chapter |
| chapterSubtitle | No | Subtitle of each chapter | Subtitle 1;;Subtitle 3 |  |
| chapterAbstract | No | Abstract of each chapter | Abstract 1;;Abstract 3 |  |
| chapterContributors | No | Contributors of each chapter | John,Doe,john@example.com,,#Jane,Smith,,, | `#` separates chapters. See [Chapters](#chapters) |

> **All 47 columns must be present, in this order.** The import reads columns by position, so a CSV made for an earlier version of the plugin (36 columns) is rejected. The **Standardize CSV** tab, or `php plugins/importexport/csv/tools/fixCsvColumns.php monographs <file.csv>`, adds the missing columns for you.

> **Authors Format**
> The `authors` field in the monographs CSV must contain author information in the following format:
>
> ```
> GivenName,FamilyName,Email,ORCiD,Affiliation;GivenName2,FamilyName2,Email2,ORCiD2,Affiliation2
> ```
>
>  - Fields are separated by commas within each author
>  - Multiple authors are separated by semicolons
>  - All fields except `GivenName` are optional and can be left empty
>  - If `Email` is empty, the primary contact email of the press will be used
>  - `ORCiD` must be the author identifier and is optional; see input options below
>
> Examples:
>
> ```
> "John,Doe,john@example.com,0000-0002-1825-0097,University of Example; Jane,Smith,,https://orcid.org/0000-0002-1694-233X,Another University"
> "Maria,Silva,maria@example.com,0000000218250097,"
> "Carlos,,carlos@example.com,,Example Corp"
> ```

> **ORCiD Input Options**
> You may provide the ORCiD in any of the following forms:
>  - Full URL: `https://orcid.org/0000-0002-1825-0097`
>  - Hyphenated ID: `0000-0002-1825-0097`
>  - Digits only: `0000000218250097`
>
> Notes:
>  - The system normalizes the value to the canonical URL form `https://orcid.org/0000-0000-0000-0000`
>  - The last character may be `X` (checksum), e.g., `0000-0002-1694-233X`
>  - Invalid formats are ignored without blocking the import

> **Funders Format**
> The `funders` field uses the following format:
>
> ```
> FunderName,FunderDOI,GrantNumber1|GrantNumber2;FunderName2,FunderDOI2,GrantNumber3
> ```
>
>  - Multiple funders are separated by semicolons
>  - Within each funder: name, DOI, and grant numbers are comma-separated
>  - Multiple grant numbers are separated by pipes (`|`)
>  - Requires the Funding plugin to be installed and enabled for the press
>
> Example:
>
> ```
> "National Science Foundation,http://dx.doi.org/10.13039/100000001,GRANT-2024-001|GRANT-2024-002;Department of Energy,http://dx.doi.org/10.13039/100000015,DE-SC0021234"
> ```

> **Work Type:** The `isEditedVolume` field determines the monograph's work type:
>  - `1` = **Edited Volume** — a collection of chapters by different authors
>  - `0` or empty = **Authored Work** — a single work by the listed authors

### Volume Editors

`volumeEditors` lists the authors of an edited volume who are its editors. Each entry is an exact copy of an entry in the `authors` column of the same row. A new version that leaves the column empty keeps the editors of the version before it.

### Series

- A series is identified by its `seriesPath`. When the press has no series with that path, it is created.
- With only a `seriesTitle`, the import looks for a series with that title in the row language, and creates one (with a path made from the title) when there is none.
- `seriesPosition`, `seriesDescription` and `seriesCoverImage` need a series. The description and the cover never replace existing ones.
- To give a series a title in another language, see [Series in Several Languages](multi-locale.md#series-in-several-languages).

### Supplementary Files

Each file in `suppFilenames` becomes its own publication format, named by its label. Use a file type other than `.csv`: every `.csv` next to your monographs CSV is read as another import file.

### View Counts

`monographViews` and `formatViews` add the views and downloads a monograph had before the import to the OMP statistics, dated on the day of the import. They must be empty or whole numbers. They are ignored for queued and scheduled monographs, and on rows that add a language to a monograph.

### DOI URL File

After an import that includes DOIs, the plugin writes `doi_urls_<date>.txt`, with one `DOI,URL` line per DOI. Use it to register or update the DOIs with your agency. On the command line the file is saved next to the CSV files; in the web interface it is downloaded. Older versions point to their own version page. On the command line the host comes from `base_url` in `config.inc.php`.

### Monographs CSV Example

The [examples folder](../examples/monographs) has a CSV for each case: one or several languages, one or several versions, and all of them mixed.

Make sure to follow this CSV structure with all headers present, including the non-required ones. It is ok for non-required fields to have no values as long as the header is present.

### Import File Structure

When importing monographs, keep all assets in the same directory as the CSV file. Pass the directory path (not the CSV file directly) to the CLI command. Here's an example of the recommended structure:

```
import_directory/
├── monographs.csv
├── submission.pdf
├── another_monograph.pdf
├── cover.jpg
├── references.txt
└── ml_references.txt
```

You can also upload a ZIP archive through the web interface containing the CSV and all referenced files.

### HTML Galleys

The `htmlGalley` column allows importing an HTML file in its own publication format, optionally with dependent files (CSS, SVG, JS, images, etc.).

**Format:**

```
htmlFile.html;dependentFile1.css;dependentFile2.svg
```

- Values are **semicolon-separated** (`;`)
- The **first file** must be the HTML galley (`.html` or `.htm` extension)
- All remaining files are treated as **dependent files**
- All files must be placed in the same directory as the CSV file, or in a subfolder — use a relative path from the CSV directory (e.g., `galleys/article.html;galleys/styles.css`)

**Example — HTML galley with stylesheet and chart:**

```
htmlGalley: article.html;styles.css;chart.svg
```

A row can have both `filename` and `htmlGalley`. The HTML file gets its own publication format, named HTML.

**Important:** When the HTML galley is downloaded, the browser receives the raw HTML file. Relative paths to dependent files inside the HTML (e.g., `<link href="styles.css">`) are not automatically resolved — the platform currently has no built-in URL routing to serve them alongside the HTML in the reader view.

> **Dependent file types:** Any file type can be uploaded as a dependent file — CSS, SVG, PNG, JPEG, JS, fonts, etc. There are no extension restrictions on dependent files, only the first file in the list must be `.html` or `.htm`.

### Chapters

The `chapterTitle`, `chapterPages`, `chapterSubtitle`, `chapterAbstract`, `chapterFiles`, and `chapterContributors` columns allow importing chapters for a monograph. All of them are optional, but every chapter field other than `chapterTitle` requires a `chapterTitle` on the same position.

**One row, several chapters:**

Each chapter column is a semicolon-separated list aligned by position. Empty positions are kept:

```
chapterTitle:    Title 1;Title 2;Title 3
chapterSubtitle: Subtitle 1;;Subtitle 3
chapterAbstract: Abstract 1;;Abstract 3
chapterFiles:    ;chapter2a.pdf,chapter2b.pdf;
```

defines three chapters — only chapters 1 and 3 get a subtitle and abstract, only chapter 2 gets files. Any list with more positions than `chapterTitle` fails the row.

- In `chapterFiles`, `;` separates chapters (positions) and `,` separates the files of one chapter.
- `chapterTitle` and `chapterSubtitle`/`chapterAbstract` are **localized** — on multi-locale rows they are stored in the row's `locale`.
- Each `chapterFiles` file is added to the publication format of its type (a PDF to the PDF format), which is created when there is none. Readers find it next to its chapter.
- A chapter with a title but no files/subtitle/abstract is allowed.

**Chapters in other languages and versions:**

- On a row that adds a language, the first title translates the first chapter, the second title the second chapter, and so on. Only titles past the last chapter create new ones. A file the chapter already has is not added again.
- On a new version, leave all chapter columns empty to keep the chapters of the version before it, with their contributors and files. Any chapter value replaces them all.

**Chapter contributors:**

```
chapterContributors: author1_for_chapter1;author2_for_chapter1#author1_for_chapter2
```

- `#` separates chapters — groups align with the `chapterTitle` positions (use `g1##g3` to skip a chapter).
- `;` separates contributor entries inside a group.
- Each entry has the same comma-separated subfields as the `authors` column: `GivenName,FamilyName,Email,ORCiD,Affiliation,Biography`.

Every contributor entry must be an **exact copy** of an entry in the same row's `authors` column; otherwise the row fails with an error naming the contributor. The matched authors are linked to their chapter as its contributors.

[← Prev: CLI Usage](cli-usage.md) | [README](../README.md) | [Next: Multi-Locale Support →](multi-locale.md)
