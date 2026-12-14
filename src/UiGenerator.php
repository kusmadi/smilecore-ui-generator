<?php

declare(strict_types=1);

namespace SmileCore\UiGenerator;

use SmileCore\Smile\Field;
use SmileCore\Smile\FieldSet;
use SmileCore\Smile\GenerationPlan;
use SmileCore\Support\Str;

/**
 * Builds generation plans for the admin panel (blueprint §46–§48).
 *
 * Nothing is written here: the CLI validates and writes the plan, so
 * `--dry-run`/`--force` behave exactly like `bake`.
 *
 * Generated UI talks only to `/admin/api/*` endpoints that are authenticated and
 * CSRF-protected; `/api/*` stays untouched so the stateless API contract of
 * PHASE 4 does not become the admin security boundary.
 */
final class UiGenerator
{
    private const THEMES = [
        'aurora' => 'system',
        'aurora-dark' => 'dark',
        'aurora-light' => 'light',
    ];

    public const AURORA_PATH = 'file:../../../vendor/smilecore/theme-aurora';

    private readonly Stubs $stubs;

    public function __construct(private readonly string $basePath, ?Stubs $stubs = null)
    {
        $this->stubs = $stubs ?? Stubs::default();
    }

    public function admin(string $title = 'Admin', string $theme = 'aurora', string $auroraPath = self::AURORA_PATH): GenerationPlan
    {
        $plan = new GenerationPlan();
        $this->addAdminFiles($plan, $title, $theme, $auroraPath);

        return $plan;
    }

    /**
     * Dashboard saja; bila shell admin belum ada, panel dasar ikut dibuat agar
     * hasilnya langsung dapat dijalankan.
     */
    public function dashboard(string $title = 'Dasbor'): GenerationPlan
    {
        $plan = new GenerationPlan();

        if (!$this->hasShell()) {
            $this->addAdminFiles($plan, 'Admin', 'aurora', self::AURORA_PATH);
            // addFile() mengganti entri dengan path yang sama: judul dari perintah menang.
            $this->addDashboardFiles($plan, $title);

            return $plan;
        }

        $this->addDashboardFiles($plan, $title);

        return $plan;
    }

    /**
     * CRUD UI untuk satu resource. Memerlukan controller/service/API hasil
     * `bake crud --api` — perintah CLI menambahkannya ke plan yang sama.
     */
    public function crud(FieldSet $fields, ?GenerationPlan $plan = null): GenerationPlan
    {
        $plan ??= new GenerationPlan();

        if (!$this->hasShell()) {
            $this->addAdminFiles($plan, 'Admin', 'aurora', self::AURORA_PATH);
        }

        $names = $this->names($fields);
        $model = $fields->model;
        $table = $fields->table;

        $plan->addFile(
            'resources/js/admin/src/pages/' . $model . 'List.svelte',
            $this->stubs->render('crud/list', $names),
        );
        $plan->addFile(
            'resources/js/admin/src/pages/' . $model . 'Form.svelte',
            $this->stubs->render('crud/form', $names),
        );
        $plan->addFile(
            'resources/js/admin/src/pages/' . $model . 'Detail.svelte',
            $this->stubs->render('crud/detail', $names),
        );
        $plan->addFile(
            'resources/js/admin/src/pages/' . $model . '.routes.ts',
            $this->stubs->render('crud/routes', $names),
        );
        $plan->addFile(
            'resources/js/admin/src/navigation/' . $table . '.ts',
            $this->stubs->render('crud/navigation', $names),
        );
        if ($this->hasRelations($fields)) {
            $plan->addFile(
                'app/Http/Api/V1/' . $model . 'OptionsController.php',
                $this->stubs->render('crud/options-controller', $names),
            );
        }

        if ($this->hasFiles($fields)) {
            $plan->addFile(
                'app/Http/Api/V1/' . $model . 'UploadController.php',
                $this->stubs->render('crud/upload-controller', $names),
            );
        }

        $plan->addFile(
            'routes/admin/' . $table . '.php',
            $this->stubs->render('crud/route-file', $names),
        );
        $plan->addArrayEntry('config/http.php', 'routes', 'routes/admin/' . $table . '.php');

        $plan->note(sprintf(
            'Buat permission %1$s.view, %1$s.create, %1$s.update, %1$s.delete lalu berikan ke role '
            . '(php smile make:permission %1$s.view && php smile role:grant Admin %1$s.view).',
            $table,
        ));
        if ($this->hasRelations($fields)) {
            $plan->note('Dropdown relasi memakai kolom `name` pada tabel tujuan; sesuaikan RELATIONS di app/Http/Api/V1/' . $model . 'OptionsController.php bila label berbeda.');
        }

        if ($this->hasFiles($fields)) {
            $plan->note('Upload memakai SmileCore\\Storage\\Upload; pastikan StorageServiceProvider terdaftar dan config/storage.php memiliki disk.');
        }

        $plan->note('Bangun ulang panel: cd resources/js/admin && npm install && npm run build');
        $plan->note('Otorisasi sebenarnya ada di middleware can:<permission> pada routes/admin/' . $table . '.php.');

        return $plan;
    }

