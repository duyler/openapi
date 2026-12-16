# Streaming Response Validation

The validator supports three streaming response formats. Each record in the
stream is validated individually against the schema declared with the
`itemSchema` keyword (or `schema` as fallback) in the media type definition.
Streaming responses are validated with the regular `validateResponse()` call;
the validator interface is covered in
[getting-started.md](../getting-started.md).

## Streaming Formats

| Format | Content-Type | Specification |
|--------|-------------|---------------|
| JSON Lines / NDJSON | `application/jsonl` or `application/x-ndjson` | Newline-delimited JSON objects |
| Server-Sent Events | `text/event-stream` | W3C SSE specification |
| JSON Text Sequences | `application/json-seq` | RFC 7464 |

### JSON Lines / NDJSON

Each line in the response body is a separate JSON object. Empty lines are
skipped.

### Server-Sent Events (SSE)

Each event consists of `event`, `data`, `id`, and `retry` fields; comment
lines (starting with `:`) are ignored. Multiple `data` fields are combined
with LF separators (an empty `data:` line contributes an empty line),
matching the WHATWG Server-Sent Events algorithm. A `retry` field is emitted
as an integer when numeric and dropped otherwise. The `data` field is
automatically decoded from JSON when possible, and an event that carries
`data:` but no `event:` field is assigned the W3C default event type
`message`.

### JSON Text Sequences (RFC 7464)

Each record is prefixed with a record separator byte (`0x1E`), which avoids
ambiguity with newlines inside JSON strings.

## Streaming Specification Example

```yaml
openapi: '3.2.0'
info:
  title: Streaming API
  version: '1.0.0'
paths:
  /logs:
    get:
      operationId: getLogs
      responses:
        '200':
          description: Log stream
          content:
            application/jsonl:
              itemSchema:
                type: object
                properties:
                  timestamp:
                    type: string
                    format: date-time
                  level:
                    type: string
                    enum: [debug, info, warn, error]
                  message:
                    type: string
                required: [timestamp, level, message]
  /events:
    get:
      operationId: getEvents
      responses:
        '200':
          description: Server-sent event stream
          content:
            text/event-stream:
              itemSchema:
                type: object
                properties:
                  event:
                    type: string
                  data:
                    type: object
                    properties:
                      timestamp:
                        type: string
                        format: date-time
                      message:
                        type: string
                    required: [timestamp, message]
                  id:
                    type: string
                  retry:
                    type: integer
```

For SSE streams the validated record is the formatted event: `data` holds the
JSON-decoded payload, `retry` is present only when it was numeric, and
`event` defaults to `message` for events that carry `data:` but no `event:`
field. The `format: date-time` keyword in the example uses a built-in format
validator; the full format table is in
[formats.md](../reference/formats.md).

## Validating a Streaming Response

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$factory = new Psr17Factory();
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$request = $factory->createServerRequest('GET', '/logs');
$operation = $validator->validateRequest($request);

$body = '{"timestamp":"2024-01-01T00:00:00Z","level":"info","message":"Started"}' . "\n"
    . '{"timestamp":"2024-01-01T00:00:01Z","level":"error","message":"Failed"}';

$response = $factory->createResponse(200)
    ->withHeader('Content-Type', 'application/jsonl')
    ->withBody($factory->createStream($body));

$validator->validateResponse($response, $operation);
```

Specifications are loaded with the `from*` builder methods covered in
[loading-specs.md](loading-specs.md).

## Error Handling in Streams

By default, malformed records (invalid JSON) are logged and skipped: the
parser yields `null` for such items and the validator skips them. Enable
`enableStrictStreaming()` to throw `MalformedStreamRecordException` instead.
A parsed record that fails schema validation always throws
`ValidationException` immediately, and a stream yielding more than
`withMaxStreamingRecords()` records (default 100 000) throws
`TooManyRecordsException`.

Streaming input is also bounded by internal record size caps: a single line
longer than 1 MB (NDJSON and SSE) or a JSON Text Sequence record longer than
10 MB throws `StreamRecordTooLargeException`. The exception classes live in
`src/Validator/Exception/` (`MalformedStreamRecordException`) and
`src/Validator/Response/Exception/` (`TooManyRecordsException`,
`StreamRecordTooLargeException`); the complete exception reference is in
[exceptions.md](../reference/exceptions.md).

## Streaming Options

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->enableStrictStreaming()
    ->withMaxStreamingRecords(1000)
    ->build();
```

`enableStrictStreaming()` opts into strict record parsing,
`disableStrictStreaming()` restores the default behaviour, and
`withMaxStreamingRecords()` adjusts the per-stream record cap (default
100 000). The full list of builder options is in
[configuration.md](../reference/configuration.md).
