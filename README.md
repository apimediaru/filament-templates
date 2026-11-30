# Filament Templates

Пакет регистрирует шаблоны Eloquent-моделей для Laravel и Filament. При подключении `TemplatesServiceProvider` контейнер предоставляет пустой `TemplateRegistry`.

## Регистрация в приложении

Объявите определения в своём сервис-провайдере и привяжите `TemplateRegistry::class` как singleton. Каждое определение содержит ключ, подпись, иконку, цвет, класс Spatie Data и фабрику Filament-компонентов. Фабрика создаёт новые компоненты при каждом вызове `schema()`.

[Провайдер Workbench](workbench/app/Providers/WorkbenchServiceProvider.php) показывает рабочий пример двух определений. Модели по умолчанию получают ключи из `defaults` в заданном порядке. Для конкретного класса модели настройка в `overrides` заменяет весь стандартный набор. Пустой список отключает выбор для этой модели.

- `all()` возвращает все зарегистрированные определения по ключам.
- `forModel(Article::class)` возвращает доступные этой модели определения по ключам.

Ключ шаблона должен быть непустым. Пустой выбор в форме означает «Без шаблона». Повтор ключа определения и ссылка на незарегистрированный ключ в наборе вызывают исключение при создании реестра. Подпись, цвет и иконку меняют в одном определении. Чтобы добавить шаблон, объявите определение и включите его ключ в нужные наборы. Чтобы убрать вариант из выбора, удалите его ключ из соответствующего набора.

## Workbench

В devstack стартера откройте раздел «Workbench шаблонов» в README стартера. Витрина использует модели `Article`, `LandingPage` и `News`. В разделе «Статьи» доступны полные формы создания, редактирования и просмотра. В разделе «Посадочные страницы» доступен только шаблон «Главный экран». На странице редактирования посадочной страницы менеджер «Статьи» открывает модальные формы связанных статей с обоими шаблонами. JSON по `GET /api/templates` и команда Testbench `workbench:templates` показывают доступные моделям ключи.

Проверки пакета запускаются командами `composer test`, `composer lint`, `composer analyse` и `composer validate --strict` из каталога пакета внутри Docker.

### Новости с программно заданным набором шаблонов

В разделе «Новости» (`/admin/news`) можно создать и отредактировать новость. Для новостей провайдер явно задаёт список в `overrides`: `News::class => [$simple->key]`. Чтобы разрешить «Главный экран», добавьте `$hero->key` в этот список. Пустой список отключает новый выбор. Форма для настройки списка не нужна. Из консольной команды, импортера или Laravel Tinker можно вызвать тот же пакетный API:

```php
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\Storage\TemplateStorage;
use Workbench\App\Models\News;

$available = app(TemplateRegistry::class)->forModel(News::class);
$storage = app(TemplateStorage::class);
$news = $storage->save(new News(['title' => 'Открытие выставки']), 'simple', [
    'simple' => ['body' => 'Выставка откроется в субботу.'],
]);
```

Ответ доступен по `GET /api/news/{id}`. Попытка назначить новости `hero` через `TemplateStorage::save()` вызовет `InvalidArgumentException`. Наборы всех моделей можно посмотреть через `GET /api/templates` или команду `workbench:templates`.

## Хранение

Подключите к модели интерфейс `TemplateOwner`. Метод `templateStorageTable()` возвращает имя выделенной таблицы модели. В миграции зафиксируйте имена обеих таблиц и первичного ключа владельца. Пример есть в [миграции статьи](workbench/database/migrations/2026_11_30_000002_create_article_template_data.php).

- `TemplateStorageSchema::create('article_template_data', 'articles')` создаёт таблицу с JSON, уникальной парой «владелец и ключ шаблона» и каскадным внешним ключом на `articles.id`. Помощник рассчитан на целочисленный ключ, созданный через `$table->id()`. В `down()` удалите созданную таблицу через `Schema::drop()`.
- `TemplateStorageSchema::addActiveKey($table)` добавляет владельцу nullable-колонку `template`. Если эта колонка уже есть и допускает `null`, используйте её. Сохранение нового варианта для уже подключённой модели использует ту же таблицу.

При активации шаблона или изменении его публичных данных `TemplateStorage::save()` проверяет данные через зарегистрированный DTO до записи. Неактивный вариант может оставаться частично заполненным. Пакетный редактор дополнительно проверяет правила полей Filament. Разрешите `TemplateStorage` из контейнера. Передайте экземпляр модели с изменёнными атрибутами и только те наборы полей, которые нужно записать.

