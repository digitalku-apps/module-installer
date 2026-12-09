# Module Installer

The installer for Digitalku apps: web (`/install`), an interactive CLI, and non-interactive (`--answers`).
Spec: `docs/spec/07-installer.md` in the monorepo.

- Step by step and resumable: progress in `storage/dk-install/state.json`; when done → `storage/installed.lock`.
- Before installation, every page is redirected to `/install`; after installation `/install` = 404.
- Steps: language + license agreement → server requirements → database → migration (step by step, AJAX) → SMTP (optional)
  → admin → 2FA → identity → theme → demo data → done.
- `DK_INSTALL_TOKEN` in `.env` → the web installer asks for the token first.
- Demo data is recorded in `dk_demo_records`; remove it through Settings → System → Demo or `php artisan dk:demo:remove`.

## CLI

```bash
php artisan dk:install                          # interactive, resumes from the last step
php artisan dk:install --answers=install.json   # non-interactive, JSON output
php artisan dk:install --answers=- < x.json     # same, answers from stdin (secrets never touch disk/argv)
php artisan dk:install --force --confirm-name="Nama Institusi"   # reinstall (DELETES all data)
php artisan dk:install:status
```

An example `install.json` (2FA is skipped in answers mode; set it up from the profile after signing in):

```json
{
  "locale": "id",
  "accept_license": true,
  "url": "https://kampus.example.ac.id",
  "database": {"driver": "mysql", "host": "127.0.0.1", "port": 3306, "database": "siakad", "username": "siakad", "password": "rahasia", "prefix": ""},
  "mail": {"host": "smtp.example.com", "port": 587, "encryption": "tls", "username": "", "password": "", "from_address": "noreply@example.ac.id", "from_name": "Siakad"},
  "admin": {"name": "Administrator", "username": "admin", "email": "admin@example.ac.id", "password": "GantiPassword!2026"},
  "identity": {"name": "Universitas Contoh", "address": "", "primary_color": "#4680ff", "timezone": "Asia/Jakarta"},
  "theme": "classic",
  "demo": false
}
```

`mail` may be removed (skipped). A failure halfway → fix the file and run again; finished steps are skipped.

## For other apps / modules

```php
use Digitalku\Modules\Installer\InstallerRegistry;

app(InstallerRegistry::class)->add(new TahunAkademikStep, after: 'identity'); // an extra step
app(InstallerRegistry::class)->demo(DemoSeeder::class);                        // a demo-data seeder
```

A step = a subclass of `Steps\Step` (`key`, `fields`, `rules`, `handle`); shared by web, CLI and answers.
The per-app answer keys are described by `index/schema/install.<app>.schema.json`.

## License
AGPL-3.0-only. See `LICENSE`.
