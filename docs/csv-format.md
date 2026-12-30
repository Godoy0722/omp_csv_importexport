# CSV Format

[← Prev: CLI Usage](cli-usage.md) | [README](../README.md) | [Next: Multi-Locale Support →](multi-locale.md)

## Users CSV Format

Sample user CSV file: [users_example.csv](../examples/users/users_example.csv).

Make sure to follow this CSV structure with all headers present, including the non-required ones. It is ok for non-required fields to have no values as long as the header is present.

| Column | Required | Description | Example | Can be updated? |
|--------|----------|-------------|---------|---------|
| pressPath | Yes | Path of the press | liv | n/a |
| firstname | Yes | User's first name | Homer | Yes |
| lastname | No | User's last name | Simpson | Yes |
| email | Yes | User's email address. A row with an invalid email is rejected | homer@example.com | No - keep original |
| affiliation | No | User's affiliation | University of British Columbia | Yes |
| country | No | Two-letter country code | CA | Yes |
| username | No | Username for login | hsimpson | No (new users only) |
| tempPassword | No | Temporary password (auto-generated if empty). See [Temporary password](#temporary-password) | temppassword123 | No (new users only) |
| roles | Yes | Semicolon-separated list of roles | Reader;Author | No (new users only) |
| reviewInterests | No | Semicolon-separated interests | interest one;interest two | Yes |
| orcid | No | User's ORCID identifier | 0000-0002-1825-0097 | Yes |

### Finding your pressPath

The `pressPath` is the press's **Path** — the same value that appears in the press's web address. You can find it in two easy ways:

1. **From the URL:** Open the press in your browser and look at the address bar. The path is the segment that identifies the press in the URL — for example, in `https://example.com/index.php/liv/...` the `pressPath` is `liv`.
2. **From the admin area:** Go to **Administration → Hosted Presses**. The list shows a **Path** column next to each press's name — use that exact value.

- The press must already exist in OMP; the importer does not create presses.
- In the web interface, every row must belong to the press you have open.

### Country code

Look for the Country in the following [file](https://github.com/sokil/php-isocodes-db-only/blob/4.0/databases/iso_3166-1.json) and use the two letter-code listed beside 'alpha_2'.

### Username

For **new users**, you can enter a username in the CSV. If you don't, one will be generated automatically upon import. A `username` should not be the same as the `email`. For **existing users** (matched by email), the username is never changed.

### Temporary password

For **new users**, you can enter a temporary password in the CSV. If you don't, one will be generated automatically upon import. If this password is shared with imported users outside of OMP, those users will be able to log in using `tempPassword`. Upon first login, they will be prompted to update their password to their own password preference. For **existing users**, `tempPassword` is ignored — passwords cannot be changed via CSV import.

### Roles

At least one role is mandatory. Fill this field with the role names from the press's primary locale, even when the press has more than one language. The importer matches those names only against the primary locale, so a translation used in another language will not be recognized. For the list of roles to select from, navigate to **Users & Roles → Roles** in your OMP press. Include at least the "Reader" role on each account, written as it appears in the press's primary locale. That role is the minimum permission level granted to all users.

### User interests

User interests in the users CSV use a semicolon-separated format:

```
interest one; interest two; another interest
```

- Leading/trailing spaces are automatically trimmed
- Each interest will be associated with the user's profile
- For an existing user, the interests in the CSV replace the current ones. Leave the column empty to keep them

### ORCID

The ORCID field accepts multiple formats and will be automatically normalized to the standard URL format.

Accepted formats:

- **Full URL**: `https://orcid.org/0000-0002-1825-0097` or `https://sandbox.orcid.org/0000-0002-1825-0097`
- **Dashed format**: `0000-0002-1825-0097`
- **Numeric format**: `0000000218250097`

Notes:

- The last character can be a digit (0-9) or the letter X (checksum character)
- The ORCID checksum is validated during import
- Invalid ORCIDs will cause the row to be rejected
- Leave empty if the user doesn't have an ORCID

Examples:

```
https://orcid.org/0000-0002-1825-0097
0000-0001-5109-3700
0000000256781235
```

### Updating user data

It is possible to update certain data for existing OMP users by uploading a CSV via this tool. Specific fields that can be updated are indicated in the table above.

To make such an update:

- Prepare a CSV file following the above format.
- Ensure the existing email is listed for each existing user - this is how the system will identify the user to be updated.
- Fill in `firstname`, `lastname`, `affiliation` and `country` with the values the user should have, even the ones that don't change. **An empty `lastname`, `affiliation` or `country` clears the current value.** An empty `reviewInterests` or `orcid` keeps it.
- `roles` must still have a valid role name, because the column is required on every row.
- Username, password (`tempPassword`), and roles are never changed during an update — even if those columns contain values. Only new users receive a username, password, and role assignments. To reset a password for an existing user, use the OMP user management interface instead.

## Monographs CSV Format

Sample monograph CSV files: [examples/monographs](../examples/monographs). There is one for each case: one or several languages, one or several versions, and all of them mixed.

Make sure to follow this CSV structure with all headers present, including the non-required ones. It is ok for non-required fields to have no values as long as the header is present.

| Column | Required | Description | Example | Notes |
|--------|----------|-------------|---------|-------|
| pressPath | Yes | Path of the target press | liv | See [Finding your pressPath](#finding-your-presspath) |
| locale | Yes | Language of the row | en | Must be enabled for submissions in the press. See [Locales](#locales) |
| versionIdentifier | No | Links the versions and languages of one monograph | monograph-001 | See [Monograph Versions](monograph-versions.md) |
| version | No | Version number | 1 | Positive integer. Required with versionIdentifier |
| monographTitle | Yes | Title | My Research Monograph | Required for version 1, optional for versions > 1 |
| monographSubtitle | No | Subtitle | A Study of... |  |
| monographAbstract | No | Abstract | This monograph examines... | Plain text or HTML |
| authors | Yes | Authors | See [Authors Format](#authors-format) | Required for version 1, optional for versions > 1 |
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
| categories | No | Categories, separated by `;` | Research Monograph | Created if needed. See [Series and categories](#series-and-categories) |
| doi | No | DOI of the monograph version | 10.1234/abc123 | Must not exist in the press. See [DOIs](#dois) |
| coverImageFilename | No | Cover image | cover.jpg | JPG, PNG, GIF or WebP |
| coverImageAltText | No | Alternative text of the cover | Book cover |  |
| seriesTitle | No | Series title | Library & Information Studies | See [Series](#series-and-categories) |
| seriesPath | No | Series path | lis | Identifies the series. See [Series](#series-and-categories) |
| seriesPosition | No | Position of the monograph in the series | Volume 2 | Needs a series |
| seriesDescription | No | Series description | &lt;p&gt;Books about...&lt;/p&gt; | Used when the series has none in the row language |
| seriesCoverImage | No | Series cover image | series.png | JPG, PNG or GIF. Used when the series has none |
| year | No | Publication year | 2024 | Four digits. Becomes the publication date of the formats |
| isEditedVolume | No | Work type | 1 | See [Work type and volume editors](#work-type-and-volume-editors) |
| volumeEditors | No | Authors who are volume editors, separated by `;` | Jane,Smith,jane@example.com,, | Exact copies of `authors` entries. Needs an edited volume. See [Volume Editors](#work-type-and-volume-editors) |
| submissionStatus | No | Status | published | Leave empty to publish the monograph. See [Monograph status](#monograph-status) |
| datePublished | Yes | Publication date | 2024-01-15 | YYYY-MM-DD or DD/MM/YYYY. Required for version 1. See [Monograph status](#monograph-status) |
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

> **All 47 columns must be present, in this order.** The import reads columns by position, so a CSV made for an earlier version of the plugin, which has fewer columns, is rejected. The **Standardize CSV** tab, or `php8.1 plugins/importexport/csv/tools/fixCsvColumns.php monographs <file.csv>`, adds the missing columns for you.

### Monograph status

`datePublished` is required for every monograph. What that date means depends on `submissionStatus`:

- **Published**, or an empty status: readers can see the monograph in the catalog. `datePublished` is the date the monograph was published, and it is also the date the monograph was submitted. `monographViews` and `formatViews` are saved.
- **Queued**: the monograph stays in the editorial workflow. Readers do not see it. `datePublished` is saved only as the date the monograph was submitted. The monograph has no publication date. `monographViews` and `formatViews` are ignored, and the row is still imported.
- **Scheduled**: same as queued for readers, for `datePublished`, and for those ignored view counts. The monograph is marked as scheduled.
- Any other word is rejected. That row is listed in the invalid CSV with the status error. The other rows in the file are still imported.

### DOIs

Only fill in the `doi` column if the monograph was **already published with a DOI assigned to it** (for example, it was previously hosted on another platform that minted the DOI). Enter that existing DOI exactly as it was registered.

- If your press does **not** yet use DOIs and you are just starting out, **leave this column empty**. After migration you can enable and configure DOIs under **Settings → Distribution → DOIs** (set your DOI prefix and pattern there), then open the **DOIs** page in the main menu and use its bulk **Assign DOIs** action to **batch-assign DOIs** to your monographs at once. Letting OMP generate them keeps your DOIs consistent and avoids duplicates.
- Do **not** invent DOIs to fill the column — an unregistered DOI will not resolve.
- A DOI that already exists in the press, or on another monograph or version in the import, is rejected.
- The DOI belongs to the monograph version, not to a publication format or a chapter.
- After the import, the [DOI URL file](web-interface.md#the-doi-url-file) lists each imported DOI with the URL of its new monograph page, for example to update where the DOIs resolve.

### Series and categories

These describe how your content is organized in the press. If a series or category named here does not exist yet, the importer creates it for you.

- **`seriesPath` / `seriesTitle`** — Series group related monographs in the catalog. You can see and manage your press's series under **Settings → Press → Series**. A series is identified by its `seriesPath`. If no series has that path, the importer creates one, using `seriesTitle` as its title. With only a `seriesTitle`, the importer looks for a series with that title in the row's `locale`, and creates one (with a path made from the title) when there is none. To translate a series' title, see [Series in several locales](multi-locale.md#series-in-several-locales).
- **`seriesPosition`, `seriesDescription` and `seriesCoverImage`** — These need a series on the same row. The description and the cover image never replace the ones the series already has.
- **`categories`** — Categories are an optional way to group monographs across the press. You can see and manage them under **Settings → Press → Categories**. Provide one or more as a semicolon-separated list; any category that does not exist yet is created during import.
- Series and categories are both optional. Leave the columns empty if you don't use them.

### Authors Format

The `authors` column holds one or more authors. Each author is a comma-separated list of **six subfields** in this order:

| Position | Subfield | Required | Maps to in OMP |
|----------|----------|----------|----------------|
| 1 | Given name | Yes | Author given name |
| 2 | Family name | No | Author family name |
| 3 | Email | No | Author email |
| 4 | ORCiD | No | Author ORCiD |
| 5 | Affiliation | No | Author affiliation (institution name) |
| 6 | Biography | No | Author biography |

#### Multiple authors

Separate author entries with a semicolon (`;`). A semicolon inside double quotes belongs to that author entry (for example, text in the biography).

#### Commas inside a subfield

Wrap the subfield in double quotes so commas are not treated as subfield separators. This applies to **affiliation** and **biography** (and any other subfield). Without quotes, each comma starts the next subfield; extra segments after biography are not imported. When the whole `authors` cell is quoted in the CSV file, escape inner quotes by doubling them (`""`), as in standard CSV.

#### Email

If email is empty, the importer uses the press's **primary contact email** for that author. A row with an invalid author email is rejected.

#### Affiliation

The affiliation subfield is the institution named on the author. One institution is a single name. If that name contains commas, wrap the affiliation in double quotes.

#### Multiple affiliations

When an author belongs to more than one institution, list every institution in the same affiliation subfield and separate them with `|`. Quote the affiliation when any institution name contains a comma.

```
E.M.,Joyce,,,"Faculty of Biology, Ludwig-Maximilians-Universität München, 80638 Germany|Australian Tropical Herbarium, James Cook University, Cairns 4870, Queensland, Australia"
```

In OMP 3.4, an author has one affiliation box. The same list stays in that box, with a semicolon between institutions instead of `|`.

#### Biography

Optional sixth subfield. Wrap in double quotes when the text contains commas.

Single author, all subfields:

```
John,Doe,john@example.com,0000-0002-1825-0097,University of Example,A short bio.
```

Two authors:

```
John,Doe,john@example.com,,University of Example;Jane,Smith,jane@example.com,0000-0002-1694-233X,Another University,
```

Affiliation and biography with commas (must be quoted):

```
Maria,Santos,maria@example.edu,,"Technical University of Lisbon, Department of Computer Science","Studies forecasting, including LSTM models."
```

#### Skipping empty subfields

If you want to set affiliation (or biography) but leave email and ORCiD empty, keep the commas for the skipped positions:

```
Maria,Silva,,,University of Example,
```

The `,,,` leaves email (position 3) and ORCiD (position 4) empty; `University of Example` is affiliation.

**Common mistake:** `Maria,Silva,University of Example` puts `University of Example` in the **email** field (position 3). Use `Maria,Silva,,,University of Example` instead.

### ORCiD input options

You may provide the ORCiD in any of the following forms:

- Full URL: `https://orcid.org/0000-0002-1825-0097`
- Hyphenated ID: `0000-0002-1825-0097`
- Digits only: `0000000218250097`

Notes:

- The system normalizes the value to the canonical URL form `https://orcid.org/0000-0000-0000-0000`
- The last character may be `X` (checksum), e.g., `0000-0002-1694-233X`
- Invalid formats are ignored without blocking the import

### Funders Format

The `funders` field accepts a semicolon-separated list of funders. Each funder uses commas to separate its fields, and a pipe character (`|`) to separate multiple awards for the same funder:

```
FunderName,FunderIdentification,Award1|Award2;FunderName2,FunderIdentification2,Award3
```

- Funders are separated by `;`
- Funder fields are separated by `,`
- Multiple awards for the same funder are separated by `|`
- `FunderName` is required; `FunderIdentification` and awards are optional

Examples:

```
"National Science Foundation,https://doi.org/10.13039/100000001,NSF-1234|NSF-5678"
"European Space Agency,https://doi.org/10.13039/501100000844,"
"Some Funder,,"
```

Validation:

- The Funding plugin must be enabled in the press — rows with funder data are rejected otherwise
- When the Funding plugin's `enableGrantIdValidation` setting is on, every funder needs a `FunderIdentification`, and it must be a Crossref Funder Registry DOI matching `https://doi.org/10.13039/...`
- Rows that fail funder validation are written to the `invalid_*.csv` file

### Work type and volume editors

`isEditedVolume` sets the monograph's work type:

- `1` = **Edited Volume** — a collection of chapters by different authors
- `0` or empty = **Authored Work** — a single work by the listed authors

`volumeEditors` lists the authors of an edited volume who are its editors, separated by `;`. Each entry must be an **exact copy** of an entry in the `authors` column of the same row. A new version that leaves the column empty keeps the editors of the version before it.

### Supplementary files

Each file in `suppFilenames` becomes its own [publication format](publication-formats.md), named by its label. Use a semicolon-separated list in `suppLabels` and `suppDescriptions`, matching the order of `suppFilenames`:

```
suppFilenames:      supplement.pdf;data.xlsx
suppLabels:         Supplementary Analysis;Dataset
suppDescriptions:   Extended methods;Raw experimental results
```

- `suppLabels` is required when `suppFilenames` is filled. Provide one non-empty label per file.
- `suppDescriptions` is optional. When filled, the number of descriptions must match `suppFilenames`. A position may be empty.
- Don't use `.csv` files here. Every `.csv` next to your monographs CSV is read as another import file.

### View counts

`monographViews` and `formatViews` add the views and downloads a monograph had before the import to the OMP statistics, dated on the day of the import. `formatViews` takes one count per file in `filename`.

- Each value must be empty or a non-negative integer.
- The counts are saved only for a published monograph, and are ignored on rows that add a language to a monograph.

### Locales

For the language codes to use in the `locale` column, see the [OMP 3.4 locales table](locales.md).

### HTML Galleys

The `htmlGalley` column imports an HTML file in its own publication format, optionally bundled with dependent files such as CSS, JavaScript, SVGs, or images.

**Format:** Semicolon-separated values — the first entry is the HTML galley, and all following entries are dependent files:

```
htmlFile.html;dependentFile1.css;dependentFile2.svg;dependentFile3.js
```

**Rules:**

- The **first file** must be the HTML galley and must have a `.html` or `.htm` extension
- All remaining files are treated as dependent files
- Files should live in the same directory as the CSV (or a subfolder), referenced via relative path from the CSV directory

```
galleys/monograph.html;galleys/styles.css;galleys/chart.svg
```

**Example:**

```
htmlGalley: monograph.html;styles.css;chart.svg;app.js;logo.png
```

**Combining with regular files:** The `htmlGalley` and `filename` columns can both be used in the same row. The HTML galley always gets its own publication format, named `HTML`.

#### Known limitation

Relative paths inside the HTML file itself (e.g., `<link href="styles.css">`) are not resolved at import time. When a reader downloads the galley, they receive the raw HTML file — there is no URL routing to serve the dependent files within the reader view.

#### Dependent file types

Any file type is accepted for dependent files (CSS, SVG, PNG, JPEG, JS, fonts, etc.). Only the first file is required to be `.html` or `.htm`.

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

## Import File Structure

When importing monographs, it's important to keep all monograph assets in the same directory as the CSV file, so you just need to pass the asset names instead of a path for the asset. Here's an example of the recommended structure for your import ZIP archive:

```
import_directory/
├── monographs.csv
├── monograph.pdf
├── monograph.epub
├── chapter1.pdf
├── supplement.pdf
├── data.xlsx
├── cover.jpg
├── references.txt
```

If you put files inside a subfolder, you will need to make sure that the CSV points to the file's relative path (e.g., `galleys/monograph.pdf`).

The ZIP must have one of these two layouts:

- **Everything at the top level:** the CSV files and their assets sit directly at the top level of the ZIP.
- **Everything in one folder:** the CSV files and their assets sit inside exactly one top-level folder.

CSV files anywhere else are not imported, and a ZIP without a CSV file in one of these two places is rejected. Files named `invalid_*.csv` are reserved for error output and are skipped during import.

For user imports, you can upload a single CSV file directly without zipping. If you have multiple CSV files, bundle them into a ZIP archive following the same structure rules described above. Import users and monographs separately, because every CSV in the ZIP is read as the import type you select.

On the command line, pass the path of the directory instead of a ZIP. See [CLI Usage](cli-usage.md).

[← Prev: CLI Usage](cli-usage.md) | [README](../README.md) | [Next: Multi-Locale Support →](multi-locale.md)