```php
$article = $storage->save($article->fill(['title' => 'Черновик']), 'simple', [
    'simple' => ['body' => 'Текст статьи'],
]);
$fields = $storage->read($article, 'simple');
$article = $storage->save($article, null);
```

`save()` создаёт или обновляет владельца и записывает переданные наборы в одной транзакции на его подключении. Используйте возвращённый экземпляр для дальнейшей работы. Ошибка записи до commit откатывает изменения. Обработчики afterCommit исполняются после фиксации данных. Сервис сохраняет копию модели. Загруженные связи и объекты пользовательских casts могут быть общими с исходным экземпляром. Пустой набор полей можно записать как `['simple' => []]`. Ключ `null` снимает выбор и сохраняет ранее записанные поля. `read()` возвращает `null`, если для указанного ключа ещё нет записи, и читает сохранённые данные даже после удаления ключа из набора выбора.

Штатная команда `php vendor/bin/testbench workbench:build` создаёт SQLite-базу витрины и применяет миграции. Для проверок PostgreSQL задайте параметры подключения через `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` и `DB_PASSWORD`, затем запустите `composer test` в контейнере. Для тестов нужна отдельная база с именем, оканчивающимся на `_test`.


## Редактор Filament

Добавьте `TemplateEditor::make()` к схеме ресурса с моделью, реализующей `TemplateOwner`. Редактор читает доступные варианты из реестра, загружает сохранённый ввод при первом выборе варианта и держит черновики в состоянии открытой формы. В `ViewRecord` редактор показывает сохранённый активный шаблон в отключённой форме. В форме без сохранённой записи `defaultTemplate($key)` предлагает ключ, если он доступен модели. Чтобы разместить селект отдельно от полей, создайте один `$editor = TemplateEditor::make()`, добавьте `$editor->separateSelector()` в секцию настроек, а сам `$editor` во вкладку содержимого. Обе секции должны находиться в общей области состояния формы.

В `handleRecordCreation()` и `handleRecordUpdate()` передайте модель и данные формы в `TemplateEditor::save($record, $data)`. В модальных `CreateAction` и `EditAction` используйте тот же вызов в `using()`. При отсутствии редактора в форме этот вызов сохраняет поля модели и оставляет прежний выбор и черновики. Для создания в `HasMany` передайте модель, полученную через `$owner->articles()->make()`, чтобы внешний ключ связи был заполнен до транзакции. Полный пример есть в ресурсах [статьи](workbench/app/Filament/ArticleResource.php) и [менеджера связей](workbench/app/Filament/LandingPageResource/ArticlesRelationManager.php).

Схема определения описывает обычные поля JSON шаблона. В `activeSchema` помещайте компоненты отображения и Livewire-компоненты с самостоятельным сохранением, например канвас. Они монтируются только у активного шаблона. `dehydrated(false)` исключает состояние из отправляемых данных, а Filament по-прежнему может вызывать hooks сохранения связей. Поля со связями размещайте вне `activeSchema`.

Укажите поля, нужные для публикации, через `required()`. Правила обязательности действуют при выборе шаблона для сохранения. Остальные правила Filament проверяют и значения черновиков. Для полей `RichEditor` используйте `->live()`, как в [определении Workbench](workbench/app/Providers/WorkbenchServiceProvider.php). Эта привязка передаёт документ целиком и укладывается в стандартный лимит глубины пути обновления Livewire в модальных формах.

## REST и TypeScript

После сохранения статьи в Workbench откройте `GET /api/articles/{id}`. Маршрут принадлежит витрине и возвращает её [ArticleData](workbench/app/Data/ArticleData.php) с общей информацией о статье и парой из `TemplateStorage::published($article)`.

`published()` берёт сохранённый ключ владельца, находит определение и загружает поля только этого шаблона. Значение `data` — экземпляр зарегистрированного Spatie Data DTO. Для данных, которые хранятся отдельно от JSON шаблона, определение может задать `resolvePayload($owner, $stored)`. Пакет использует его результат при чтении и при проверке публикации, в том числе при изменении атрибутов владельца с активным доступным шаблоном. При создании записи резолвер может получить ещё не сохранённого владельца. Поле `template` зарезервировано: при чтении, валидации и сериализации оно получает ключ из определения. Имена и типы остальных полей задаёт сам DTO. При снятом выборе оба ключа ответа имеют значение `null`.

