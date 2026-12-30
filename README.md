# OMP CSV Import Plugin

This guide will help you use the CSV import plugin in OMP 3.4.X.

This plugin allows administrators to import users and monographs with their associated metadata in CSV format into OMP 3.4.X. This plugin supports both a web interface (GUI) and a command-line interface (CLI).

## Quick Start

### Web Interface

Navigate to **Tools → Import/Export → CSV Import Plugin**. In the **Import** tab, select the import type (Monographs or Users), upload your CSV file or a ZIP archive, optionally enable Data Validation mode, and click **Import**. If your CSV's columns don't match the plugin's, use the **Standardize CSV** tab first to download a copy with the right columns. See [Web Interface Usage](docs/web-interface.md) for details.

### CLI

Import users:

```bash
php8.1 tools/importExport.php CSVImportPlugin users [username] [pathToFolderWithCsvFiles] [--sendWelcomeEmail]
```

Import monographs:

```bash
php8.1 tools/importExport.php CSVImportPlugin monographs [username] [pathToFolderWithCsvFiles]
```

Standardize a CSV's columns:

```bash
php8.1 plugins/importexport/csv/tools/fixCsvColumns.php <monographs|users> <csvFile>
```

See [CLI Usage](docs/cli-usage.md) for parameter details and examples.

## Documentation

- [Web Interface Usage](docs/web-interface.md) — standardize and import via the OMP GUI
- [CLI Usage](docs/cli-usage.md) — standardize and import from the command line
- [CSV Format](docs/csv-format.md) — column reference for users and monographs CSVs
- [Multi-Locale Support](docs/multi-locale.md) — import monographs in multiple languages
- [Monograph Versions](docs/monograph-versions.md) — track revisions of the same monograph
- [Publication Formats](docs/publication-formats.md) — how files become formats for readers
- [Dry Mode](docs/dry-mode.md) — validate CSVs without persisting
- [Troubleshooting](docs/troubleshooting.md) — common errors and fixes
- [Invalid Row Messages](docs/invalid-row-messages.md) — every reason a row can be rejected, and how to fix it
