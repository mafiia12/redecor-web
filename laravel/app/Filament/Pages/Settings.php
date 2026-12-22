<?php

namespace App\Filament\Pages;

use App\Filament\Support\Ui;
use App\Mail\EnquiryDigest;
use App\Models\Enquiry;
use App\Models\Project;
use App\Models\ProjectImage;
use App\Models\Setting;
use App\Services\EnquiryMailer;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Throwable;

/** @property-read Schema $form */
class Settings extends Page
{
    protected static ?string $title = 'الإعدادات';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(collect(config('redecor.defaults'))->map(fn ($v, $k) => Setting::get($k))->all());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')->footer([
                Actions::make([Action::make('save')->label('حفظ')->submit('save')->keyBindings(['mod+s'])]),
            ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $social = fn (string $key, string $label, string $host) => TextInput::make("social.{$key}")->label($label)->url()->maxLength(300)->extraInputAttributes(['dir' => 'ltr'])->helperText('فاضي يعني الأيقونة مش هتظهر.')
            ->rule(fn () => function ($attribute, $value, $fail) use ($host) {
                if (filled($value) && ! preg_match('#^https://([a-z0-9-]+\.)*'.preg_quote($host, '#').'(/|$)#i', $value)) {
                    $fail("الرابط لازم يبدأ بـ https:// ويكون على {$host}");
                }
            });
        $photos = fn (string $kind) => fn (Get $get) => ProjectImage::with('image')->where('project_id', $get('home_pair.project'))->where('kind', $kind)->orderBy('sort_order')->get()
            ->mapWithKeys(fn (ProjectImage $p, int $i) => [$p->id => '<img src="'.e($p->image->url(480)).'" alt="" style="height:72px;display:inline-block;vertical-align:middle;margin-inline-end:10px"> '.e($p->alt_ar ?: 'صورة '.($i + 1))])->all();

