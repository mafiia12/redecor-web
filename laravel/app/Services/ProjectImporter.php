<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ImportLog;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

/**
 * Projects from Excel, CSV or JSON. plan() writes nothing and reports every row. apply() makes a backup, creates
 * drafts only, and touches existing projects only when asked: then only the filled cells change.
 */
class ProjectImporter
{
    public const MAX_ROWS = 2000;

    /** Column => help text. There is no "published" column: an import never publishes. */
    public const COLUMNS = [
        'slug' => 'جزء الرابط، مثل villa-zamalek. لو فاضي يتعمل من الاسم الإنجليزي. بيه بنعرف المشروع الموجود.',
        'title_en' => 'اسم المشروع بالإنجليزي (إلزامي).',
        'title_ar' => 'اسم المشروع بالعربي.',
        'country' => 'إلزامي: eg أو qa أو sa.',
        'type' => 'إلزامي: residential, hospitality, retail, office, industrial, healthcare, public, education, landscape.',
        'categories' => 'أقسام الموقع، بفاصلة: commercial-retail, interior-design, administrative, hospitality. لو فاضي نختار من النوع.',
        'services' => 'الخدمات، بفاصلة: construction, fit-out, design-technical, project-management.',
        'city_en' => 'المدينة بالإنجليزي.', 'city_ar' => 'المدينة بالعربي.',
        'year' => 'سنة التسليم، 4 أرقام، لو مؤكدة.', 'area_m2' => 'المساحة بالمتر المربع، لو مؤكدة.',
        'stage' => 'concept أو ongoing أو completed، لو مؤكدة.',
        'client_name' => 'اسم العميل، بعد موافقته.',
        'tagline_en' => 'سطر تعريفي بالإنجليزي.', 'tagline_ar' => 'سطر تعريفي بالعربي.',
        'summary_en' => 'وصف قصير بالإنجليزي.', 'summary_ar' => 'وصف قصير بالعربي.',
        'scope_en' => 'نطاق العمل بالإنجليزي.', 'scope_ar' => 'نطاق العمل بالعربي.',
        'story_en' => 'قصة المشروع بالإنجليزي.', 'story_ar' => 'قصة المشروع بالعربي.',
        'details_en' => 'تفاصيل بالإنجليزي.', 'details_ar' => 'تفاصيل بالعربي.',
        'featured' => 'yes أو no. الأولوية لغلافه فوق في الرئيسية لو مفيش صورة متحددة ليها.',
        'sort_order' => 'رقم الترتيب، الأصغر أولًا.',
    ];

    private const TYPE_CATEGORY = [
        'retail' => 'commercial-retail', 'industrial' => 'commercial-retail', 'hospitality' => 'hospitality', 'residential' => 'interior-design',
    ];

