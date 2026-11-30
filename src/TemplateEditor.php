<?php

namespace ApiMedia\Templates;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

final class TemplateEditor extends Group
{
    private const string STATE = 'templateEditor';

    protected function setUp(): void
    {
        parent::setUp();

        $this->statePath(self::STATE)
            ->columnSpanFull()
            ->schema(fn (): array => $this->editorSchema())
            ->mutateDehydratedStateUsing(fn (array $state): array => [
                'active' => $state['active'],
                'drafts' => $this->changedDrafts($state),
            ]);
    }

    private function changedDrafts(array $state): array
    {
        $drafts = [];
        foreach ($state['drafts'] ?? [] as $slot => $data) {
            $key = rawurldecode((string) $slot);
            $baseline = $this->getRawState()['baseline'][$slot] ?? '';
            $draft = $this->draft($key);
            if ($draft === null) {
                continue;
            }

            $stored = $this->storedDraft($key);
            $data ??= [];
            if ($stored === $data) {
                continue;
            }

            if (
                ! is_string($baseline)
                || ! hash_equals($this->digest($key, $draft, $stored), $baseline)
                || ($stored === null && $key === $state['active'])
            ) {
                $drafts[$key] = $data;
            }
        }

        return $drafts;
    }

    public function toEmbeddedHtml(): string
    {
        // Livewire can bundle the first selection with another field as an update of their parent state.
        $this->loadDraft($this->activeKey());

        return parent::toEmbeddedHtml();
    }

    private function editorSchema(): array
    {
        $registry = app(TemplateRegistry::class);
        $templates = $registry->forModel($this->getModel());
        $options = array_map(static fn (TemplateDefinition $template): string => $template->label, $templates);

        $unavailable = null;
        if (($original = $this->originalKey()) !== null && ! isset($options[$original])) {
            $unavailable = $original;
            $definition = $registry->all()[$original] ?? null;
            $options[$original] = $definition?->label ?? $original;
            if ($definition !== null) {
                $templates[$original] = $definition;
            }
        }

        $fields = [
            Select::make('active')
                ->label('Шаблон')
                ->options($options)
                ->placeholder('Без шаблона')
                ->live()
                ->afterStateHydrated(function (Select $component): void {
                    $component->state($this->originalKey());
                    $this->loadDraft($component->getState());
                })
                ->afterStateUpdated(fn (mixed $state) => $this->loadDraft($state)),
        ];

        foreach ($templates as $template) {
            $key = $template->key;
            $slot = self::slot($key);

            $fields[] = Fieldset::make()
                ->hiddenLabel()
                ->contained(false)
                ->columns(1)
                ->key('template-'.$slot)
                ->statePath('drafts.'.$slot)
                ->schema(TemplateDraftSchema::make()
                    ->components($template->schema())
                    ->active(fn (): bool => $this->activeKey() === $key))
                ->hidden(fn (): bool => $this->activeKey() !== $key && ! isset($this->getRawState()['baseline'][$slot]))
                ->disabled($key === $unavailable)
                // A disabled HTML fieldset excludes inactive inputs from native form validation.
                ->extraAttributes(fn (): array => $this->activeKey() === $key ? [] : ['disabled' => true, 'style' => 'display: none']);
        }

        return $fields;
    }

    private function activeKey(): mixed
    {
        return $this->getRawState()['active'] ?? null;
    }

    private function originalKey(): ?string
    {
        return $this->getRecord()?->getRawOriginal(TemplateStorageSchema::ACTIVE_KEY);
    }

    private function loadDraft(mixed $key): void
    {
        if (! is_string($key) || isset($this->getRawState()['baseline'][self::slot($key)]) || ! ($draft = $this->draft($key))) {
            return;
        }

        $stored = $this->storedDraft($key);
        $draft->fill($stored);

        $state = $this->getRawState();
        $state['baseline'][self::slot($key)] = $this->digest($key, $draft, $stored);
        $this->rawState($state);
    }

    private function draft(string $key): ?TemplateDraftSchema
    {
        return $this->getChildSchema()->getComponent('template-'.self::slot($key), withHidden: true)?->getChildSchema();
    }

    private function storedDraft(string $key): ?array
    {
        $record = $this->getRecord();

        return $record instanceof TemplateOwner ? app(TemplateStorage::class)->read($record, $key) : null;
    }

    private function digest(string $key, TemplateDraftSchema $draft, ?array $stored): string
    {
        // Bind the client snapshot to the saved payload so edits can be saved repeatedly on the same page.
        return hash_hmac('sha256', serialize([
            $this->getModel(),
            $this->getRecord()?->getKey(),
            $key,
            $stored,
            $draft->getRawState(),
        ]), app('encrypter')->getKey());
    }

    private static function slot(string $key): string
    {
        return str_replace('.', '%2E', rawurlencode($key));
    }

    /**
     * Save a validated, dehydrated form together with its template drafts.
     *
     * @template TOwner of Model&TemplateOwner
     *
     * @param  TOwner  $owner
     * @param  array<string, mixed>  $data
     * @return TOwner
     */
    public static function save(Model&TemplateOwner $owner, array $data): Model&TemplateOwner
    {
        $editor = Arr::pull($data, self::STATE);
        $saved = app(TemplateStorage::class)->save($owner->fill($data), $editor['active'], $editor['drafts']);

        if ($owner->exists) {
            $owner->setRawAttributes($saved->getAttributes())->syncChanges()->syncOriginal();
            $owner->wasRecentlyCreated = $saved->wasRecentlyCreated;

            return $owner;
        }

        return $saved;
    }
}