    private function addAdminFiles(GenerationPlan $plan, string $title, string $theme, string $auroraPath): void
    {
        $values = [
            '{{TITLE}}' => $this->title($title),
            '{{THEME}}' => self::THEMES[$theme] ?? 'system',
            '{{AURORA_PATH}}' => $auroraPath,
            '{{ASSET_BASE}}' => '/assets/admin',
            '{{JS_DIR}}' => 'resources/js/admin',
            '{{PACKAGE_NAME}}' => 'smile-admin',
        ];

        $files = [
            'package.json' => 'admin/package',
            'vite.config.ts' => 'admin/vite-config',
            'tsconfig.json' => 'admin/tsconfig',
            'index.html' => 'admin/index',
            'README.md' => 'admin/readme',
            '.gitignore' => 'admin/gitignore',
            'src/main.ts' => 'admin/main',
            'src/app.css' => 'admin/app-css',
            'src/bootstrap.ts' => 'admin/bootstrap',
            'src/api.ts' => 'admin/api',
            'src/navigation.ts' => 'admin/navigation',
            'src/routing.ts' => 'admin/routing',
            'src/App.svelte' => 'admin/app',
            'src/pages/Dashboard.svelte' => 'admin/pages/dashboard',
            'src/pages/Profile.svelte' => 'admin/pages/profile',
            'src/pages/Settings.svelte' => 'admin/pages/settings',
            'src/pages/Notifications.svelte' => 'admin/pages/notifications',
            'src/pages/NotFound.svelte' => 'admin/pages/not-found',
        ];

        foreach ($files as $path => $stub) {
            $plan->addFile('resources/js/admin/' . $path, $this->stubs->render($stub, $values));
        }

        $plan->addFile('app/Controllers/AdminController.php', $this->stubs->render('admin/controller', $values));
        $plan->addFile('resources/views/admin.php', $this->stubs->render('admin/view', $values));
        $plan->addFile('routes/admin.php', $this->stubs->render('admin/routes', $values));
        $plan->addArrayEntry('config/http.php', 'routes', 'routes/admin.php');

        $this->addDashboardFiles($plan, 'Dasbor');

        $plan->note('Panel admin membutuhkan Auth terpasang (php smile auth:install).');
        $plan->note('Bangun aset: cd resources/js/admin && npm install && npm run build');
        $plan->note('Buka /admin setelah login. Tidak ada Node yang dibutuhkan di server produksi.');
    }

    private function addDashboardFiles(GenerationPlan $plan, string $title): void
    {
        $values = ['{{TITLE}}' => $this->title($title)];

        $plan->addFile(
            'app/Http/Api/V1/DashboardController.php',
            $this->stubs->render('admin/dashboard-controller', $values),
        );

        // optional: konfigurasi milik developer tidak pernah ditimpa
        $plan->addFile(
            'config/dashboard.php',
            $this->stubs->render('admin/dashboard-config', $values),
            true,
        );
    }

