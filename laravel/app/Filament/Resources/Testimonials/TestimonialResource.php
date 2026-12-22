<?php

namespace App\Filament\Resources\Testimonials;

use App\Filament\Support\Ui;
use App\Models\Testimonial;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TestimonialResource extends Resource
{
    protected static ?string $model = Testimonial::class;

    protected static ?string $modelLabel = 'شهادة';

    protected static ?string $pluralModelLabel = 'آراء العملاء';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Ui::pair('quote', 'نص الشهادة', 1500, long: true),
            TextInput::make('author')->label('صاحب الشهادة')->required()->maxLength(120),
            TextInput::make('company')->label('الشركة')->maxLength(160)->dehydrateStateUsing(fn ($state) => (string) $state),
            Ui::pair('role', 'الوظيفة', 160),
            TextInput::make('approval_note')->label('دليل موافقة العميل')->maxLength(300)->dehydrateStateUsing(fn ($state) => (string) $state)->requiredIfAccepted('published')->columnSpanFull()
                ->validationMessages(['required_if_accepted' => __('admin.testimonial_needs_approval')]),
            Toggle::make('approved')->label('العميل وافق على النشر')->live(),
            Toggle::make('published')->label('منشورة على الموقع')->rule('exclude_unless:data.approved,true')->disabled(fn ($get) => ! $get('approved'))->dehydrated()->dehydrateStateUsing(fn ($state, $get) => $state && $get('approved')),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated(false)
            ->emptyStateHeading('لا توجد شهادات')->emptyStateDescription('ضيف بس اللي العميل كتبه ووافق على نشره.')
            ->columns([
                TextColumn::make('author')->label('الاسم')->description(fn (Testimonial $r) => $r->company)->weight('medium'),
                TextColumn::make('quote_ar')->label('النص')->limit(90)->wrap(),
                IconColumn::make('approved')->label('موافقة')->boolean()->alignCenter(),
                IconColumn::make('published')->label('منشورة')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make()->modalWidth('3xl'), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTestimonials::route('/')];
    }
}
