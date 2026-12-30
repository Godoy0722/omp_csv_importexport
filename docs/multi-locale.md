# Multi-Locale Support

[← Prev: CSV Format](csv-format.md) | [README](../README.md) | [Next: Monograph Versions →](monograph-versions.md)

The CSV import plugin supports importing monographs in multiple languages, allowing presses to publish content for international audiences. This feature enables you to create monographs with content in different locales while maintaining proper relationships between translations.

## How Multi-Locale Works

The multi-locale system uses three key fields to manage monograph translations:

- **versionIdentifier**: Links all versions of a monograph together
- **version**: Indicates the version number
- **locale**: Specifies the language/locale of the content (e.g., `en`, `pt_BR`, `fr_CA`)

When you provide multiple CSV rows with:
- Same `versionIdentifier`
- Same `version`
- Different `locale`

The system will:
1. Detect that you're adding a translation to an existing publication
2. Update the existing publication with the new locale data
3. Preserve all existing data in other locales

## Multi-Locale Management Rules

1. **Locale Codes**:
   - Must match locales enabled in your press submission settings
   - Common examples: `en` (English), `pt_BR` (Brazilian Portuguese), `fr_CA` (Canadian French)
   - See the [OMP 3.4 locales table](locales.md) for every code

2. **Required Fields for Multi-Locale**:
   - First locale import (base): Requires ALL mandatory fields (`pressPath`, `locale`, `monographTitle`, `authors`, `datePublished`)
   - Additional locale imports: Only require `versionIdentifier`, `version`, and `locale` (you can include other fields you want to translate)
   - Fields not provided will remain empty for that locale (they won't inherit from other locales), with the exception of the coverImage, which if not passed on a second locale but present on the first one, will inherit it from the first one.
   - An additional locale stays in the series of its first-locale row. Its `seriesTitle` and `seriesDescription` are saved as that series' translation. See [Series in several locales](#series-in-several-locales).

3. **Localized Fields**:
   The following fields support multi-locale data:
   - `monographTitle`
   - `monographSubtitle`
   - `monographAbstract`
   - `coverage`
   - `copyrightHolder`
   - `keywords`
   - `subjects`
   - `categories` (category titles)
   - `supportingAgencies`
   - `seriesTitle` and `seriesDescription` (see [Series in several locales](#series-in-several-locales))
   - `chapterTitle`
   - `chapterSubtitle`
   - `chapterAbstract`
   - Author names (`givenName`, `familyName`)
   - Author affiliations and biographies

4. **Non-Localized Fields**:
   These fields are shared across all locales:
   - `copyrightYear`
   - `licenseUrl`
   - `doi`
   - `datePublished`
   - `year`
   - `isEditedVolume`
   - `funders`
   - `seriesPosition`
   - `volumeEditors`
   - `chapterPages`
   - Files (`filename`, `htmlGalley`, `suppFilenames`), their labels and their views

## Multi-Locale Best Practices

1. **Import Order**:
   - Always import the primary/default locale first
   - Then add additional locales in subsequent rows
   - You can import all locales in a single CSV file

2. **Consistency**:
   - Keep `versionIdentifier` and `version` consistent across locales

3. **Validation**:
   - The system validates that `identifier` + `version` + `locale` is unique
   - Duplicate combinations will be rejected with error message
   - Check the `invalid_[filename].csv` file for any failed rows

## Important Multi-Locale Notes

- All locales for a version share the same publication ID
- Readers can switch between available locales in the frontend
- Categories can have different titles per locale
- Author names and affiliations can be provided in multiple locales
- Keywords and subjects are stored per locale
- Non-localized fields (DOI, dates, etc.) remain the same across all locales
- Files (publication formats, supplementary) are shared across all locales

## Series in several locales

A series is identified by its `seriesPath`. To give a series a title in another language, use the **same `seriesPath`** in each locale's row and write the translated `seriesTitle`:

| locale | versionIdentifier | seriesTitle | seriesPath |
|---|---|---|---|
| en | book-1 | Urban Studies | urbanstudies |
| pt_BR | book-1 | Estudos Urbanos | urbanstudies |

The first row creates the series `Urban Studies` (`urbanstudies`). The `pt_BR` row finds it by `urbanstudies` and adds `Estudos Urbanos` as its Portuguese title, so the press has one series with both titles instead of two series.

- The translation is added only when the series has no title in that locale yet. A series that already has a title or description in that locale keeps it.
- On an additional locale row, `seriesPath` may be left empty, because the monograph stays in the series of its first-locale row. A different `seriesPath` rejects the row, because a translation cannot move the monograph to another series.
- On a row for another monograph, `seriesPath` is needed. With only a translated title, the importer cannot tell which series it is and creates a new one.

For multi-locale monographs, see the [multi-locale example](../examples/monographs/multi_locale_single_version.csv). For multi-locale monographs with versions, see the [mixed example](../examples/monographs/mixed.csv).

## ORCiD in Multi-Locale and Multi-Version

- Multi-Locale: ORCiD is non-localized. When importing another locale for the same version, if an ORCiD is provided in that row, it updates the existing author matched by email. If omitted, the existing value is preserved.
- Multi-Version: If the `authors` field is empty for a new version, authors (including ORCiD) are cloned from the previous version. If authors are provided, the ORCiD is read per author (as above) and saved for that version.

[← Prev: CSV Format](csv-format.md) | [README](../README.md) | [Next: Monograph Versions →](monograph-versions.md)