    private function hasShell(): bool
    {
        return is_file($this->basePath . '/resources/js/admin/src/App.svelte');
    }

    private function title(string $title): string
    {
        $title = trim(strip_tags($title));

        if ($title === '') {
            $title = 'Admin';
        }

        return mb_substr($title, 0, 60);
    }

    /**
     * @return array<string, string>
     */
    private function names(FieldSet $fields): array
    {
        $model = $fields->model;
        $table = $fields->table;

        $names = [
            '{{MODEL}}' => $model,
            '{{TABLE}}' => $table,
            '{{ROUTE}}' => str_replace('_', '-', $table),
            '{{ROUTE_NAME}}' => $table,
            '{{PRIMARY}}' => $fields->primaryKey,
            '{{LABEL}}' => ucwords(str_replace('_', ' ', Str::snake($model))),
            '{{LABEL_PLURAL}}' => ucwords(str_replace('_', ' ', $table)),
            '{{COLUMNS}}' => $this->columns($fields),
            '{{FORM_STATE}}' => $this->formState($fields),
            '{{FORM_ASSIGN}}' => $this->formAssign($fields),
            '{{FORM_FIELDS}}' => $this->formFields($fields),
            '{{DETAIL_ROWS}}' => $this->detailRows($fields),
            '{{RELATIONS}}' => $this->relations($fields),
            '{{AURORA_EXTRA_IMPORTS}}' => $this->hasFiles($fields) ? ', FileUpload' : '',
            '{{EXTRA_IMPORTS}}' => $this->hasFiles($fields) ? "  import { readBootstrap } from '../bootstrap';" : '',
            '{{HELPERS}}' => $this->formHelpers($fields),
            '{{LOAD_OPTIONS}}' => $this->hasRelations($fields) ? "\n    void loadOptions();" : '',
            '{{SUBMIT_BODY}}' => $this->submitBody($fields),
            '{{UPLOADING_OR}}' => $this->hasFiles($fields) ? ' || uploading' : '',
            '{{RELATION_ALERT}}' => $this->hasRelations($fields)
                ? "\n    {#if relationsError}\n      <Alert tone=\"warning\" title=\"Pilihan relasi tidak lengkap\">{relationsError}</Alert>\n    {/if}"
                : '',
        ];

        $names['{{OPTION_ROUTE}}'] = $this->hasRelations($fields) ? $this->optionRoute($names) : '';
        $names['{{UPLOAD_ROUTE}}'] = $this->hasFiles($fields) ? $this->uploadRoute($names) : '';

        return $names;
    }

    private function hasRelations(FieldSet $fields): bool
    {
        foreach ($fields->fields as $field) {
            if ($field->relationTable() !== null) {
                return true;
            }
        }

        return false;
    }

    private function hasFiles(FieldSet $fields): bool
    {
        foreach ($fields->fields as $field) {
            if ($field->type === 'file') {
                return true;
            }
        }

        return false;
    }

