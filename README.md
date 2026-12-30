# OMP CSV Import Plugin

This plugin allows administrators to import users and monographs with their associated metadata in CSV format into OMP 3.5.X. This plugin supports both a web interface (GUI) and a command-line interface (CLI).

## Quick Start

### Web Interface

Navigate to **Tools → Import/Export → CSV Import Plugin**, select the import type (Monographs or Users), upload your CSV file or a ZIP archive, optionally enable Dry Mode, and click **Import**. See [Web Interface Usage](docs/web-interface.md) for details.

### CLI

Import users:

```bash
php tools/importExport.php CSVImportPlugin users [username] [pathToFolderWithCsvFiles] [--sendWelcomeEmail]
```

Import monographs:

```bash
php tools/importExport.php CSVImportPlugin monographs [username] [pathToFolderWithCsvFiles]
```

See [CLI Usage](docs/cli-usage.md) for parameter details and examples.

## Documentation

- [Web Interface Usage](docs/web-interface.md) — import via the OMP GUI
- [CLI Usage](docs/cli-usage.md) — import from the command line
- [CSV Format](docs/csv-format.md) — column reference for users and monographs CSVs
- [Multi-Locale Support](docs/multi-locale.md) — import monographs in multiple languages
- [Monograph Versions](docs/monograph-versions.md) — track revisions of the same monograph
- [Publication Formats](docs/publication-formats.md) — ONIX-compliant Publication Format defaults
- [Dry Mode](docs/dry-mode.md) — validate CSVs without persisting
- [Troubleshooting](docs/troubleshooting.md) — common errors and fixes
- [Invalid Row Messages](docs/invalid-row-messages.md) — every reason a row can be rejected, and how to fix it

## Important Notes

> - The user obtained through the username will be the same one assigned to the submission files. It's also recommended that a dedicated importUser is created for this purpose with the Author role so that it's separate from existing Press Manager and editor user accounts.
> - The last CLI attribute must be the path to the directory with the CSV files, and not the CSV file itself.
> - The CSV file and any referenced files (PDFs, images) must be readable by the user running the CLI script.
> - The script must be executed from the OMP installation directory
> - Ensure you have proper permissions to execute PHP scripts and access the files
