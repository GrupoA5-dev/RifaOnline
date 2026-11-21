<?php

namespace App\Filament\Organizer\Resources\Raffles\Pages;

use App\Filament\Organizer\Resources\Raffles\RaffleResource;
use App\Enums\RaffleStatus;
use App\Models\Organizer;
use App\Models\User;
use App\Models\Raffle;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Filament\Resources\Pages\ListRecords;

class ListRaffles extends ListRecords
{
    protected static string $resource = RaffleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createDraft')
                ->label('Criar rascunho')
                ->modalSubmitActionLabel('Salvar rascunho')
                ->visible(fn (): bool => $this->masterOrganizer() !== null)
                ->schema($this->draftFields())
                ->action(function (array $data): void {
                    $organizer = $this->masterOrganizer();
                    abort_unless($organizer, 403);

                    $organizer->raffles()->create([
                        'title' => $data['title'],
                        'slug' => Str::uuid()->toString(),
                        'total_numbers' => $data['total_numbers'],
                        'ticket_price' => $data['ticket_price'],
                        'status' => RaffleStatus::Draft,
                    ]);

                    Notification::make()->success()->title('Rascunho criado')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            Action::make('editDraft')
                ->label('Editar rascunho')
                ->modalSubmitActionLabel('Salvar alterações')
                ->visible(fn (Raffle $record): bool => $record->status === RaffleStatus::Draft
                    && $this->masterOrganizer()?->getKey() === $record->organizer_id)
                ->schema($this->draftFields())
                ->fillForm(fn (Raffle $record): array => [
                    'title' => $record->title,
                    'total_numbers' => $record->total_numbers,
                    'ticket_price' => str_replace('.', '', $record->ticket_price),
                ])
                ->action(function (Raffle $record, array $data): void {
                    DB::transaction(function () use ($record, $data): void {
                        $organizer = $this->masterOrganizer();
                        abort_unless($organizer, 403);

                        $draft = $organizer->raffles()->where('status', RaffleStatus::Draft)
                            ->lockForUpdate()->findOrFail($record->getKey());
                        $draft->update(Arr::only($data, ['title', 'total_numbers', 'ticket_price']));
                    });

                    Notification::make()->success()->title('Rascunho atualizado')->send();
                }),
        ]);
    }

    private function draftFields(): array
    {
        return [
            TextInput::make('title')->label('Nome da campanha')->required()->maxLength(160),
            TextInput::make('total_numbers')->label('Quantidade de números')
                ->required()->integer()->minValue(1)->maxValue(1000000),
            TextInput::make('ticket_price')->label('Preço por número')->prefix('R$')
                ->placeholder('1,00')->required()
                ->regex('/^(?!0+(?:[,.]0{1,2})?$)\d{1,7}(?:[,.]\d{1,2})?$/D'),
        ];
    }

    private function masterOrganizer(): ?Organizer
    {
        $tenant = Filament::getTenant();
        $user = Filament::auth()->user();
        if (! $tenant instanceof Organizer || ! $user instanceof User || ! $user->active) {
            return null;
        }

        return $user->organizers()->whereKey($tenant->getKey())
            ->where('organizers.status', 'active')->wherePivot('role', 'master')->first();
    }
}
