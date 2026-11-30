<?php

namespace ApiMedia\Templates\Storage;

use ApiMedia\Templates\Contracts\TemplateOwner;
use ApiMedia\Templates\TemplateRegistry;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelData\Data;
use UnexpectedValueException;

final readonly class TemplateStorage
{
    public function __construct(private TemplateRegistry $registry) {}

    /** @return array{template: null, data: null}|array{template: string, data: Data} */
    public function published(Model&TemplateOwner $owner): array
    {
        $key = $owner->getRawOriginal(TemplateStorageSchema::ACTIVE_KEY);
        if ($key === null) {
            return ['template' => null, 'data' => null];
        }

        $definition = $this->registry->all()[$key]
            ?? throw new UnexpectedValueException("Published template [{$key}] is not registered.");

        return [
            'template' => $definition->key,
            'data' => $definition->dataClass::from($definition->payload($owner, $this->read($owner, $definition->key) ?? []))
                ->additional(['template' => $definition->key]),
        ];
    }

    /** @return array<array-key, mixed>|null */
    public function read(Model&TemplateOwner $owner, string $key): ?array
    {
        if (! $owner->exists) {
            return null;
        }

        $data = $owner->getConnection()->table($owner->templateStorageTable())
            ->where(TemplateStorageSchema::OWNER_KEY, $owner->getKey())
            ->where(TemplateStorageSchema::TEMPLATE_KEY, $key)
            ->value(TemplateStorageSchema::DATA);

        return $data === null ? null : json_decode($data, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @template TOwner of Model&TemplateOwner
     *
     * @param  TOwner  $owner
     * @param  array<string, array<array-key, mixed>>  $changed
     * @return TOwner
     */
    public function save(Model&TemplateOwner $owner, ?string $activeKey, array $changed = []): Model&TemplateOwner
    {
        $available = $this->registry->forModel($owner::class);
        $keys = array_keys($changed);
        $activating = $activeKey !== null && $activeKey !== $owner->getRawOriginal(TemplateStorageSchema::ACTIVE_KEY);
        if ($activating) {
            $keys[] = $activeKey;
        }

        foreach ($keys as $key) {
            if (! isset($available[$key])) {
                throw new InvalidArgumentException("Template [{$key}] is unavailable for [".$owner::class.'].');
            }
        }

        // Keep the caller's dirty attributes and identity intact if the transaction rolls back.
        $record = clone $owner;
        $record->setAttribute(TemplateStorageSchema::ACTIVE_KEY, $activeKey);

        $definition = $activeKey === null ? null : ($available[$activeKey] ?? null);
        if ($definition !== null && (
            $activating
            || array_key_exists($definition->key, $changed)
            || ($owner->isDirty() && $definition->hasPayloadResolver())
        )) {
            $payload = $changed[$definition->key] ?? $this->read($record, $definition->key) ?? [];
            $definition->dataClass::validateAndCreate($definition->payload($record, $payload));
        }

        $connection = $record->getConnection();

        return $connection->transaction(function () use ($connection, $record, $changed) {
            if (! $record->save()) {
                throw new RuntimeException('The template owner could not be saved.');
            }

            $rows = [];
            foreach ($changed as $key => $data) {
                $rows[] = [
                    TemplateStorageSchema::OWNER_KEY => $record->getKey(),
                    TemplateStorageSchema::TEMPLATE_KEY => $key,
                    TemplateStorageSchema::DATA => json_encode($data, JSON_THROW_ON_ERROR),
                ];
            }

            if ($rows !== []) {
                $connection->table($record->templateStorageTable())->upsert(
                    $rows,
                    [TemplateStorageSchema::OWNER_KEY, TemplateStorageSchema::TEMPLATE_KEY],
                    [TemplateStorageSchema::DATA],
                );
            }

            return $record;
        });
    }
}