    private function hasRichText(FieldSet $fields): bool
    {
        foreach ($fields->fields as $field) {
            if ($field->type === 'richText') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Field>
     */
    private function jsonFields(FieldSet $fields): array
    {
        return array_values(array_filter(
            $fields->fields,
            static fn (Field $field): bool => $field->type === 'json',
        ));
    }

    private function relations(FieldSet $fields): string
    {
        $lines = [];

        foreach ($fields->fields as $field) {
            $table = $field->relationTable();

            if ($table === null) {
                continue;
            }

            $lines[] = sprintf("        '%s' => ['table' => '%s', 'label' => 'name'],", $field->name, $table);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $names
     */
    private function optionRoute(array $names): string
    {
        return sprintf(
            "\n    \$router->get('/admin/api/%s/options/{field}', [\\App\\Http\\Api\\V1\\%sOptionsController::class, '__invoke'])\n"
            . "        ->where('field', '[a-z][a-z0-9_]*')\n"
            . "        ->name('admin.api.%s.options')\n"
            . "        ->middleware(Authenticate::class, 'can:%s.view');",
            $names['{{ROUTE}}'],
            $names['{{MODEL}}'],
            $names['{{ROUTE_NAME}}'],
            $names['{{TABLE}}'],
        );
    }

    /**
     * @param array<string, string> $names
     */
    private function uploadRoute(array $names): string
    {
        return sprintf(
            "\n    \$router->post('/admin/api/%s/upload', [\\App\\Http\\Api\\V1\\%sUploadController::class, '__invoke'])\n"
            . "        ->name('admin.api.%s.upload')\n"
            . "        ->middleware(Authenticate::class, 'can:%s.create');",
            $names['{{ROUTE}}'],
            $names['{{MODEL}}'],
            $names['{{ROUTE_NAME}}'],
            $names['{{TABLE}}'],
        );
    }

    private function formHelpers(FieldSet $fields): string
    {
        $blocks = [];

        if ($this->hasRelations($fields)) {
            $fieldsList = [];

            foreach ($fields->fields as $field) {
                if ($field->relationTable() !== null) {
                    $fieldsList[] = "'" . $this->js($field->name) . "'";
                }
            }

            $blocks[] = <<<TS
  interface RelationOption {
    value: string;
    label: string;
  }

  let relations = \$state<Record<string, RelationOption[]>>({});
  let relationsError = \$state<string | null>(null);

  async function loadOptions(): Promise<void> {
    try {
      const entries = await Promise.all(
        [{$this->commaJoin($fieldsList)}].map(async (field: string) => {
          const response = await api<{ data: RelationOption[] }>(`\${base}/options/\${field}`);
          return [field, response.data] as const;
        }),
      );

      relations = Object.fromEntries(entries) as Record<string, RelationOption[]>;
    } catch (exception) {
      relationsError = exception instanceof ApiError ? exception.message : 'Pilihan relasi gagal dimuat.';
    }
  }
TS;
        }

        if ($this->jsonFields($fields) !== []) {
            $blocks[] = <<<'TS'
  let jsonErrors = $state<Record<string, string>>({});

  function formatJson(field: string): void {
    const values = form as unknown as Record<string, string>;
    const raw = String(values[field] ?? '').trim();

    if (raw === '') {
      jsonErrors = { ...jsonErrors, [field]: '' };
      return;
    }

    try {
      values[field] = JSON.stringify(JSON.parse(raw), null, 2);
      jsonErrors = { ...jsonErrors, [field]: '' };
    } catch {
      jsonErrors = { ...jsonErrors, [field]: 'JSON tidak valid: periksa tanda kutip, koma, dan kurung.' };
    }
  }
TS;
        }

        if ($this->hasFiles($fields)) {
            $blocks[] = <<<'TS'
  let uploading = $state(false);

  async function uploadField(field: string, files: File[]): Promise<void> {
    const file = files[0];

    if (file === undefined) {
      return;
    }

    uploading = true;

    try {
      const { csrf } = readBootstrap();
      const data = new FormData();
      data.append('file', file);

      const response = await fetch(`${base}/upload`, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      });
      const payload = (await response.json().catch(() => null)) as { message?: string; data?: { path?: string } } | null;
      const path = payload?.data?.path;

      if (!response.ok || path === undefined) {
        throw new Error(payload?.message ?? 'Unggahan gagal.');
      }

      (form as unknown as Record<string, string>)[field] = path;
      toasts.success('Berkas diunggah', file.name);
    } catch (exception) {
      toasts.error('Gagal mengunggah', exception instanceof Error ? exception.message : 'Terjadi kesalahan.');
    } finally {
      uploading = false;
    }
  }
TS;
        }

        if ($this->hasRichText($fields)) {
            $blocks[] = <<<'TS'
  function markdown(field: string, before: string, after = before): void {
    const textarea = document.getElementById(`field-${field}`) as HTMLTextAreaElement | null;

    if (textarea === null) {
      return;
    }

    const value = textarea.value;
    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const selected = value.slice(start, end) || 'teks';
    const next = value.slice(0, start) + before + selected + after + value.slice(end);

    (form as unknown as Record<string, string>)[field] = next;
    textarea.focus();

    const cursor = start + before.length + selected.length;
    requestAnimationFrame(() => textarea.setSelectionRange(cursor, cursor));
  }
TS;
        }

        return $blocks === [] ? '' : "\n\n" . implode("\n\n", $blocks);
    }

    private function submitBody(FieldSet $fields): string
    {
        $jsonFields = $this->jsonFields($fields);

        if ($jsonFields === []) {
            return '      const body = JSON.stringify(form);';
        }

        $lines = ['      const payload: Record<string, unknown> = { ...form };'];

        foreach ($jsonFields as $field) {
            $name = $field->name;
            $variable = 'raw' . ucfirst($name);

            $lines[] = sprintf('      const %s = String(form[%s] ?? \'\').trim();', $variable, $this->quote($name));
            $lines[] = '';
            $lines[] = sprintf('      if (%s !== \'\') {', $variable);
            $lines[] = '        try {';
            $lines[] = sprintf('          payload[%s] = JSON.parse(%s);', $this->quote($name), $variable);
            $lines[] = '        } catch {';
            $lines[] = sprintf(
                "          jsonErrors = { ...jsonErrors, %s: 'JSON tidak valid: periksa tanda kutip, koma, dan kurung.' };",
                $name,
            );
            $lines[] = '          saving = false;';
            $lines[] = '          return;';
            $lines[] = '        }';
            $lines[] = '      }';
            $lines[] = '';
        }

        $lines[] = '      const body = JSON.stringify(payload);';

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $values
     */
    private function commaJoin(array $values): string
    {
        return implode(', ', $values);
    }

    private function columns(FieldSet $fields): string
    {
        $lines = [];

        foreach ($fields->fields as $field) {
            if ($field->name === $fields->primaryKey) {
                continue;
            }

            $parts = [
                'key: ' . $this->quote($field->name),
                'header: ' . $this->quote($field->label()),
            ];

            if (in_array($field->name, $fields->sortableColumns(), true)) {
                $parts[] = 'sortable: true';
            }

            if ($field->isNumeric()) {
                $parts[] = "align: 'right'";
            }

            if ($field->type === 'boolean') {
                $parts[] = sprintf("badge: (row) => (row['%s'] ? 'success' : 'neutral')", $field->name);
            } elseif ($field->type === 'enum' && $field->values !== []) {
                $parts[] = sprintf("badge: (row) => (row['%s'] ? 'accent' : 'neutral')", $field->name);
            } elseif ($field->type === 'json') {
                $parts[] = sprintf(
                    'format: (row) => (row[\'%1$s\'] === null || row[\'%1$s\'] === undefined ? \'\' : JSON.stringify(row[\'%1$s\']))',
                    $field->name,
                );
            }

            $lines[] = '    { ' . implode(', ', $parts) . ' },';
        }

        return implode("\n", $lines);
    }

    private function formState(FieldSet $fields): string
    {
        $lines = [];

        foreach ($fields->fields as $field) {
            if ($field->name === $fields->primaryKey) {
                continue;
            }

            $lines[] = sprintf('    %s: %s,', $this->quote($field->name), $this->defaultValue($field));
        }

        return implode("\n", $lines);
    }

    private function formAssign(FieldSet $fields): string
    {
        $lines = [];

        foreach ($fields->fields as $field) {
            if ($field->name === $fields->primaryKey) {
                continue;
            }

            $name = $this->quote($field->name);

            $lines[] = match (true) {
                $field->type === 'boolean' => sprintf("      form[%s] = Boolean(row[%s]);", $name, $name),
                $field->type === 'json' => sprintf(
                    "      form[%s] = typeof row[%s] === 'string' ? row[%s] : row[%s] === undefined || row[%s] === null ? '' : JSON.stringify(row[%s], null, 2);",
                    $name,
                    $name,
                    $name,
                    $name,
                    $name,
                    $name,
                ),
                $field->isRelation() => sprintf(
                    "      form[%s] = row[%s] === undefined || row[%s] === null ? '' : String(row[%s]);",
                    $name,
                    $name,
                    $name,
                    $name,
                ),
                $field->isNumeric() => sprintf("      form[%s] = Number(row[%s] ?? 0);", $name, $name),
                default => sprintf(
                    "      form[%s] = row[%s] === undefined || row[%s] === null ? '' : String(row[%s]);",
                    $name,
                    $name,
                    $name,
                    $name,
                ),
            };
        }

        return implode("\n", $lines);
    }

    private function formFields(FieldSet $fields): string
    {
        $blocks = [];

        foreach ($fields->fields as $field) {
            if ($field->name === $fields->primaryKey) {
                continue;
            }

            $blocks[] = $this->formField($field);
        }

        return implode("\n\n", $blocks);
    }

    private function formField(Field $field): string
    {
        $name = $field->name;
        $id = 'field-' . $name;
        $label = $this->html($field->label());
        $required = $field->required ? ' required' : '';
        $error = sprintf("error={errors['%s']?.[0]}", $name);
        $binding = sprintf("form['%s']", $name);

        if ($field->type === 'boolean') {
            return sprintf(
                '      <Switch bind:checked={%s} label="%s" />',
                $binding,
                $label,
            );
        }

        if ($field->isRelation()) {
            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s %s>\n"
                . "        <Select id=\"%s\" bind:value={%s} placeholder=\"—\" options={relations['%s'] ?? []} />\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $error,
                $id,
                $binding,
                $this->js($field->name),
            );
        }

        if ($field->type === 'file') {
            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s %s hint=\"Unggah berkas; path hasil unggahan disimpan di kolom ini.\">\n"
                . "        <FileUpload id=\"%s\" label=\"Pilih berkas\" onchange={(files) => uploadField('%s', files)} />\n"
                . "        {#if %s}<p class=\"sc-field__hint\">Tersimpan: {%s}</p>{/if}\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $error,
                $id,
                $this->js($field->name),
                $binding,
                $binding,
            );
        }

        if ($field->type === 'richText') {
            $jsName = $this->js($field->name);
            $buttons = [
                sprintf('            <Button type="button" variant="secondary" size="sm" ariaLabel="Tebal" onclick={() => markdown(\'%s\', \'**\')}>B</Button>', $jsName),
                sprintf('            <Button type="button" variant="secondary" size="sm" ariaLabel="Miring" onclick={() => markdown(\'%s\', \'_\')}>I</Button>', $jsName),
                sprintf('            <Button type="button" variant="secondary" size="sm" ariaLabel="Judul" onclick={() => markdown(\'%s\', \'\\n## \', \'\')}>H2</Button>', $jsName),
                sprintf('            <Button type="button" variant="secondary" size="sm" ariaLabel="Daftar" onclick={() => markdown(\'%s\', \'* \', \'\')}>• Daftar</Button>', $jsName),
                sprintf('            <Button type="button" variant="secondary" size="sm" ariaLabel="Tautan" onclick={() => markdown(\'%s\', \'[teks](\', \')\')}>Tautan</Button>', $jsName),
            ];

            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s %s hint=\"Markdown: **tebal**, _miring_, ## judul, * daftar, [teks](tautan).\">\n"
                . "        <div style=\"display:flex;flex-direction:column;gap:.4rem\">\n"
                . "          <div style=\"display:flex;flex-wrap:wrap;gap:.25rem\" role=\"toolbar\" aria-label=\"Format teks\">\n%s\n          </div>\n"
                . "          <Textarea id=\"%s\" bind:value={%s} rows={8}%s />\n"
                . "        </div>\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $error,
                implode("\n", $buttons),
                $id,
                $binding,
                $required,
            );
        }

        if ($field->type === 'json') {
            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s error={jsonErrors['%s'] ?? errors['%s']?.[0]} hint=\"Objek atau array JSON; tombol Rapikan memformat ulang.\">\n"
                . "        <div style=\"display:flex;flex-direction:column;gap:.4rem\">\n"
                . "          <Textarea id=\"%s\" bind:value={%s} rows={6} />\n"
                . "          <div style=\"display:flex;justify-content:flex-end\">\n"
                . "            <Button type=\"button\" variant=\"ghost\" size=\"sm\" onclick={() => formatJson('%s')}>Rapikan</Button>\n"
                . "          </div>\n"
                . "        </div>\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $this->js($field->name),
                $this->js($field->name),
                $id,
                $binding,
                $this->js($field->name),
            );
        }

        if ($field->inputType() === 'select') {
            $options = [];

            foreach ($field->values as $value) {
                $options[] = sprintf(
                    "            { value: '%s', label: '%s' },",
                    $this->js($value),
                    $this->js($value),
                );
            }

            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s %s>\n"
                . "        <Select id=\"%s\" bind:value={%s} placeholder=\"—\" options={[\n%s\n        ]} />\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $error,
                $id,
                $binding,
                implode("\n", $options),
            );
        }

