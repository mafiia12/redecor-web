<?php

namespace App\Filament\Resources\Documents\Pages;

use App\Filament\Resources\Documents\DocumentResource;
use App\Filament\Support\Ui;
use App\Models\SiteDocument;
use App\Services\AttachmentInspector;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageDocuments extends ManageRecords
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('رفع مستند')->visible(fn () => auth()->user()->canEdit())
                ->schema([
                    Select::make('slot')->label('المستند')->options(config('redecor.document_slots'))->default(array_key_first(config('redecor.document_slots')))->required()->selectablePlaceholder(false),
                    FileUpload::make('file')->label('ملف PDF')->storeFiles(false)->acceptedFileTypes(['application/pdf'])->maxSize($max = Ui::uploadLimit(config('redecor.document_max_kb')))->required()->helperText('حتى '.Ui::megabytes($max).'. الملف الجديد بيحل مكان القديم، وبيدخل غير منشور.'),
                ])
                ->action(function (array $data) {
                    $file = $data['file'];
                    [$type, $problem] = app(AttachmentInspector::class)->inspect($file->getRealPath());
                    if ($type !== 'pdf' || $problem !== null) {
                        Notification::make()->danger()->title('الملف ده مش PDF سليم.')->send();

                        return;
                    }
                    $name = bin2hex(random_bytes(20)).'.pdf';
                    Storage::disk('local')->putFileAs('documents', $file, $name);
                    SiteDocument::where('slot', $data['slot'])->first()?->delete();
                    SiteDocument::create(['slot' => $data['slot'], 'stored_name' => $name, 'filename' => mb_substr($file->getClientOriginalName(), 0, 160), 'size' => $file->getSize(), 'published' => false]);
                    Notification::make()->success()->title('اترفع. راجعه وبعدين انشره.')->send();
                }),
        ];
    }
}