Для вывода типов подключите `spatie/laravel-typescript-transformer:^2.6`. Добавьте `#[TypeScriptTransformer(TemplateResponseTransformer::class)]` на внешний Spatie Data DTO с публичными свойствами `template` и `data`. Оставьте оба JSON-имени без переименования. Запустите обычный `php artisan typescript:transform` с существующим списком путей, включающим внешний DTO и типы, на которые ссылаются его поля. Трансформер Spatie применяет обычные правила для общих полей ответа и для каждого зарегистрированного DTO. Литеральные ключи строятся из реестра. В стартере используйте тот же `make app-dts`, включая генерацию `ApiMedia.Tgs.Data.Block`.

При добавлении варианта нужны его DTO, схема и регистрация. Название для интерфейса меняется только в определении. Чтобы снять вариант с выбора, уберите его из соответствующего набора и сохраните определение для ранее сохранённых записей. Такой вариант остаётся в REST и TypeScript. Перед полным удалением определения мигрируйте записи с этим активным ключом. Строка с удалённым ключом приводит к ошибке чтения.

Из корня devstack стартера можно сгенерировать оба контракта и скомпилировать примеры:

```sh
docker compose exec -T -w /var/www/filament-templates app sh -ec '
    php vendor/bin/testbench typescript:transform
    cp .phpunit.cache/templates-types/article.d.ts .phpunit.cache/templates-types/two.d.ts
    WORKBENCH_GALLERY_TEMPLATE=true php vendor/bin/testbench typescript:transform
    cp .phpunit.cache/templates-types/article.d.ts .phpunit.cache/templates-types/three.d.ts
'
docker compose exec -T -w /var/www/filament-templates npm \
    npm exec --yes --package=typescript@5.9.3 -- sh tests/types/check.sh
```

Компилятор принимает [исходный switch](tests/types/article.ts) для двух шаблонов. После подключения Gallery он выдаёт TS2322 на присваивании `never`. [Switch с Gallery](tests/types/article-with-gallery.ts) проходит с новым контрактом.

## Мастера Artisan

`php artisan make:page-template` запрашивает имя, например `FeatureStory`. Для скрипта используйте:

```sh
php artisan make:page-template FeatureStory --no-interaction
```

Команда создаёт `app/Templates/FeatureStoryTemplate.php` и `app/Data/FeatureStoryData.php`. Она выводит вызов `FeatureStoryTemplate::definition()` и пример регистрации через `TemplateRegistry`. Добавьте определение и включите его ключ в нужные наборы моделей. Подпись, иконка и цвет задаются в определении. Поле `headline` в примере показывает связку схемы Filament и поля публичного DTO. При конфликте любого из двух путей команда завершается с ошибкой и сохраняет пользовательские файлы.

`php artisan make:template-storage` запрашивает модель и уточняет, есть ли в её таблице nullable-колонка `template`. Для скрипта укажите имя модели из `App\\Models` или её полное имя:

```sh
php artisan make:template-storage Article --no-interaction
php artisan make:template-storage Page --existing-key --no-interaction
```

Команда фиксирует таблицу владельца, его целочисленный первичный ключ, совместимый с `$table->id()`, и дочернюю таблицу в миграции. Если модель уже реализует `TemplateOwner`, команда использует её `templateStorageTable()`. В остальных случаях имя выводится из таблицы владельца и показывается в подсказке. Добавьте `TemplateOwner` к модели и верните показанное имя из `templateStorageTable()`, затем выполните `php artisan migrate`. Номер новой миграции ставит её после миграций, уже лежащих в `database/migrations`. Мастер распознаёт имена миграций вида `<timestamp>_create_<table>_table.php` и `<timestamp>_create_<table>.php` и отклоняет повторную генерацию.

Режим `--existing-key` подходит, когда более ранняя миграция уже создаёт nullable-`template`. Откат удаляет эту колонку только в режиме, где мастер сам добавил её. Структуру дочерней таблицы задаёт `TemplateStorageSchema`. Для второго определения на той же модели достаточно регистрации, новую миграцию не запускают.

## Обновление с 0.1 до 0.2

Обновите зависимость до `^0.2` и импорты в приложении. Пути в таблице указаны относительно пространства имён `ApiMedia\Templates`.

| Класс в 0.1 | Класс в 0.2 |
|---|---|
| `TemplateOwner` | `Contracts\TemplateOwner` |
| `TemplateEditor` | `Filament\TemplateEditor` |
| `TemplateStorage` | `Storage\TemplateStorage` |
| `TemplateStorageSchema` | `Storage\TemplateStorageSchema` |
| `TemplateResponseTransformer` | `TypeScript\TemplateResponseTransformer` |

`TemplateRegistry` и `TemplateDefinition` по-прежнему находятся в корне. Старые миграции могут использовать прежнее имя `TemplateStorageSchema`. Формат данных и сигнатуры команд Artisan сохранены.
