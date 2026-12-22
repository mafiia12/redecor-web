<?php

use App\Http\Controllers\PanelFilesController;
use Illuminate\Support\Facades\Route;

// Inside the panel's own middleware: signed-in, active staff only. Names start with filament.admin.
Route::get('/preview', [PanelFilesController::class, 'preview'])->name('preview');
Route::get('/files/attachments/{attachment}', [PanelFilesController::class, 'attachment'])->name('files.attachment');
Route::get('/files/evidence/{approval}', [PanelFilesController::class, 'evidence'])->name('files.evidence');
Route::get('/files/documents/{document}', [PanelFilesController::class, 'document'])->name('files.document');
Route::get('/files/backups/{name}', [PanelFilesController::class, 'backup'])->name('files.backup');
Route::get('/export/enquiries.{format}', [PanelFilesController::class, 'enquiries'])->whereIn('format', ['csv', 'xlsx'])->name('export.enquiries');
Route::get('/export/readiness.{format}', [PanelFilesController::class, 'readiness'])->whereIn('format', ['csv', 'xlsx'])->name('export.readiness');
Route::get('/export/template.xlsx', [PanelFilesController::class, 'template'])->name('export.template');
Route::get('/export/photo-map.csv', [PanelFilesController::class, 'photoMap'])->name('export.photo-map');