        if ($field->inputType() === 'textarea') {
            $attributes = $field->length !== null ? sprintf(' maxlength={%d}', $field->length) : '';

            return sprintf(
                "      <FormField label=\"%s\" forId=\"%s\"%s %s>\n"
                . "        <Textarea id=\"%s\" bind:value={%s}%s />\n"
                . '      </FormField>',
                $label,
                $id,
                $required,
                $error,
                $id,
                $binding,
                $attributes,
            );
        }

        $type = $this->inputType($field);
        $attributes = '';

        if ($field->isNumeric()) {
            $attributes .= $field->type === 'decimal' ? ' step="0.01"' : ' step="1"';
        }

        if ($field->length !== null && $field->type === 'string') {
            $attributes .= sprintf(' maxlength={%d}', $field->length);
        }

        return sprintf(
            "      <FormField label=\"%s\" forId=\"%s\"%s %s>\n"
            . "        <Input id=\"%s\" type=\"%s\" bind:value={%s}%s />\n"
            . '      </FormField>',
            $label,
            $id,
            $required,
            $error,
            $id,
            $type,
            $binding,
            $attributes,
        );
    }

    private function detailRows(FieldSet $fields): string
    {
        $rows = [$this->detailRow($fields->primaryKey, 'ID')];

        foreach ($fields->fields as $field) {
            if ($field->name === $fields->primaryKey) {
                continue;
            }

            $rows[] = $this->detailRow(
                $field->name,
                $field->label(),
                $field->type === 'boolean',
                $field->type === 'json',
            );
        }

        return implode("\n", $rows);
    }

    private function detailRow(string $name, string $label, bool $boolean = false, bool $json = false): string
    {
        $value = $boolean
            ? sprintf("{row['%s'] ? 'Ya' : 'Tidak'}", $name)
            : ($json
                ? sprintf("{row['%s'] === null || row['%s'] === undefined ? '—' : JSON.stringify(row['%s'], null, 2)}", $name, $name, $name)
                : sprintf("{row['%s'] === null || row['%s'] === undefined ? '—' : String(row['%s'])}", $name, $name, $name));

        return sprintf(
            "      <dt class=\"sc-field__hint\">%s</dt>\n      <dd style=\"margin:0\">%s</dd>",
            $this->html($label),
            $value,
        );
    }

    private function defaultValue(Field $field): string
    {
        return match ($field->type) {
            'boolean' => 'false',
            'integer', 'bigInteger', 'decimal' => '0',
            'foreignId' => "''",
            'enum' => $field->values === [] ? "''" : $this->quote($field->values[0]),
            default => "''",
        };
    }

    private function inputType(Field $field): string
    {
        return match (true) {
            $field->isNumeric() => 'number',
            $field->type === 'date' => 'date',
            in_array($field->type, ['dateTime', 'timestamp'], true) => 'datetime-local',
            str_contains($field->name, 'email') => 'email',
            default => 'text',
        };
    }

    private function quote(string $value): string
    {
        return "'" . $this->js($value) . "'";
    }

    private function js(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    private function html(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
