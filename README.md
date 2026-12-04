# Module Installer

Installer untuk app Digitalku: web (`/install`), CLI interaktif, dan non-interaktif (`--answers`).
Spec: `docs/spec/07-installer.md` di monorepo.

- Bertahap & bisa dilanjutkan: progres di `storage/dk-install/state.json`; selesai → `storage/installed.lock`.
- Sebelum terpasang, semua halaman diarahkan ke `/install`; setelah terpasang `/install` = 404.
- Langkah: bahasa + setuju lisensi → syarat server → database → migrasi (bertahap, AJAX) → SMTP (opsional)
  → admin → 2FA → identitas → theme → data demo → selesai.
- `DK_INSTALL_TOKEN` di `.env` → installer web minta token dulu.
- Data demo dicatat di `dk_demo_records`; hapus lewat Pengaturan → Sistem → Demo atau `php artisan dk:demo:remove`.

## CLI

```bash
php artisan dk:install                          # interaktif, melanjutkan dari langkah terakhir
php artisan dk:install --answers=install.json   # non-interaktif, output JSON
php artisan dk:install --force --confirm-name="Nama Institusi"   # pasang ulang (HAPUS semua data)
php artisan dk:install:status
```

Contoh `install.json` (2FA dilewati di mode answers; atur dari profil setelah login):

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

`mail` boleh dihapus (dilewati). Gagal di tengah → perbaiki file, jalankan lagi; langkah yang sudah selesai dilewati.

## Untuk app / modul lain

```php
use Digitalku\Modules\Installer\InstallerRegistry;

app(InstallerRegistry::class)->add(new TahunAkademikStep, after: 'identity'); // langkah tambahan
app(InstallerRegistry::class)->demo(DemoSeeder::class);                        // seeder data demo
```

Langkah = turunan `Steps\Step` (`key`, `fields`, `rules`, `handle`); dipakai bersama oleh web, CLI, dan answers.

## Lisensi
AGPL-3.0-only + syarat atribusi Pasal 7(b). Lihat `LICENSE`.
