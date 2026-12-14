# smilecore/ui-generator

Generator panel admin Svelte 5 + Aurora UI. Package ini hanya membangun
`SmileCore\Smile\GenerationPlan`; penulisan berkas, `--dry-run`, konflik, `.bak`, dan
`bake.lock` ditangani `smilecore/smile` sehingga perilakunya identik dengan `bake`.

```bash
php smile make:admin --title="Admin Sekolah" --theme=aurora-dark
php smile make:dashboard
php smile bake crud Student --ui
```

- `src/UiGenerator.php` — `admin()`, `dashboard()`, `crud()`.
- `src/Stubs.php` — renderer stub dari `stubs/`.
- `stubs/admin/` — shell, dashboard, profil, pengaturan, notifikasi, view/controller/routes.
- `stubs/crud/` — list/form/detail, rute per resource, menu, route API admin.

Prasyarat: Auth terpasang. Build aset: `cd resources/js/admin && npm install && npm run build`.

Panduan lengkap, model keamanan, dan batasan: [`docs/ui-generator.md`](../../docs/ui-generator.md).
