# GHOSTLINGS
1st REPO

## Standalone RFQ API environment

`standalone_rfq_api.php` loads the root `bootstrap_env.php` before reading
`STANDALONE_TASK_API_KEY`, matching the environment initialization performed by
`standalone_task_api.php` through `db.php` and `config.php`. Both endpoints live
in the repository root; RFQ authentication still uses `getenv()` and `X-API-Key`.

For a temporary, non-mutating diagnostic, POST to
`/standalone_rfq_api.php?debug_env=1` with the usual `X-API-Key` header.
An authenticated response is `{"api_key_present":true}`. Missing configuration
still returns HTTP 503, and invalid authentication still returns HTTP 401;
both diagnostic errors also contain the boolean `api_key_present`. Ordinary
requests retain their existing response format. No key value is returned.
Remove this diagnostic after confirming the deployed configuration.

If production still reports a missing key, compare the two URLs' actual document
roots, vhost routing, PHP-FPM pools, `auto_prepend_file` settings, and readable
root `.env` files. Check the serving pool's `clear_env` and
`env[STANDALONE_TASK_API_KEY]` configuration without logging the key. An entry in
`/etc/environment` alone does not prove that the web worker inherited it.
`variables_order` controls superglobal population, not `getenv()`.
The existing bootstrap's phpdotenv `createImmutable()` branch populates
superglobals rather than `putenv()`; when that branch is used, the key must
already be available to `getenv()` in the worker, as required by the task API.

Run the focused regression checks with `php tests/standalone_rfq_api_test.php`.