        return $schema->statePath('data')->components([
            Section::make('التواصل')->columns(2)->schema([
                TextInput::make('whatsapp')->label('رقم WhatsApp')->required()->regex('/^[1-9]\d{9,14}$/')->validationMessages(['regex' => 'بالكود الدولي وأرقام بس، من غير + أو أصفار في الأول.'])->extraInputAttributes(['dir' => 'ltr'])->helperText('بيستخدمه الزرار العائم وصفحة التواصل. لو مكتوب رقم تاني للمكتب الأول، رقم المكتب هو اللي بيظهر.'),
            ]),
            Section::make('حسابات السوشيال')->columns(2)->schema([
                $social('behance', 'Behance', 'behance.net'), $social('linkedin', 'LinkedIn', 'linkedin.com'), $social('facebook', 'Facebook', 'facebook.com'), $social('instagram', 'Instagram', 'instagram.com'), $social('tiktok', 'TikTok', 'tiktok.com'),
            ]),
            Section::make('الصفحة الرئيسية')->columns(2)->schema([
                Toggle::make('show_clients_on_home')->label('اعرض صف العملاء في الرئيسية')->helperText('صفحة العملاء بتفضل موجودة في المنيو في الحالتين.'),
                Toggle::make('show_team')->label('اعرض فريق الإدارة في صفحة من نحن'),
                Toggle::make('show_stats')->label('اعرض الأرقام')->live(),
                Repeater::make('stats')->defaultItems(0)->label('الأرقام')->visible(fn (Get $get) => $get('show_stats'))->addActionLabel('إضافة رقم')->maxItems(4)->columnSpanFull()->columns(4)->reorderable()->schema([
                    TextInput::make('value')->label('الرقم')->required()->maxLength(12)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('label_ar')->label('عربي')->required()->maxLength(60),
                    TextInput::make('label_en')->label('English')->required()->maxLength(60)->extraInputAttributes(['dir' => 'ltr']),
                    Toggle::make('confirmed')->label('مؤكد من الإدارة')->inline(false)->helperText('غير المؤكد لا يظهر.'),
                ]),
            ]),
            Section::make('التصميم والتنفيذ جنب بعض')->description('المشروع اللي بيظهر في الرئيسية بصورتين: التصميم على الورق، والتنفيذ على الحقيقة.')->columns(2)->schema([
                Select::make('home_pair.project')->label('المشروع')->options(fn () => Project::whereHas('photos', fn ($q) => $q->where('kind', 'render'))->whereHas('photos', fn ($q) => $q->where('kind', 'executed'))->ordered()->pluck('title_ar', 'id'))->searchable()->live()->columnSpanFull(),
                Select::make('home_pair.render')->label('صورة التصميم')->options($photos('render'))->allowHtml()->native(false),
                Select::make('home_pair.executed')->label('صورة التنفيذ')->options($photos('executed'))->allowHtml()->native(false),
            ]),
            Section::make('أسئلة متكررة')->description('بتظهر في صفحة التواصل وفي نتائج جوجل. السؤال لازم يكون له إجابة بنفس اللغة عشان يظهر.')->collapsed()->schema([
                Repeater::make('faq')->defaultItems(0)->hiddenLabel()->addActionLabel('إضافة سؤال')->maxItems(12)->reorderable()->collapsible()->columns(2)->itemLabel(fn (array $state) => $state['q_ar'] ?? $state['q_en'] ?? null)->schema([
                    TextInput::make('q_ar')->label('السؤال')->maxLength(200),
                    TextInput::make('q_en')->label('Question')->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                    Textarea::make('a_ar')->label('الإجابة')->rows(3)->maxLength(1200),
                    Textarea::make('a_en')->label('Answer')->rows(3)->maxLength(1200)->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach (array_keys(config('redecor.defaults')) as $key) {
            if (array_key_exists($key, $data)) {
                $value = $data[$key];
                if ($key === 'home_pair') {
                    $value = array_map(fn ($v) => $v ? (int) $v : null, $value);
                }
                Setting::put($key, is_array($value) && array_is_list($value) ? array_values($value) : $value);
            }
        }
        Notification::make()->success()->title('اتحفظ.')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testMail')->label('ابعت إيميل تجريبي')->icon(Heroicon::OutlinedEnvelope)->color('gray')->requiresConfirmation()
                ->modalDescription(fn () => app(EnquiryMailer::class)->configured() ? 'هيتبعت إلى: '.implode('، ', config('redecor.notify_to')) : 'البريد غير مضبوط. اكتب بيانات SMTP وENQUIRY_NOTIFY_TO في ملف .env على السيرفر الأول.')
                ->action(function (EnquiryMailer $mailer) {
                    if (! $mailer->configured()) {
                        Notification::make()->warning()->title('البريد غير مضبوط في ملف .env.')->send();

                        return;
                    }
                    try {
                        Mail::raw("رسالة تجربة من لوحة تحكم الموقع.\n".config('app.url'), fn ($m) => $m->to(config('redecor.notify_to'))->subject('RE DECOR & MORE: تجربة البريد'));
                        Notification::make()->success()->title('اتبعت. راجع صندوق البريد وSpam.')->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title('السيرفر رفض الإرسال ('.class_basename($e).'). التفاصيل في storage/logs.')->persistent()->send();
                    }
                }),
            Action::make('digest')->label('معاينة الملخص اليومي')->icon(Heroicon::OutlinedNewspaper)->color('gray')->modalSubmitAction(false)->modalCancelActionLabel('إغلاق')->modalWidth('3xl')
                ->modalDescription(fn () => 'بيتبعت كل يوم الساعة '.config('redecor.digest_at').(config('redecor.digest_to') ? ' إلى '.implode('، ', config('redecor.digest_to')) : '، بعد كتابة ENQUIRY_DIGEST_TO في ملف .env').'. لو مفيش جديد ولا متأخر مش بيتبعت.')
                ->modalContent(fn () => new HtmlString('<iframe sandbox title="الملخص" style="width:100%;height:60vh;border:1px solid #ddd;background:#fff" srcdoc="'.e((new EnquiryDigest(
                    Enquiry::where('created_at', '>', now()->subDay())->where('status', '!=', 'spam')->orderByDesc('id')->get(), Enquiry::overdue()->with('assignee')->orderBy('next_follow_up')->get(),
                ))->render()).'"></iframe>')),
        ];
    }
}
