# Invalid Row Messages

[← Prev: Troubleshooting](troubleshooting.md) | [README](../README.md)

A rejected row is written to `invalid_<file>.csv` with the reason in its last column. Nothing of that row is saved. Fix the row and import it again.

A part in braces is replaced by the value from your row.

## Columns and required values

| Message | How to fix it |
|---------|---------------|
| This row has {count} fields. {expected} fields are required. | Add the missing columns, or use the Standardize CSV tab. |
| This row has {count} fields. Only {expected} fields are allowed. | Remove the extra columns, or use the Standardize CSV tab. Put quotes around a value that contains a comma. |
| The following required fields are empty: {fields}. | Fill in the listed columns. |
| Invalid date format for {fieldName}. Use YYYY-MM-DD (for example, 2024-01-15) or DD/MM/YYYY (for example, 15/01/2024). | Write the date as YYYY-MM-DD or DD/MM/YYYY. |
| The year "{year}" must have four digits (YYYY). | Write a four-digit year. |
| Unknown submission status. Use published, queued, or scheduled. Leave the cell empty to publish the submission. | Use one of the three values, or leave the cell empty. |
| The {fieldName} field must be empty or a non-negative integer. | Write a whole number, or leave it empty. |

## Press, languages and versions

| Message | How to fix it |
|---------|---------------|
| Unknown {context} with path "{contextPath}". | Check the pressPath value. |
| The CSV row's {contextColumn} "{csvContextPath}" does not match the currently opened {context} "{currentContextPath}". Rows must belong to the same {context}. | Import the row in its own press, or correct pressPath. |
| Unknown locale or locale not supported by this {context}: "{locale}". Supported locales: {supportedLocales} | Enable the language for submissions in the press, or correct the locale. |
| Version is required when versionIdentifier is provided. | Fill in version. |
| Version must be a positive integer greater than 0. | Use 1, 2, 3 and so on. |
| A row with identifier "{identifier}", version "{version}", and locale "{locale}" already exists in this import. Please check the row's version and locale combination. | Remove the repeated row, or correct its version or locale. |
| The base row for identifier "{identifier}" failed validation. This row depends on it and cannot be processed. | Fix the first row of that identifier and import all its rows again. |
| The DOI "{doi}" already exists in this press. | Use a DOI that is not in the press or in another row. |

## Files

| Message | How to fix it |
|---------|---------------|
| File path "{filename}" escapes the source directory. Filenames must not contain path traversal sequences. | Use a path relative to the CSV file, inside its folder. |
| Missing submission file "{filename}" for this submission. | Put the file next to the CSV, or correct its name. |
| {filesField} has {fileCount} files, but {field} has {valueCount} values. Give one value per file, separated by ";". | Write one value for each file. A value may be empty where the column allows it. |
| {field} is empty at position {position}. | Fill in the position, or remove the extra `;`. |
| The first file in htmlGalley must have an .html or .htm extension. Found: "{filename}". | Put the .html file first in htmlGalley. |
| Missing HTML galley file "{filename}" for this submission. | Put the file next to the CSV, or correct its name. |
| Cover image "{filename}" is missing or cannot be read. | Put the image next to the CSV, or correct its name. |
| Cover image "{filename}" has the extension "{extension}". Allowed extensions: gif, jpg, png, webp. | Convert the image to an accepted type. |
| Invalid references file: "{filename}". Please verify the file exists and is readable. | Put the file next to the CSV, or correct its name. |
| References file must have a .txt extension. | Save the references as a .txt file. |

## Series and chapters

| Message | How to fix it |
|---------|---------------|
| {field} has a value, but the monograph has no series. Fill in seriesTitle or seriesPath. | Name the series, or empty the column. |
| The seriesPath "{seriesPath}" is not the series of this monograph, "{monographSeriesPath}". A row that adds a language cannot move the monograph to another series. | Use the path of the monograph's series, or leave seriesPath empty. |
| The series cover image "{filename}" is not a JPG, PNG or GIF image. | Convert the image to JPG, PNG or GIF. |
| {field} has a value at position {position}, but chapterTitle is empty at that position. | Write the title of that chapter, or empty the position. |
| {field} has {count} positions, but chapterTitle has {expected}. In chapterContributors, "#" separates the chapters. | Remove the extra positions, or add the missing titles. |
| Missing chapter file "{filename}" for this submission. | Put the file next to the CSV, or correct its name. |
| The chapter contributor "{contributor}" does not match any author in the authors column. | Copy the entry exactly as it is in the authors column. |

## Authors and funders

| Message | How to fix it |
|---------|---------------|
| Invalid email "{email}" for author {authorIndex} ("{authorName}") in the authors column. The third value of each author must be a valid email, or empty to use the {context} contact email. | Correct the email. |
| volumeEditors has a value, but the monograph is not an edited volume. Set isEditedVolume to 1. | Set isEditedVolume to 1, or empty volumeEditors. |
| The volume editor "{editor}" does not match any author in the authors column. | Copy the entry exactly as it is in the authors column. |
| Invalid funder format at position {index}. Each funder must have at least a name. | Follow the [Funders Format](csv-format.md#funders-format). |
| The Funding plugin is not installed or not enabled for this {context}. Please enable it before importing rows with funders data. | Enable the Funding plugin, or empty the column. |
| Funder "{funderName}" at position {index} is missing a Crossref Funder Registry identification. Please provide a valid Crossref DOI (e.g., http://dx.doi.org/10.13039/...). | Add the Crossref identifier of the funder. |
| Funder "{funderName}" at position {index} is not from the Crossref Funder Registry. The funder identification must be a valid Crossref DOI (e.g., http://dx.doi.org/10.13039/...). | Use the Crossref identifier of the funder. |

## Users

| Message | How to fix it |
|---------|---------------|
| Invalid email "{email}". | Correct the email. |
| User already exists with username "{username}". | Choose another username, or leave it empty. |
| Role "{role}" does not match a user group in this {context}'s primary locale. | Use a role name of the press in its primary language. |
| Invalid ORCID format: "{orcid}". Accepted formats: URL (https://orcid.org/0000-0000-0000-0000), dashed (0000-0000-0000-0000), or numeric (0000000000000000). | Write the ORCID in an accepted format. |
| Invalid ORCID checksum for: "{orcid}". Please verify the ORCID is correct. | Check the ORCID for a wrong digit. |

## Press setup and server

| Message | How to fix it |
|---------|---------------|
| There is no {genreName} genre. | Restore the default components in the press workflow settings. |
| There is no default author group in the {context} {contextPath}. | Create a role with the author permission level in the press. |
| The file "{filename}" could not be saved: {message}. | Check the permissions and free space of the files directory. |
| Unexpected error while importing this row: {message} | Read the message at the end. If it is not clear, report it with the row. |

[← Prev: Troubleshooting](troubleshooting.md) | [README](../README.md)
