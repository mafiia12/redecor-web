<?php

namespace App\Filament\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\Approval;
use App\Models\Client;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalsRelationManager extends RelationManager
{
    protected static string $relationship = 'approvals';

    protected static ?string $title = 'سجل الموافقات';

    public function table(Table $table): Table
    {
        $subject = $this->getOwnerRecord() instanceof Client ? 'client' : 'project';

        return $table->defaultSort('id', 'desc')->paginated(false)
            ->emptyStateHeading('لا توجد موافقات مسجلة')->emptyStateDescription('من غير موافقة مسجلة، العنصر ده مش هيظهر للزوار.')
            ->columns([
                TextColumn::make('approval_type')->label('النوع')->formatStateUsing(fn ($state) => __("admin.approval_type.{$state}")),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn ($state) => __("admin.permission.{$state}"))->color(fn ($state) => Ui::permissionColor($state)),
                TextColumn::make('approved_by_name')->label('مين وافق')->description(fn (Approval $r) => $r->approver_organization),
                TextColumn::make('approval_date')->label('تاريخها')->date('Y-m-d'),
                TextColumn::make('evidence_note')->label('الدليل')->wrap(),
                TextColumn::make('recorded_by')->label('سجّلها')->description(fn (Approval $r) => $r->created_at?->format('Y-m-d H:i')),
            ])
            ->headerActions([
                Action::make('record')->label('تسجيل موافقة')->icon(Heroicon::OutlinedClipboardDocumentCheck)->visible(fn () => auth()->user()->canEdit())
                    ->schema(Ui::approvalFields($subject))
                    ->action(function (array $data) {
                        Ui::attempt(fn () => Ui::recordApproval($this->getOwnerRecord()->fresh(), $data), 'اتسجلت.');
                        $this->dispatch('$refresh');
                    }),
            ])
            ->recordActions([
                Action::make('evidence')->label('ملف الدليل')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (Approval $r) => $r->evidence_file && auth()->user()->canEdit())->url(fn (Approval $r) => route('filament.admin.files.evidence', $r)),
            ]);
    }
}
