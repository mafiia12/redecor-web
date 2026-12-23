<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Support\Ui;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/** A page that first shows what a file would do, and only then does it. */
trait ChecksThenApplies
{
    public ?array $data = [];

    /** @var array<int, array{name: string, target: string, action: string, notes: string[]}>|null */
    public ?array $plan = null;

    public bool $done = false;

    abstract protected function work(array $data, bool $apply): array;

    public static function canAccess(): bool
    {
        return auth()->user()?->canEdit() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('check')->footer([
                Actions::make([
                    Action::make('check')->label('راجع الملف')->submit('check')->color(fn () => $this->plan ? 'gray' : 'primary'),
                    Action::make('apply')->label(fn () => 'نفّذ ('.$this->changes().')')->visible(fn () => ! $this->done && $this->changes() > 0)
                        ->requiresConfirmation()->modalDescription('بناخد نسخة احتياطية من قاعدة البيانات الأول، وبعدين ننفذ.')->action(fn () => $this->run(true)),
                ])->key('steps'),
            ]),
            View::make('filament.plan')->visible(fn () => $this->plan !== null),
        ]);
    }

    public function check(): void
    {
        $this->run(false);
    }

    private function run(bool $apply): void
    {
        $data = $this->form->getState();
        $this->done = false;
        Ui::attempt(function () use ($data, $apply) {
            $this->plan = $this->work($data, $apply);
            $this->done = $apply;
        }, $apply ? 'اتنفذ. راجع النتيجة تحت.' : 'راجع الجدول، ولسه مفيش حاجة اتغيرت.');
    }

    private function changes(): int
    {
        return count(array_filter($this->plan ?? [], fn ($r) => in_array($r['action'], ['create', 'update'], true)));
    }
}
