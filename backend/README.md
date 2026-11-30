# Advanced PDF — API (Laravel 12)

See the [root README](../README.md) for setup and [docs/API.md](../docs/API.md) for endpoints.

Key places:

- `config/tools.php`: tool catalogue (single source of truth for the UI)
- `config/pdf.php`: upload limits, plans, engine binaries
- `app/Pdf/`: engine adapters (`Engines/`), `EngineRegistry`, `ToolRegistry`
- `app/Actions/Documents/`: upload and purge
- `app/Jobs/InspectDocument.php`: page count, metadata, thumbnail
- `tests/Feature/`: auth, upload, access control, trash, signed links, folders, dashboard
