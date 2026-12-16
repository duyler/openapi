# Event-Driven Validation

Validation runs can be observed through PSR-14 events: the validator dispatches
lifecycle events around its validating methods when a dispatcher is wired.
Together with the [validator pool](validator-pool.md) and the
[schema registry](schema-registry.md), events cover the runtime mechanics
around a built validator; all builder options are listed in
[configuration.md](../reference/configuration.md).

## Wiring a PSR-14 Dispatcher

`withEventDispatcher()` accepts any
`Psr\EventDispatcher\EventDispatcherInterface` implementation -- the package
depends on `psr/event-dispatcher ^1.0` and ships no production dispatcher of
its own. `ArrayDispatcher` is the simple synchronous dispatcher shipped for
examples and tests:

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Event\ArrayDispatcher;
use Duyler\OpenApi\Event\ValidationErrorEvent;
use Duyler\OpenApi\Event\ValidationStartedEvent;

$dispatcher = new ArrayDispatcher([
    ValidationStartedEvent::class => [
        function (ValidationStartedEvent $event): void {
            printf("Validation started: %s %s\n", $event->method, $event->path);
        },
    ],
    ValidationErrorEvent::class => [
        function (ValidationErrorEvent $event): void {
            error_log(sprintf(
                "Validation failed for %s %s: %s",
                $event->method,
                $event->path,
                $event->exception->getMessage()
            ));
        },
    ],
]);

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withEventDispatcher($dispatcher)
    ->build();
```

`ArrayDispatcher` maps event class names to lists of callables and honours
`StoppableEventInterface`. It is immutable: `listen()` returns a new instance,
so reassign the result -- chaining without reassignment silently discards the
added listeners:

```php
$dispatcher = $dispatcher
    ->listen(ValidationStartedEvent::class, $myStartedListener)
    ->listen(ValidationErrorEvent::class, $myErrorListener);
```

Listener exceptions are not caught: an exception thrown inside a listener
propagates out of the validating method and aborts the run. On a failed run,
`ValidationFinishedEvent` (with `isSuccess: false` and the measured
`durationInSeconds`) is dispatched before `ValidationErrorEvent`, and the
caught exception is rethrown after it.

## Events

| Event | Fired when |
|-------|------------|
| `ValidationStartedEvent` | Before validation begins |
| `ValidationFinishedEvent` | After validation completes; carries `isSuccess` and `durationInSeconds` |
| `ValidationErrorEvent` | When validation fails; carries the `ValidationException` |
| `ValidationWarningEvent` | For non-fatal validation warnings |
| `UnsupportedResponseMediaTypeWarningEvent` | For every response body skipped under `withLenientResponses()`; carries the unmatched media type |
| `VocabularyDisabledWarningEvent` | When a document declares a supported vocabulary with `$vocabulary: false` |
| `LegacyKeywordWarningEvent` | For legacy `$recursiveRef`/`$recursiveAnchor` keywords; points at the `$dynamicRef`/`$dynamicAnchor` replacements |