    /** @return array<int, array<string, mixed>> row number => cells */
    public function read(string $path, string $name): array
    {
        $raw = file_get_contents($path);
        $first = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $raw));
        if (str_ends_with(strtolower($name), '.json') || in_array($first[0] ?? '', ['[', '{'], true)) {
            $data = json_decode($first, true);
            $items = is_array($data) ? ($data['projects'] ?? $data) : null;
            if (! is_array($items) || ! array_is_list($items)) {
                throw new RuntimeException(__('admin.import.bad_json'));
            }

            return collect($items)->filter(fn ($r) => is_array($r))->mapWithKeys(fn ($r, $i) => [$i + 1 => $r])->all();
        }
        $isXlsx = str_starts_with($raw, "PK\x03\x04");
        if (! $isXlsx && ! mb_check_encoding($raw, 'UTF-8')) {
            throw new RuntimeException(__('admin.import.bad_csv'));
        }
        try {
            $reader = IOFactory::createReader($isXlsx ? 'Xlsx' : 'Csv');
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
            $sheet = $book->getSheetByName('Projects') ?? $book->getSheet(0);
            $rows = $sheet->toArray(null, false, false, false);
        } catch (Throwable) {
            throw new RuntimeException(__('admin.import.bad_file'));
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $out = [];
        foreach ($rows as $i => $cells) {
            $row = [];
            foreach ($header as $c => $h) {
                if ($h !== '') {
                    $row[$h] = $cells[$c] ?? null;
                }
            }
            if (array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                $out[$i + 2] = $row;
            }
        }

        return $out;
    }

    /** @return array<int, array{row: int, slug: string, title: string, action: string, errors: string[], notes: string[], values: array}> */
    public function plan(array $rows, bool $update = false): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException(__('admin.import.too_many', ['n' => self::MAX_ROWS]));
        }
        $existing = Project::pluck('id', 'slug');
        $seen = [];
        $plan = [];
        foreach ($rows as $n => $raw) {
            $notes = $lists = [];
            $values = $this->clean($raw, $notes, $lists);
            $slug = (string) str($values['slug'] ?? $values['title_en'] ?? '')->slug()->limit(120, '');
            $known = $existing->has($slug);
            $errors = array_values($lists + $this->validate($values, $known));
            if ($slug !== '' && isset($seen[$slug])) {
                $errors[] = __('admin.import.same_row', ['row' => $seen[$slug]]);
            }
            $seen[$slug] ??= $n;
            $action = $errors ? 'error' : (! $known ? 'create' : ($update ? 'update' : 'skip'));
            if ($action === 'skip') {
                $notes[] = __('admin.import.exists');
            }
            $plan[] = ['row' => $n, 'slug' => $slug, 'title' => $values['title_en'] ?? '', 'action' => $action, 'errors' => $errors, 'notes' => $notes, 'values' => $values];
        }

        return $plan;
    }

    /** @return array{plan: array, backup: string} */
    public function apply(array $rows, bool $update, string $filename): array
    {
        $plan = $this->plan($rows, $update);
        $todo = array_filter($plan, fn ($r) => in_array($r['action'], ['create', 'update'], true));
        $backup = $todo ? basename(app(Backup::class)->database('before-import')) : '';

        DB::transaction(function () use ($todo, $plan, $filename, $backup) {
            $categories = Category::pluck('id', 'slug');
            $services = Service::pluck('id', 'slug');
            foreach ($todo as $r) {
                $values = $r['values'];
                $cats = $values['categories'] ?? null;
                $servs = $values['services'] ?? null;
                unset($values['slug'], $values['categories'], $values['services']);
                if ($r['action'] === 'create') {
                    $project = Project::create($values + ['slug' => $r['slug'], 'published' => false, 'sort_order' => (int) Project::max('sort_order') + 10]);
                    $cats ??= [self::TYPE_CATEGORY[$project->type] ?? 'administrative'];
                } else {
                    $project = Project::where('slug', $r['slug'])->firstOrFail();
                    $project->update($values);
                }
                $cats !== null && $project->categories()->sync($categories->only($cats)->values());
                $servs !== null && $project->services()->sync($services->only($servs)->values());
            }
            $count = array_count_values(array_column($plan, 'action'));
            ImportLog::create([
                'user_email' => auth()->user()?->email ?? 'system', 'kind' => 'projects', 'filename' => mb_substr($filename, 0, 255), 'backup_file' => $backup,
                'created' => $count['create'] ?? 0, 'updated' => $count['update'] ?? 0, 'skipped' => $count['skip'] ?? 0, 'errors' => $count['error'] ?? 0,
            ]);
            AuditLog::record('import', 'Project', ['file' => $filename] + $count);
        });

        return ['plan' => $plan, 'backup' => $backup];
    }

    /** Writes the empty template with its instructions to $target. It holds no sample rows that could be imported by mistake. */
    public function template(string $target = 'php://output'): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Projects');
        $lists = [
            'country' => config('redecor.countries'), 'type' => config('redecor.types'), 'stage' => config('redecor.stages'), 'featured' => ['yes', 'no'],
        ];
        foreach (array_keys(self::COLUMNS) as $i => $col) {
            $sheet->setCellValue([$i + 1, 1], $col)->getStyle([$i + 1, 1])->getFont()->setBold(true);
            $sheet->getColumnDimensionByColumn($i + 1)->setWidth(20);
            if (isset($lists[$col])) {
                $rule = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setFormula1('"'.implode(',', $lists[$col]).'"');
                $letter = $sheet->getCell([$i + 1, 1])->getColumn();
                $sheet->setDataValidation("{$letter}2:{$letter}".(self::MAX_ROWS + 1), $rule);
            }
        }
        $sheet->freezePane('A2');
        $help = $book->createSheet()->setTitle('Instructions')->setRightToLeft(true);
        $help->fromArray([['العمود', 'يتكتب فيه إيه']]);
        $help->fromArray(array_map(null, array_keys(self::COLUMNS), array_values(self::COLUMNS)), null, 'A2');
        $help->fromArray(array_map(fn ($l) => [$l], [
            'كل مشروع في صف واحد. الخانة اللي معلومتها مش مؤكدة سيبها فاضية.',
            'المشاريع الجديدة بتدخل مسودات دايمًا. النشر من لوحة التحكم بعد الموافقة.',
            'المشروع الموجود بيتساب زي ما هو، إلا لو علّمت على تحديث الموجود، وساعتها الخانات المليانة بس هي اللي بتتغير.',
            'احفظ الملف xlsx أو CSV UTF-8 عشان العربي يفضل سليم.',
        ]), null, 'A'.(count(self::COLUMNS) + 4));
        $help->getColumnDimension('A')->setWidth(18);
        $help->getColumnDimension('B')->setWidth(100);
        (new Xlsx($book))->save($target);
    }

    private function clean(array $raw, array &$notes, array &$errors): array
    {
        $unknown = array_diff(array_filter(array_keys($raw)), array_keys(self::COLUMNS));
        if ($unknown) {
            $notes[] = __('admin.import.ignored', ['columns' => implode(', ', array_slice($unknown, 0, 12))]);
        }
        $out = [];
        foreach (self::COLUMNS as $col => $_) {
            $v = $raw[$col] ?? null;
            if (is_array($v) ? $v === [] : trim((string) $v) === '') {
                continue;
            }
            if (is_array($v) && ! in_array($col, ['categories', 'services'], true)) {
                $errors[$col] = $col.': '.__('admin.import.list');

                continue;
            }
            $out[$col] = match ($col) {
                'categories', 'services' => is_array($v) ? array_values(array_map(fn ($x) => is_scalar($x) ? strtolower(trim((string) $x)) : '?', $v)) : array_values(array_filter(array_map(fn ($x) => strtolower(trim($x)), preg_split('/[,،;]/u', (string) $v)))),
                'featured' => is_bool($v) ? $v : (['1' => true, 'yes' => true, 'y' => true, 'true' => true, '0' => false, 'no' => false, 'n' => false, 'false' => false][strtolower(trim((string) $v))] ?? 'x'),
                'country', 'type', 'stage', 'slug' => strtolower(trim((string) $v)),
                'area_m2' => str_replace(',', '', trim((string) $v)),
                default => trim((string) $v),
            };
        }

        return $out;
    }

    private function validate(array $values, bool $partial): array
    {
        $need = $partial ? 'sometimes' : 'required';
        $rules = [
            'title_en' => [$need, 'string', 'max:200'], 'title_ar' => ['string', 'max:200'],
            'country' => [$need, 'in:'.implode(',', config('redecor.countries'))], 'type' => [$need, 'in:'.implode(',', config('redecor.types'))],
            'stage' => ['in:'.implode(',', config('redecor.stages'))], 'featured' => ['boolean'],
            'categories.*' => ['exists:categories,slug'], 'services.*' => ['exists:services,slug'],
            'city_en' => ['max:100'], 'city_ar' => ['max:100'], 'client_name' => ['max:200'],
            'year' => ['integer', 'between:1990,'.(now()->year + 5)], 'area_m2' => ['numeric', 'between:1,9999999'], 'sort_order' => ['integer', 'between:0,1000000'],
            'tagline_en' => ['max:300'], 'tagline_ar' => ['max:300'], 'scope_en' => ['max:300'], 'scope_ar' => ['max:300'],
            'summary_en' => ['max:1000'], 'summary_ar' => ['max:1000'], 'story_en' => ['max:6000'], 'story_ar' => ['max:6000'], 'details_en' => ['max:6000'], 'details_ar' => ['max:6000'],
        ];
        $check = Validator::make($values, $rules);

        return collect($check->errors()->messages())->map(fn ($m, $col) => $col.': '.$m[0])->all();
    }
}
