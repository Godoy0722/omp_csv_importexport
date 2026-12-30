# Troubleshooting

[← Prev: Dry Mode](dry-mode.md) | [README](../README.md) | [Next: Invalid Row Messages →](invalid-row-messages.md)

## Common Issues and Solutions

### File and Path Issues
1. **File Not Found**
   - Error: `Could not read file: "[file]". Error: "[error]".`
   - Solution:
     - Verify the file exists and the path is correct
     - Use absolute paths for reliability
     - For relative paths, they are resolved from the OMP root directory
     - Check file permissions (must be readable by the user running the CLI script)
     - Ensure the file is not empty

2. **Invalid Source Directory**
   - Error: `Invalid source dir: "[dir]".`
   - Solution:
     - Verify the directory exists and is accessible
     - Check for typos in the path
     - Ensure the user running the CLI command has read permissions

### CSV Format Issues
3. **Missing or Invalid Fields**
   - Error: `This row has [count] fields. [expected] fields are required.` or `The following required fields are empty: [fields].`
   - Solution:
     - Check that all columns are present in the CSV header, including the non-required ones. It's ok for the non-required columns to be empty as long as the header is present.
     - Run the CSV through the **Standardize CSV** tab (or `plugins/importexport/csv/tools/fixCsvColumns.php`) to put its columns in the expected order, add the missing ones and drop unknown ones. See [Standardizing a CSV](web-interface.md#standardizing-a-csv).
     - Ensure all rows have the same number of fields as the header (47 columns for monographs, 11 for users)
     - Verify there are no empty lines in the CSV file
     - Check for proper CSV escaping of fields containing commas or quotes
     - Some software may change the UTF encoding or interfere with the separators in the sample CSV, which may result in this error. Editing the CSV in Excel or Google Sheets seems to be less error-prone.

4. **Invalid Date Formats**
   - Error: `Invalid date format for [field]. Use YYYY-MM-DD (for example, 2024-01-15) or DD/MM/YYYY (for example, 15/01/2024).`
   - Solution:
     - Ensure `datePublished` is in YYYY-MM-DD or DD/MM/YYYY format
     - Verify dates are valid (e.g., no February 30)

### User Import Issues
5. **User Already Exists**
   - Error: `User already exists with username "[username]".`
   - Solution:
     - If the email already exists, the importer updates that user's profile data (name, affiliation, country, ORCID, etc.) instead of creating a duplicate account. See [Updating user data](csv-format.md#updating-user-data)
     - Username, password (`tempPassword`), and roles are not changed for existing users
     - To reset an existing user's password, use the OMP user management interface; CSV import cannot change passwords for existing accounts
     - Ensure usernames are unique when creating **new** users, or leave `username` empty to have one generated

   - Error: `Invalid email "[email]".`
   - Solution:
     - Write a complete email address, such as `homer@example.com`, without spaces

6. **Role Issues**
   - Error: `Role "[role]" does not match a user group in this Press's primary locale.`
   - Solution:
     - Verify role names exactly match those in the system (e.g., `Reader`, `Author`, `Press manager`)
     - Write them in the press's primary locale, even when the press has more than one language

7. **ORCID Issues**
   - Error: `Invalid ORCID format: "[orcid]".`
   - Solution:
     - Ensure the ORCID uses one of the accepted formats: full URL, dashed, or numeric
     - Check that the ORCID has exactly 16 digits (plus dashes or URL prefix)
     - Verify there are no extra spaces or characters

   - Error: `Invalid ORCID checksum for: "[orcid]".`
   - Solution:
     - The ORCID checksum validation failed, meaning the ORCID is malformed
     - Double-check the ORCID against the official ORCID record
     - Ensure you copied the complete ORCID without typos

### Monograph Import Issues
8. **Press or Locale Issues**
   - Error: `Unknown Press with path "[path]".` or `Unknown locale or locale not supported by this Press: "[locale]".`
   - Solution:
     - Verify the press path in the CSV matches exactly
     - Check that the specified locale is enabled in the press **submission** settings (not just UI locale)
     - Ensure the press exists and is accessible to the importing user

9. **File Validation Errors**
   - Error: `Missing submission file "[filename]" for this submission.` or `Cover image "[filename]" is missing or cannot be read.`
   - Solution:
     - Verify all referenced files exist in the specified location
     - Check file permissions and formats
     - Ensure cover images are in a supported format (GIF, JPG, PNG or WebP)
     - Verify the labels and views match the number of files

10. **Genre Issues**
    - Error: `There is no MANUSCRIPT genre.`
    - Solution:
      - Ensure the press has the default MANUSCRIPT genre configured
      - Check Settings → Workflow → Submission → Components

11. **Author and Metadata Issues**
    - Error: `There is no default author group in the Press [path].`
    - Solution:
      - Ensure the press has at least one default author user group configured
      - Verify author information follows the [required format](csv-format.md#authors-format)
      - Check that required author fields (given name) are provided

12. **Version Import Issues**
    - Error: `Version is required when versionIdentifier is provided.`
    - Solution:
      - Always provide the `version` field when using `versionIdentifier`
      - Use positive integers (1, 2, 3, ...) for version numbers

    - Error: `A row with identifier "[id]", version "[num]", and locale "[locale]" already exists in this import. Please check the row's version and locale combination.`
    - Solution:
      - Check for duplicate rows with the same versionIdentifier, version, and locale
      - Ensure each version+locale combination is unique
      - Remove duplicate entries from your CSV file

    - Error: `Version must be a positive integer greater than 0.`
    - Solution:
      - Ensure version numbers are positive integers
      - Don't use 0, negative numbers, or decimals

13. **Monograph status**
    - Error: `Unknown submission status. Use published, queued, or scheduled. Leave the cell empty to publish the submission.`
    - Solution:
      - Use `published`, `queued`, or `scheduled` in `submissionStatus`
      - Leave the cell empty to publish the monograph
      - `datePublished` is required for a published, queued, or scheduled monograph. On a queued or scheduled row that date is the date the monograph was submitted, and the monograph has no publication date
      - A view count on a queued or scheduled row is not an error. It is ignored and the row is still imported

14. **Funder Issues**
    - Error: `The Funding plugin is not installed or not enabled for this Press.`
    - Solution:
      - Install and enable the Funding plugin before importing rows with funder data
      - Or remove funder data from your CSV if the plugin is not needed

15. **References File Issues**
    - Error: `Invalid references file: "[filename]". Please verify the file exists and is readable.`
    - Solution:
      - Verify the references file exists in the same directory as the CSV file
      - Check file permissions (must be readable by the user running the import)
      - Ensure the filename is spelled correctly in the CSV

    - Error: `References file must have a .txt extension.`
    - Solution:
      - References files must be plain text with a `.txt` extension

### General Troubleshooting Tips
- Test with a small CSV file first
- Use **Data Validation** (`--dry-mode` on the command line) to validate before importing
- Ensure your CSV file is saved with UTF-8 encoding
- See [Invalid Row Messages](invalid-row-messages.md) for every reason a row can be rejected
- CLI: Always back up your database before running imports
- CLI: Check the OMP error log for detailed error messages
- CLI: On Linux systems, check file permissions with `ls -l` and adjust with `chmod` if needed
- CLI: For large imports, monitor server resources as the process may be memory-intensive
- Web interface: Ensure PHP `upload_max_filesize` and `post_max_size` are sufficient for your ZIP files

[← Prev: Dry Mode](dry-mode.md) | [README](../README.md) | [Next: Invalid Row Messages →](invalid-row-messages.md)
