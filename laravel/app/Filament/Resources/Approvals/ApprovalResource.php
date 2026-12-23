<?php

namespace App\Filament\Resources\Approvals;

use App\Filament\Support\Ui;
use App\Models\Approval;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ApprovalResource extends Resource
{
    protected static ?string $model = Approval::class;

    protected static ?string $modelLabel = 'موافقة';

    protected static ?string $pluralModelLabel = 'سجل الموافقات';

    protected static string|\UnitEnum|null $navigationGroup = 'الشغل اليومي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([50, 100])
            ->description('السجل ده بيزيد بس. لتسجيل موافقة جديدة، افتح المشروع أو العميل، أو علّم على كذا واحد من القائمة واختار "تسجيل موافقة للمحدد".')
            ->emptyStateHeading('لا توجد موافقات مسجلة لحد دلوقتي')
            ->columns([
                TextColumn::make('created_at')->label('اتسجلت')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr'])->description(fn (Approval $r) => $r->recorded_by),
                TextColumn::make('subject')->label('على')->state(fn (Approval $r) => __("admin.{$r->subject_type}").': '.(($s = $r->subject()) ? ($s->title_en ?? $s->name) : '#'.$r->subject_id))->wrap(),
                TextColumn::make('approval_type')->label('النوع')->formatStateUsing(fn ($state) => __("admin.approval_type.{$state}"))->wrap(),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn ($state) => __("admin.permission.{$state}"))->color(fn ($state) => Ui::permissionColor($state)),
                TextColumn::make('approved_by_name')->label('مين وافق')->description(fn (Approval $r) => $r->approver_organization)->searchable(['approved_by_name', 'approver_organization']),
                TextColumn::make('evidence_note')->label('الدليل')->wrap(),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('على')->options(['project' => __('admin.project'), 'client' => __('admin.client')]),
                SelectFilter::make('status')->label('الحالة')->options(Ui::options('redecor.approval_statuses', 'admin.permission')),
            ])
            ->recordActions([
                Action::make('evidence')->label('الدليل')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (Approval $record) => $record->evidence_file && auth()->user()->canEdit())->url(fn (Approval $record) => route('filament.admin.files.evidence', $record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageApprovals::route('/')];
    }
}
