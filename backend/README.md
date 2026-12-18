# Backend architecture

The backend follows a small MVC-style layout:

- `app/Models` contains database access, authentication, shared domain helpers, and recommendation logic.
- `app/Controllers` contains POST and JSON request handlers.
- `app/Views` contains reusable PHP presentation partials.
- `config` contains backend configuration such as the PDO connection.
- `database` contains the schema, seed script, and migrations.
- `app/Services` contains cross-cutting services such as the native observability collector.
- `database/migrations/014_observability.sql` adds correlated request metrics, spans, structured logs, alert rules, alerts, incidents, and retention settings.

`frontend/` is the public browser-facing layer. Its page templates remain directly addressable, and its action filenames are compatibility entrypoints that delegate to `backend/app/Controllers`. This keeps existing forms, JavaScript fetch calls, and bookmarks working while allowing backend code to evolve independently.

## Native observability

`app/Middleware/ApiGatewayMiddleware.php` is the single request boundary. It creates or accepts a validated trace ID, emits request and trace headers, enforces the existing security and rate-limit controls, and records the final status and latency. `app/Services/Observability.php` buffers structured logs and spans per request, masks credential-like fields, and flushes them to MySQL during shutdown so collection failures do not replace the user response.

The admin Observability section reads only runtime data from this application. It provides health checks for MySQL, the gateway, PHP, and the active `uploads/` directory; route metrics; searchable logs; trace lists and span waterfalls; configurable threshold alerts; incident notes/status; and configurable telemetry retention. Default rules are configuration, not generated telemetry.

Known limits: this is currently one PHP service behind Apache. The request boundary and application dispatch are automatically instrumented, but individual PDO statements, Apache internals, operating-system processes, and nonexistent queues/workers are not reported as separate components. Collection is buffered until request shutdown rather than sent to an external collector. These limits are intentionally visible in the admin panel so the dependency map remains faithful to the deployed architecture.
