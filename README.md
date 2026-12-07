# Примеры PHP и Laravel из ERP-системы

Подборка серверного кода для технического собеседования. В примерах используются PHP 8.3, Laravel 12, PostgreSQL, Redis, очереди Laravel и Reverb.

## С чего начать

| Задача | Что посмотреть |
| --- | --- |
| **Импорт банковской выписки** | [Задание очереди](examples/app/Jobs/BankStatementExcelImportJob.php) передаёт файл [парсеру XLSX](examples/app/Services/BankStatementImport/BankStatementExcelParser.php), а строки — [сервису импорта](examples/app/Services/BankTransactionImport/BankTransactionImportService.php). В `import()` поиск дубля и сохранение выполняются в одной транзакции под блокировкой банковского счёта. [Классификатор](examples/app/Services/BankTransactionImport/BankOperationClassifier.php) подбирает статью и подразделение по правилам. |
| **API справочника типов цен** | [Контроллер](examples/app/Http/Controllers/Api/PriceType/PriceTypeController.php) принимает [Form Request](examples/app/Http/Requests/Panel/PriceType/StorePriceTypeRequest.php) и возвращает [JSON Resource](examples/app/Http/Resources/PriceType/PriceTypeResource.php). [Сервис](examples/app/Services/PriceType/PriceTypeService.php) отдаёт результат записи через [DTO](examples/app/DTO/ServiceResult.php), а [репозиторий](examples/app/Repositories/PriceType/PriceTypeRepository.php) применяет [фильтр](examples/app/Http/Filters/PriceType/PriceTypeFilter.php) к запросу Eloquent. В [API-тестах](examples/tests/Feature/Api/PriceType/PriceTypeControllerTest.php) есть проверки прав, видимости закупочных типов и запрета на удаление системного типа. |
| **Уведомления в реальном времени** | [Задание](examples/app/Jobs/Notification/SendNotificationJob.php) создаёт уведомление после фиксации транзакции. [Событие](examples/app/Events/NotificationSent.php) отправляет представление из [JSON Resource](examples/app/Http/Resources/Notification/NotificationResource.php) в приватный канал получателя. [Observer](examples/app/Observers/Notification/NotificationObserver.php) сбрасывает кэш ленты адресата. [Тесты события](examples/tests/Unit/Events/NotificationSentTest.php) проверяют канал и полезную нагрузку. |
| **Шаблоны уведомлений о заказе** | [Сервис отправки](examples/app/Services/Max/Notifications/OrderMaxNotificationService.php) выбирает реализацию по событию через [реестр](examples/app/Services/Max/Notifications/Templates/OrderMaxMessageTemplates.php). В [базовом шаблоне](examples/app/Services/Max/Notifications/Templates/OrderMaxMessageTemplate.php) метод `build()` собирает сообщение и ключ дедупликации. [Принятие заказа](examples/app/Services/Max/Notifications/Templates/OrderAcceptedMaxMessage.php) и [готовность к выдаче](examples/app/Services/Max/Notifications/Templates/OrderPickupReadyMaxMessage.php) задают свои условия, текст и кнопки. Это пример выбора стратегии и шаблонного метода. |

## Ещё примеры

- **Кэш и фильтрация.** [CacheTrait](examples/app/Services/Traits/CacheTrait.php) ограничивает размер записей и умеет выполнить запрос напрямую при недоступности Redis. [Тесты кэша](examples/tests/Unit/Services/Cache/CacheTraitSizeGuardTest.php) проверяют ограничения. [Filterable](examples/app/Repositories/Traits/Filterable.php) связывает фильтр с запросом Eloquent.
- **Экспорт.** [XLSX для сверки эквайринга](examples/app/Services/Finance/AcquiringReconciliationExportService.php) и формирование XML 1С EnterpriseData через [MessageBuilder](examples/app/Services/OneC/EnterpriseData/Builders/MessageBuilder.php) и [DocDocumentBuilder](examples/app/Services/OneC/EnterpriseData/Builders/DocDocumentBuilder.php). [Тесты XML](examples/tests/Unit/Services/OneC/EnterpriseData/Builders) проверяют структуру и пространства имён.
## Тесты

- [Импорт и распределение операций](examples/tests/Feature/BankTransactionImport/BankTransactionDistributionTest.php) проверяет, что повторный импорт не создаёт дубликатов, а ошибка при создании распределённой записи откатывает операцию и позволяет продолжить импорт следующих строк.
- [Фильтрация типов цен](examples/tests/Unit/Filters/PriceType/PriceTypeFilterTest.php) проверяет поиск без учёта регистра, фильтрацию по нескольким ID и сочетание условий.
- [Парсер банковской выписки](examples/tests/Unit/Services/BankStatementImport/BankStatementExcelParserTest.php) проверяет разбор строк и дат на XLSX, собранном в ходе теста.

Все тесты находятся в [`examples/tests/`](examples/tests). Для запуска требуется окружение исходной ERP.
