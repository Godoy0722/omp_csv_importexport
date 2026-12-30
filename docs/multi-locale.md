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
   - Must be validated by the press before import

2. **Required Fields for Multi-Locale**:
   - First locale import (base): Requires ALL mandatory fields (`pressPath`, `locale`, `monographTitle`, `authors`, `datePublished`)
   - Additional locale imports: Only require `versionIdentifier`, `version`, and `locale` (you can include other fields you want to translate)
   - Fields not provided will remain empty for that locale (they won't inherit from other locales), with the exception of the coverImage, which if not passed on a second locale but present on the first one, will inherit it from the first one.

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
   - `seriesTitle`
   - `seriesDescription`
   - `chapterTitle`
   - `chapterSubtitle`
   - `chapterAbstract`
   - Author names (`givenName`, `familyName`)
   - Author affiliations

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

## Series in Several Languages

A series can have a title and a description in each language:

```csv
locale,versionIdentifier,version,...,seriesTitle,seriesPath,...
en,book-1,1,...,Urban Studies,urbanstudies,...
pt_BR,book-1,1,...,Estudos Urbanos,urbanstudies,...
```

- On a row that adds a language to a monograph, `seriesTitle` translates the series of that monograph. `seriesPath` may be left empty. A different `seriesPath` rejects the row, because a translation cannot move the monograph to another series.
- On a row for another monograph, `seriesPath` is needed. It identifies the series, and the title is added when the series has none in the row language. With only a translated title, the import cannot tell which series it is and creates a new one.
- An existing title or description is never replaced.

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

For a comprehensive example of multi-locale monographs with versions, see the [multi-locale example](../examples/monographs/multi_locale_single_version.csv).

## ORCiD in Multi-Locale and Multi-Version

- **Multi-Locale**: ORCiD is non-localized. When importing another locale for the same version, if an ORCiD is provided in that row, it updates the existing author matched by email. If omitted, the existing value is preserved.
- **Multi-Version**: If the `authors` field is empty for a new version, authors (including ORCiD) are cloned from the previous version. If authors are provided, the ORCiD is read per author (as above) and saved for that version.

[← Prev: CSV Format](csv-format.md) | [README](../README.md) | [Next: Monograph Versions →](monograph-versions.md)
